"""Convert the shard's tracked POL definitions to versioned wiki records."""

import hashlib
import json
import logging
import re
import subprocess
from pathlib import Path, PurePosixPath

from player_items import (
    CHAMPION_REWARDS, INPUTS as PLAYER_ITEM_INPUTS, SHRINE_REWARDS, VANITY_CATEGORIES, VANITY_SCRIPT,
    add_player_items, champion_bag, shrine_rewards, vanity_rules,
)


RECIPE_FILES = {
    "pkg/std/alchemy/alchemymenu.cfg": "alchemy",
    "pkg/std/blacksmithy/blacksmithy.cfg": "blacksmithy",
    "pkg/std/bowcraft/bowcraft.cfg": "bowcraft",
    "pkg/std/carpentry/carpentry.cfg": "carpentry",
    "pkg/std/cooking/cooking.cfg": "cooking",
    "pkg/std/inscription/inscription.cfg": "inscription",
    "pkg/std/tailoring/tailoring.cfg": "tailoring",
    "pkg/std/tinkering/tinker.cfg": "tinkering",
}
SPAWN_FILES = {
    "pkg/opt/spawnpoint/config/groups.cfg": "npc-group",
    "pkg/opt/spawnpoint/config/itemgroups.cfg": "item-group",
    "pkg/opt/areaspawner/config/areagroups.cfg": "area-group",
    "pkg/opt/champspawns/config/spawns.cfg": "champion",
}
OMEGA25_RECIPE_FILES = {
    **RECIPE_FILES,
    "config/bowcraft.cfg": "bowcraft",
}
OMEGA25_SPAWN_FILES = {
    "config/spawndef.cfg": "npc-template",
    "pkg/opt/spawnpoint/config/groups.cfg": "npc-group",
    "pkg/opt/champspawns/config/spawns.cfg": "champion",
}
CLASSES = "scripts/include/classes.inc"
SKILLS = "pkg/systems/attributes/config/skillsdef.cfg"
OMEGA25_SKILLS = "pkg/opt/shilhook/skillsdef.cfg"
SPELL_CIRCLES = "config/circles.cfg"
SPELLS = "pkg/std/spells/spells.cfg"
FISH_CATCHES = "pkg/std/fishing/catchtable.cfg"
OMEGA25_FISHING = "pkg/std/fishing/fishing.inc"
OMEGA25_ALCHEMY = "pkg/std/alchemy/alchemy.cfg"
POISON_BREWING = "pkg/std/poisoning/poisoning.cfg"
SKILL_DATA_FILES = {SPELL_CIRCLES, SPELLS, FISH_CATCHES, OMEGA25_FISHING, OMEGA25_ALCHEMY, POISON_BREWING}
NPC_INPUT = "config/npcdesc.cfg"
CLIENT_RESERVED_SKILLS = range(49, 57)
ITEM_INPUT = "config/itemdesc.cfg"
HOUSING_EXTRAS = "pkg/items/houseExtras/config/settings.cfg"
ITEM_TYPES = {"item", "container", "spellbook", "door", "house", "boat", "map", "weapon", "armor"}
COMMENT_OR_TEXT = re.compile(r'"(?:\\.|[^"\\])*"|\x27(?:\\.|[^\x27\\])*\x27|(?<!\S)(?://|#).*|/\*.*?\*/')
CLASS_ID = re.compile(r'^\s*const\s+(CLASSEID_[A-Z_]+)\s*:=\s*"([^"]+)"', re.M)
CLASS_SKILLS = re.compile(r"(CLASSEID_[A-Z_]+):\s*return\s*\{([^}]+)};", re.S)
PRIVATE_FIELD = re.compile(r"password|passwd|(?:api|access|private)[_-]?key|credential|client[_-]?secret", re.I)
INDEX_VERSION = 2


def json_bytes(data):
    return json.dumps(data, ensure_ascii=False, sort_keys=True, separators=(",", ":")).encode("utf-8")


def digest(data):
    return hashlib.sha256(json_bytes(data)).hexdigest()


def number(text):
    if not text:
        return None
    try:
        token = text.split()[0]
        return int(token, 16 if token.lower().lstrip("+-").startswith("0x") else 10)
    except ValueError:
        return None


def component(value):
    value = value.strip().lower()
    if re.fullmatch(r"[a-z0-9][a-z0-9._-]{0,62}", value):
        return value
    return "key-" + digest(value)[:24]


def object_key(n):
    return f"0x{n:04x}"


def strip_comments(line):
    line = re.sub(r"^([{}])\s*(?://|#).*", r"\1", line)
    return COMMENT_OR_TEXT.sub(lambda match: match[0] if match[0][0] in ('"', "'") else "", line).strip()


def parse_blocks(text, path):
    """Keep ordered, repeated properties. Preserve quoted and per-property values."""
    header = None
    fields = None
    in_comment = False
    blocks = []
    for line_no, raw in enumerate(text.splitlines(), 1):
        stripped = raw.lstrip()
        if in_comment:
            if "*/" not in stripped:
                continue
            stripped = stripped.split("*/", 1)[1]
            in_comment = False
        if stripped.startswith("/*") and "*/" not in stripped:
            in_comment = True
            continue
        line = strip_comments(stripped)
        if not line:
            continue
        if fields is None:
            if line.endswith("{"):
                opening = line[:-1].strip()
                if opening:
                    if header is not None:
                        raise ValueError(f"{path}:{line_no}: lost block before {opening}")
                    header = opening
                if header is None:
                    raise ValueError(f"{path}:{line_no}: opening brace without a block name")
                fields = []
            elif header is None:
                header = line
            else:
                raise ValueError(f"{path}:{line_no}: expected an opening brace before {line}")
        elif line == "}":
            parts = header.split(None, 1)
            if len(parts) != 2:
                raise ValueError(f"{path}:{line_no}: expected a block name and ID")
            blocks.append([parts[0], parts[1], fields])
            header = None
            fields = None
        else:
            parts = line.split(None, 1)
            fields.append([parts[0], parts[1] if len(parts) == 2 else ""])
    if header is not None:
        raise ValueError(f"{path}: unfinished block {header}")
    return blocks


def unquote(text):
    return text[1:-1] if len(text) > 1 and text[0] == text[-1] and text[0] in ('"', "'") else text


def fields_of(entries):
    return {name.lower(): unquote(value) for name, value in entries if name.lower() != "cprop"}


def details(entries):
    # POL setting names are case-insensitive, while CProp identifiers are not.
    props, ordered = [], []
    for name, value in entries:
        if name.lower() == "cprop":
            bits = value.split(None, 1)
            if bits:
                if not PRIVATE_FIELD.search(bits[0]):
                    props.append([bits[0], bits[1] if len(bits) == 2 else ""])
        elif not PRIVATE_FIELD.search(name):
            ordered.append([name, unquote(value)])
    return {"properties": ordered, "cprops": props}


def unpack_point(text):
    """Read the POL packed array used in tracked decoration spawn definitions."""
    offset = 0

    def token(depth):
        nonlocal offset
        if depth > 12 or offset >= len(text):
            raise ValueError("Invalid packed spawn value")
        kind = text[offset]
        offset += 1
        match = re.match(r"-?\d+", text[offset:])
        if kind == "u":
            return None
        if not match:
            raise ValueError("Invalid packed spawn value")
        value = int(match[0])
        offset += len(match[0])
        if kind == "i":
            return value
        if kind not in {"S", "a"} or value < 0 or value > 10000 or text[offset:offset + 1] != ":":
            raise ValueError("Unsupported packed spawn value")
        offset += 1
        if kind == "a":
            return [token(depth + 1) for _ in range(value)]
        end = offset + value
        if end > len(text):
            raise ValueError("Truncated packed spawn string")
        result = text[offset:end]
        offset = end
        return result

    result = token(0)
    if offset != len(text) or not isinstance(result, list):
        raise ValueError("Invalid packed spawn array")
    return result


def selected_path(path, shard="omega3"):
    lower = path.lower()
    spawn_files = OMEGA25_SPAWN_FILES if shard == "omega25" else SPAWN_FILES
    recipes = OMEGA25_RECIPE_FILES if shard == "omega25" else RECIPE_FILES
    skills = OMEGA25_SKILLS if shard == "omega25" else SKILLS
    return path in spawn_files or path in recipes or path in PLAYER_ITEM_INPUTS or path in {
        CLASSES, skills, SPELL_CIRCLES, SPELLS, CHAMPION_REWARDS, SHRINE_REWARDS, HOUSING_EXTRAS,
        VANITY_SCRIPT, VANITY_CATEGORIES
    } or (
        path in ({OMEGA25_FISHING, OMEGA25_ALCHEMY} if shard == "omega25" else {FISH_CATCHES, POISON_BREWING})
    ) or (
        lower in {NPC_INPUT, ITEM_INPUT}
        or lower.startswith("pkg/") and lower.endswith(("/npcdesc.cfg", "/itemdesc.cfg"))
        or lower.startswith("pkg/opt/decoratefacets/decorations/") and lower.endswith("/spawnpoints.cfg")
    )


def tracked_inputs(repo, commit, shard):
    listing = subprocess.check_output(["git", "-C", str(repo), "ls-tree", "-r", "-z", commit])
    for entry in listing.split(b"\0"):
        if entry:
            meta, name = entry.split(b"\t", 1)
            path = name.decode("utf-8", errors="surrogateescape")
            if selected_path(path, shard):
                mode, kind, oid = meta.decode().split()
                if kind != "blob" or mode == "120000":
                    raise ValueError(f"Unexpected source mode in {path}")
                yield path, oid


def input_blocks(repo, commit, cache, shard="omega3"):
    cache.mkdir(parents=True, exist_ok=True)
    for path, oid in tracked_inputs(repo, commit, shard):
        parser = 2 if path == OMEGA25_FISHING else int(path == CLASSES)
        key = cache / f"{INDEX_VERSION}-{oid}-{parser}.json"
        if key.exists():
            blocks = json.loads(key.read_bytes())
        else:
            raw = subprocess.check_output(["git", "-C", str(repo), "cat-file", "blob", oid])
            try:
                text = raw.decode("utf-8-sig")
            except UnicodeDecodeError:
                text = raw.decode("cp1252")
            if path == CLASSES:
                section = text.split("function GetClasseSkills(", 1)[-1].split("endfunction", 1)[0]
                skills = {
                    symbol: re.findall(r"\bSKILLID_([A-Z0-9_]+)\b", source)
                    for symbol, source in CLASS_SKILLS.findall(section)
                }
                blocks = [["Class", value, [["Class skill", name.replace("_", " ")]
                                           for name in skills.get(symbol, [])]]
                          for symbol, value in CLASS_ID.findall(text)]
            elif path == CHAMPION_REWARDS:
                blocks = champion_bag(text)
            elif path == SHRINE_REWARDS:
                blocks = shrine_rewards(text)
            elif path == VANITY_SCRIPT:
                blocks = vanity_rules(text)
            elif path == OMEGA25_FISHING:
                function = re.search(r"(?ims)^function\s+RandomFish\(character\)\s*(.*?)^endfunction", text)
                blocks = omega25_fishing_bands(function[1]) if function else []
            else:
                try:
                    blocks = parse_blocks(text, path)
                except ValueError:
                    if path not in SKILL_DATA_FILES:
                        raise
                    logging.warning("Skill source %s could not be parsed; review required", path)
                    blocks = []
            temp = key.with_suffix(".tmp")
            temp.write_bytes(json_bytes(blocks))
            temp.replace(key)
        yield path, blocks


def smithing_metals(blocks):
    metals = {}
    for kind, raw_key, entries in blocks:
        fields = fields_of(entries)
        objtype = number(raw_key)
        difficulty = number(fields.get("difficulty"))
        if (kind.lower() == "blacksmithy" and objtype is not None and difficulty is not None
                and "quality" in fields and "material" not in fields and fields.get("name")):
            metals[object_key(objtype)] = [fields["name"], difficulty]
    return metals


def make_catalog(inputs, shard="omega3"):
    rows = {}
    items = {}
    source_paths = set()
    omega25 = shard == "omega25"
    prefix = "omega25/" if omega25 else ""
    spawn_files = OMEGA25_SPAWN_FILES if omega25 else SPAWN_FILES
    recipes = OMEGA25_RECIPE_FILES if omega25 else RECIPE_FILES
    skills = OMEGA25_SKILLS if omega25 else SKILLS
    skill_inputs = {}
    player_item_inputs = {}
    craft_materials = {34: [], 44: []}
    metals = {}
    global_teleporters = None

    def add(kind, key, label, source, data, **extra):
        key = prefix + key
        if "parent_key" in extra:
            extra["parent_key"] = prefix + extra["parent_key"]
        row = dict(kind=kind, key=key, label=label, source=source, data=data, active=True, **extra)
        uid = kind + "/" + key
        # POL loads each NPC template in file order and overwrites duplicate names.
        if uid in rows and not (omega25 and kind == "npc" and rows[uid]["source"] == source):
            raise ValueError(f"Duplicate record {uid} in {source}")
        rows[uid] = row

    for path, blocks in inputs:
        source_paths.add(path)
        if path == HOUSING_EXTRAS:
            config = {key.lower(): value for _, _, entries in blocks for key, value in entries}
            if config.get("allowhouseteleporters") == "1" and config.get("limithouseteleporters") == "1":
                global_teleporters = number(config.get("maxhouseteleporters"))
            continue
        if path in PLAYER_ITEM_INPUTS or path in {CHAMPION_REWARDS, SHRINE_REWARDS, VANITY_SCRIPT, VANITY_CATEGORIES}:
            player_item_inputs[path] = blocks
            continue
        if path in SKILL_DATA_FILES:
            skill_inputs[path] = blocks
            continue
        if path == "pkg/std/blacksmithy/blacksmithy.cfg":
            metals = smithing_metals(blocks)
        basename = PurePosixPath(path).name.lower()
        package = "core" if path == NPC_INPUT else component(path.split("/")[-3 if "/config/" in path else -2])
        for kind, raw_key, entries in blocks:
            kind = kind.lower()
            fields = fields_of(entries)
            data = details(entries)
            label = fields.get("label") or fields.get("name") or raw_key
            if basename == "npcdesc.cfg" and kind == "npctemplate":
                key = f"{package}/{component(raw_key)}"
                props = dict(data["cprops"])
                add("npc", key, label.removeprefix("<random>").strip() or raw_key, path, data,
                    body_id=number(fields.get("objtype")), alignment=fields.get("alignment"),
                    slayer=props.get("Type", "").removeprefix("s") or None,
                    loot_group=number(fields.get("lootgroup") or props.get("lootgroup", "").removeprefix("i")))
            elif basename == "itemdesc.cfg" and kind in ITEM_TYPES:
                objtype = number(raw_key)
                if objtype is None or objtype < 0:
                    if omega25:
                        logging.warning("Ignoring item with invalid object type %s in %s", raw_key, path)
                        continue
                    raise ValueError(f"Invalid item objtype {raw_key} in {path}")
                items.setdefault(objtype, []).append((path, fields, data, kind, label))
            elif path == skills and kind == "skill":
                skill_id = number(raw_key)
                if not omega25 and skill_id in CLIENT_RESERVED_SKILLS:
                    data["client_placeholder"] = not ({"stradv", "dexadv", "intadv"} & fields.keys())
                add("skill", component(raw_key), label, path, data, skill_id=skill_id)
            elif path == CLASSES:
                name = raw_key.removeprefix("Is")
                add("class", component(name), name, path, {**data, "identifier": raw_key})
            elif path in {"pkg/std/carpentry/carpentry.cfg", "pkg/std/tailoring/tailoring.cfg"} and (
                number(raw_key) is not None and number(fields.get("difficulty")) is not None
                and re.fullmatch(r"[0-9]+(?:\.[0-9]+)?", fields.get("quality", ""))
            ):
                material_skill = 44 if kind == "carpentry" else 34
                key = prefix + object_key(number(raw_key))
                craft_materials[material_skill].append([
                    key, fields.get("name", ""), number(fields["difficulty"]), fields["quality"], data["cprops"],
                ])
            elif path in recipes and number(raw_key) is not None and (
                "skill" in fields or "material" in fields or omega25 and "scroll" in fields
            ):
                profession = recipes[path]
                item_id = number(fields.get("makedeed") or (
                    (fields.get("scroll") or fields.get("product_objtype")) if omega25 else
                    (fields.get("product_objtype") if profession == "cooking" else None)
                )) or number(raw_key)
                key = f"{profession}/{object_key(number(raw_key))}"
                recipe_label = (fields.get("menu_name") or label) if omega25 or profession == "cooking" else label
                add("recipe", key, recipe_label, path, data, profession=profession, item_id=item_id,
                    skill_min=number(fields.get("skill")))
                ingredient_fields = fields
                if profession == "blacksmithy":
                    ingredient_fields = {"materialtype": "Ingots", **fields}
                    if omega25 and number(fields.get("type")) == 99 and "material" in fields:
                        ingredient_fields.update(comaterialtype="Bones", comaterial=fields["material"])
                    elif "material2type" in fields and "material2" in fields:
                        ingredient_fields.update(comaterialtype=fields["material2type"], comaterial=fields["material2"])
                for position, (material_key, amount_key) in enumerate(
                    (("materialtype", "material"), ("comaterialtype", "comaterial")), 1
                ):
                    if amount_key in ingredient_fields:
                        material = ingredient_fields.get(material_key, "as defined by the crafting script")
                        ingredient = {"recipe_key": prefix + key, "material": material,
                                      "quantity_raw": ingredient_fields[amount_key]}
                        add("ingredient", f"{key}/{position}", material, path, ingredient,
                            parent_key=key, amount=number(ingredient_fields[amount_key]), ordinal=position)
            elif path in spawn_files and kind in {"spawn", "group", "spawndef"} or (
                path.endswith("/spawnpoints.cfg") and kind == "decor"
            ):
                source_kind = spawn_files.get(path, "placement")
                if source_kind == "npc-template":
                    label = fields.get("templatename") or label
                elif omega25:
                    label = fields.get("description") or label
                realm = fields.get("realm")
                source_id = source_kind
                if source_kind == "placement":
                    # Decor IDs are local to a facet file. Several facets can run in the same realm.
                    facet = PurePosixPath(path).parent.name
                    source_id = f"{source_kind}/{component(facet)}"
                key = f"{source_id}/{component(raw_key)}"
                # POL's config lookup keeps the first entry for a duplicate spawn definition ID.
                if source_kind == "npc-template" and f"spawn/{prefix}{key}" in rows:
                    continue
                add("spawn", key, label, path, data, spawn_type=source_kind, realm=realm,
                    x=number(fields.get("x")), y=number(fields.get("y")), z=number(fields.get("z")),
                    concurrency=number(fields.get("concurrency")), credits=number(fields.get("credits")))
                members = []
                for name, value in entries:
                    prop = name.lower()
                    if prop in {"spawn", "champion", "templatename"} or re.fullmatch(r"level\d+", prop):
                        members.append(("item" if source_kind == "item-group" else "npc", value, prop))
                if "pointdata" in fields:
                    try:
                        point = unpack_point(fields["pointdata"])
                        data["point_data"] = point
                        if len(point) >= 2 and isinstance(point[0], str) and point[0].lower() in {"npc", "item", "group"}:
                            members.append((point[0].lower(), str(point[1]), "placement"))
                    except ValueError as exc:
                        data["point_data_error"] = str(exc)
                for position, (target_kind, name, wave) in enumerate(members, 1):
                    if not name:
                        continue
                    target_id = object_key(number(name)) if target_kind == "item" and number(name) is not None else name
                    add("member", f"{key}/{position}", name, path,
                        {"source_reference": name}, parent_key=key,
                        target_kind=target_kind, target_key=target_id, wave=wave, ordinal=position)

    for objtype, variants in items.items():
        variants.sort(key=lambda variant: (variant[0] != ITEM_INPUT, variant[0]))
        path, fields, data, kind, label = variants[0]
        if len(variants) > 1:
            data["alternate_definitions"] = [
                {"source": other, "class": type_name, "fields": definition}
                for other, _, definition, type_name, _ in variants[1:]
            ]
        if omega25:
            label = re.sub(r"(?<=[a-z])(?=[A-Z])", " ", label)
        add("item", object_key(objtype), fields.get("desc") or label, path, data,
            objtype=objtype, graphic=number(fields.get("graphic")), item_class=kind,
            weight=fields.get("weight"), armor=number(fields.get("ar")))
    supplement_skills(rows, prefix, skill_inputs)
    if metals and f"skill/{prefix}7" in rows:
        rows[f"skill/{prefix}7"]["data"]["smithing_metals"] = metals
    for skill_id, materials in craft_materials.items():
        if materials:
            rows[f"skill/{prefix}{skill_id}"]["data"]["craft_materials"] = sorted(materials, key=lambda row: (row[2], row[0]))
    add_player_items(rows, player_item_inputs, global_teleporters)
    missing = {NPC_INPUT, ITEM_INPUT, *spawn_files} - source_paths
    if missing:
        raise ValueError(f"Required source files missing: {', '.join(sorted(missing))}")
    for required in ("npc/", "item/", "spawn/"):
        if not any(key.startswith(required) for key in rows):
            raise ValueError(f"No records parsed for {required}. Refusing a partial snapshot.")
    return rows


def supplement_skills(rows, prefix, inputs):
    circles = {number(key): fields_of(fields) for kind, key, fields in inputs.get(SPELL_CIRCLES, [])
               if kind.lower() == "circle"}
    spells = []
    for kind, key, fields in inputs.get(SPELLS, []):
        if kind.lower() != "spell":
            continue
        props = fields_of(fields)
        circle = number(props.get("circle"))
        circle_props = circles.get(circle, {})
        reagents = [unquote(value) for name, value in fields if name.lower() == "reagent"]
        spells.append([number(key), props.get("name", key), circle,
                       number(circle_props.get("difficulty")), number(circle_props.get("mana")),
                       ", ".join(reagents), props.get("powerwords")])
    if spells and all(all(value is not None for value in spell[:5]) for spell in spells) and "skill/" + prefix + "25" in rows:
        rows["skill/" + prefix + "25"]["data"]["spells"] = sorted(spells, key=lambda row: row[0])

    catches = []
    for kind, key, fields in inputs.get(FISH_CATCHES, []):
        if kind.lower() != "fish":
            continue
        props = fields_of(fields)
        objtype = number(props.get("objtype") or props.get("objtypeeast"))
        item_key = prefix + object_key(objtype) if objtype is not None else ""
        item = rows.get("item/" + item_key)
        catches.append([item["label"] if item else key, item_key if item else "",
                        props.get("tier", ""), props.get("location", ""), props.get("realm", ""),
                        number(props.get("minskill"))])
    if catches and "skill/" + prefix + "18" in rows:
        rows["skill/" + prefix + "18"]["data"]["catches"] = catches
    bands = inputs.get(OMEGA25_FISHING, [])
    if bands and "skill/" + prefix + "18" in rows:
        rows["skill/" + prefix + "18"]["data"]["fishing_bands"] = bands

    reagents = {}
    for kind, key, fields in inputs.get(OMEGA25_ALCHEMY, []):
        if kind.lower() != "alchemy":
            continue
        objtype = number(key)
        if objtype is not None:
            reagent = rows.get("item/" + prefix + object_key(objtype), {}).get("label", object_key(objtype))
            for name, value in fields:
                if name.lower() == "potion":
                    reagents.setdefault(unquote(value).lower(), []).append(reagent)
    for skill_id, file in [(0, OMEGA25_ALCHEMY), (30, POISON_BREWING)]:
        potions = []
        for kind, key, fields in inputs.get(file, []):
            if kind.lower() != "potion":
                continue
            props = fields_of(fields)
            difficulty = number(props.get("skill"))
            amount = number(props.get("reagent_amount"))
            if difficulty is not None and amount is not None:
                potions.append([key.replace("_", " "), difficulty, amount, ", ".join(reagents.get(key.lower(), []))])
        skill = rows.get(f"skill/{prefix}{skill_id}")
        if skill and potions:
            skill["data"]["potions"] = sorted(potions, key=lambda row: (row[1], row[0]))


def omega25_fishing_bands(source):
    """Recognize the skill-roll and three outcome branches used by Live-Shard."""
    source = "\n".join(strip_comments(line) for line in source.splitlines())
    roll = re.search(r"(?is)GetEffectiveSkill\(\s*character\s*,\s*SKILLID_FISHING\s*\)\s*;"
                     r"\s*var\s+thisone\s*:=\s*Random\(currentskill\)\s*\+\s*1\s*;", source)
    bands = re.search(r"(?is)\bif\s*\(thisone\s*<\s*(\d+)\s*\)(.*?)"
                      r"\belseif\s*\(thisone\s*<\s*(\d+)\s*\)(.*?)\belse\b(.*?)\bendif\b", source)
    if not roll or not bands:
        return []
    low, high = map(int, (bands[1], bands[3]))
    if not (1 < low < high and "UOBJ_FISH_START" in bands[2]
            and "UOBJ_SFISH_START" in bands[4] and re.search(r"Random\(\d+\)\s*\+\s*0xA368", bands[5], re.I)):
        return []
    return [["Common fish", 1, low - 1], ["Special fish", low, high - 1], ["High-tier fish", high, None]]
