"""Join item definitions to player acquisition routes within one POL shard."""

import re
from collections import defaultdict

MERCHANTS = "config/mrcspawn.cfg"
LOOT = "config/nlootgroup.cfg"
CACHE_CATEGORIES = "pkg/opt/omegacache/categories.cfg"
INPUTS = {MERCHANTS, LOOT, CACHE_CATEGORIES}
CHAMPION_REWARDS = "pkg/opt/champspawns/include/rewards.inc"
SHRINE_REWARDS = "pkg/opt/shrinelords/include/shrinepieces.inc"
VANITY_SCRIPT = "pkg/opt/vanityshop/vanityshop.src"
VANITY_CATEGORIES = "pkg/opt/vanityshop/categories.cfg"

MATERIALS = {"cloth", "clothandfibre", "gems", "hides", "ingots", "logs", "ores", "seeds", "reagents"}
CONSUMABLES = {"bandages", "food", "potions", "rawfoodandherbs", "fish", "crustaceans"}
TOOLS = {"miningmaterials", "fishingtools", "tinkering", "cartography"}
CRAFT_EQUIPMENT = {"blacksmithy", "bowcraft", "carpentry", "tailoring", "tinkering"}
# Omega 2.5 Info Vault Pentagram Items, matched to unique equipment definitions on Live-Shard.
# The shards can assign different object IDs to the same reward.
OMEGA25_PENTAGRAM_GEAR = {
    "Holy": (0x033D, 0x033F, 0x0341, 0x0343, 0x0345, 0x0347, 0x0349,
             0x034B, 0x034D, 0x034F, 0x0351, 0x0353, 0x0355),
    "Water": (0x7591, 0x7592, 0x7593, 0x7594, 0x7595, 0x7596, 0x7597,
              0x7598, 0x7599, 0x759A, 0x759B, 0x759C, 0x75A0),
    "Earth": (0xF042, 0xF043, 0xF044, 0xF045, 0xF046, 0xF047,
              0xF049, 0xF050, 0xF051, 0xF052, 0xF053, 0xF054, 0xF055),
    "Air": (0xF074, 0xF075, 0xF076, 0xF077, 0xF078, 0xF079,
            0xF080, 0xF081, 0xF082, 0xF083, 0xF084, 0xF085, 0xF086),
    "Fire": (0xF096, 0xF097, 0xF098, 0xF099, 0xF100, 0xF101, 0xF102,
             0xF103, 0xF104, 0xF105, 0xF106, 0xF107, 0xF108),
    "Shadow": (0xF118, 0xF119, 0xF120, 0xF121, 0xF122, 0xF123, 0xF124,
               0xF125, 0xF126, 0xF127, 0xF128, 0xF129, 0xF130),
    "Poison": (0xF140, 0xF141, 0xF142, 0xF143, 0xF144, 0xF145, 0xF146,
               0xF147, 0xF148, 0xF149, 0xF150, 0xF151, 0xF152),
}


def objtype(value):
    if not re.fullmatch(r"(?:0x[0-9a-f]+|[0-9]+)", value, re.I):
        return None
    return int(value, 16 if value.lower().startswith("0x") else 10)


def shrine_rewards(text):
    """Read the fixed equipment and nine piece IDs declared by each shrine set."""
    data = text.split("function ShrineSetData(", 1)[-1].split("endfunction", 1)[0]
    sets = []
    for element, fields in re.findall(r'(?ms)^\s*"([a-z]+)":\s*return struct\{(.*?)\};', data):
        pieces = re.search(r"\bobjtypes\s*:=\s*array\{([^}]+)\}", fields)
        weapon = re.search(r"\bweapon\s*:=\s*(0x[0-9a-f]+|0)\b", fields, re.I)
        # Current shrine sets list individual rewards in nested prize records.
        prizes = re.search(r"\bprizes\s*:=\s*array\{((?:[^{}]|\{[^{}]*\})*)\}", fields)
        if prizes:
            prize_ids = re.findall(r"\bobjtype\s*:=\s*(0x[0-9a-f]+|[0-9]+)\b", prizes[1], re.I)
            equipment = [value for token in prize_ids if (value := objtype(token))]
        else:
            equipment = [objtype(weapon[1])] if weapon and objtype(weapon[1]) else []
        if not pieces or not equipment:
            continue
        piece_ids = [objtype(token.strip()) for token in pieces[1].split(",")]
        if len(set(piece_ids)) != 9 or len(piece_ids) != 9 or None in piece_ids:
            raise ValueError(f"Invalid shrine piece set: {element}")
        for armor in re.findall(r"\b(?:leather|plate)\s*:=\s*array\{([^}]+)\}", fields):
            equipment.extend(objtype(token.strip()) for token in armor.split(","))
        if None in equipment:
            raise ValueError(f"Invalid shrine reward set: {element}")
        sets.append([element, piece_ids, equipment])
    if not sets:
        raise ValueError("No fixed shrine rewards found")
    return sets


def equipment_category(row, properties, cache_category):
    kind = row["item_class"]
    if kind == "weapon":
        return "weapons"
    if kind == "armor":
        name = properties.get("name", "") + " " + row["label"]
        return "shields" if "shield" in name.lower() else "armor"
    if row["objtype"] == 0x0F0E:
        return "materials"
    cache = cache_category.lower()
    if cache in MATERIALS:
        return "materials"
    if cache in CONSUMABLES or cache.endswith("scrolls") or cache == "ammo":
        return "consumables"
    if cache in TOOLS:
        return "tools"
    return ""


def loot_targets(blocks, resolve):
    groups = {}
    pools = {}
    for kind, name, entries in blocks:
        kind = kind.lower()
        if kind == "lootgroup":
            pools[name.lower()] = entries
        elif kind == "group":
            groups[name.lower()] = entries

    def expand(entries, group, seen):
        for field, value in entries:
            parts = value.split()
            field = field.lower()
            index = 0 if group or field in {"group", "unique"} else 1
            if len(parts) <= index or parts[index + 1:index + 2] == ["0"]:
                continue
            target = parts[index].lower()
            if field in {"random", "group"}:
                if target in groups and target not in seen:
                    yield from expand(groups[target], True, seen | {target})
            elif field in {"item", "stack", "unique"}:
                item = resolve(target)
                if item is not None:
                    yield item

    return {name: set(expand(entries, False, set())) for name, entries in pools.items()}


def champion_bag(text):
    """Extract the eligibility gate and named additions in both bag implementations."""
    threshold = re.search(r"(?m)^\s*const\s+CHAMP_BAG_MIN_KILLS\s*:=\s*([1-9]\d*)\s*;", text)
    if not threshold or not re.search(r"\bif\s*\(\s*kills\s*>=\s*CHAMP_BAG_MIN_KILLS\s*\)", text):
        return []
    bag = re.search(r"(?ims)^function\s+GiveChampionBag\([^\n]*\).*?^endfunction", text)
    if not bag:
        return []
    return [["Bag", threshold[1], re.findall(
        r'\bAddChampionReward\s*\(\s*(?:bag|rewards)\s*,\s*"([A-Za-z0-9_]+)"\s*,', bag[0]
    )]]


def vanity_rules(text):
    """Read the explicit overrides to the shop's regular one-of-each listing."""
    function = re.search(r"(?ims)^function\s+GetConfigItems\([^\n]*\).*?^endfunction", text)
    if not function:
        raise ValueError("Vanity Shop stock function is missing")
    source = re.sub(r"//[^\n]*", "", function[0])
    branches = re.split(r'(?im)^\s*(?:if|elseif)\s*\(\s*key\s*==\s*"(0x[0-9a-f]+)"\s*\)', source)
    if len(branches) == 1 or not re.search(
        r"(?im)^\s*else\s*\n\s*AddVanityItem\(key, element, clean_desc, 1\);", branches[-1]
    ):
        raise ValueError("Vanity Shop default stock rules need review")
    rules = []
    for key, body in zip(branches[1::2], branches[2::2], strict=True):
        body = re.split(r"(?im)^\s*else\s*$", body, maxsplit=1)[0].strip()
        amounts = re.findall(r"(?im)^\s*AddVanityItem\(key, element, clean_desc, ([1-9]\d*)\);\s*$", body)
        if body and len(amounts) != len(body.splitlines()):
            raise ValueError(f"Unrecognized Vanity Shop stock rule for {key}")
        rules.append(["Vanity", key, [["Amount", n] for n in amounts]])
    return rules


def house_profile(item, stock, global_teleporters):
    fields = {name.lower(): value for name, value in item["data"]["properties"]}
    script = fields.get("script", "").lower()
    custom = script == "scripts/customhousedeed" and item["source"] == "pkg/multis/customhousing/config/itemdesc.cfg"
    if not custom and (not fields.get("houseobjtype") or script not in {
        "housedeed", ":house:multideed/use", "multideed/use",
    }):
        return None
    gold = objtype(fields.get("vendorsellsfor", ""))
    tokens = objtype(fields.get("vanitycost", ""))
    if not (stock and gold or tokens):
        return None
    props = {name.lower(): value for name, value in item["data"]["cprops"]}
    name = re.sub(r"^deed to (?:an? |the )?", "", item["label"], flags=re.I)
    if not name or objtype(name) is not None:
        return None
    data = {"name": name, "custom": custom}
    if stock and gold:
        data.update(gold=gold, vendors=sorted(stock))
    if tokens:
        data["tokens"] = tokens
    teleport_field = "numtele" if script == "housedeed" else "numteleporters"
    for field, key in (("numlockdowns", "lockdowns"), ("numsecure", "secure"), (teleport_field, "teleporters")):
        value = objtype(props.get(field, "").removeprefix("i"))
        if value is not None:
            data[key] = value
    if not custom and global_teleporters is not None:
        data.setdefault("teleporters", global_teleporters)
    return data


def add_player_items(rows, inputs, global_teleporters=None):
    missing = INPUTS - inputs.keys()
    if missing:
        raise ValueError(f"Missing player item sources: {', '.join(sorted(missing))}")
    items = {r["objtype"]: r for r in rows.values() if r["kind"] == "item"}
    npcs = [r for r in rows.values() if r["kind"] == "npc"]
    recipes = [r for r in rows.values() if r["kind"] == "recipe"]
    aliases = defaultdict(set)
    for item_id, item in items.items():
        for field, name in item["data"]["properties"]:
            if field.lower() == "name":
                aliases[name.lower()].add(item_id)

    def resolve(token):
        numeric = objtype(token)
        if numeric is not None:
            return numeric if numeric in items else None
        matches = aliases.get(token.lower(), set())
        return next(iter(matches)) if len(matches) == 1 else None

    cache = {}
    for kind, category, entries in inputs[CACHE_CATEGORIES]:
        if kind.lower() == "category":
            for key, _ in entries:
                item_id = objtype(key)
                if item_id is not None:
                    cache.setdefault(item_id, category)

    sources = defaultdict(lambda: defaultdict(set))
    drops = {}
    champion_profiles = {}
    pentagram_pieces = set()
    if any(item["key"].startswith("omega25/") for item in items.values()):
        pieces_by_element = defaultdict(dict)
        for item_id, item in items.items():
            match = re.fullmatch(r"(\w+) Pentagram Piece ([1-9])", item["label"])
            if match and item["source"] == "pkg/opt/zuluitems/itemdesc.cfg":
                pieces_by_element[match[1]][match[2]] = item_id
        for element, gear in OMEGA25_PENTAGRAM_GEAR.items():
            pieces = pieces_by_element[element]
            if len(pieces) != 9:
                continue
            pentagram_pieces.update(pieces.values())
            keys = {items[item_id]["key"] for item_id in pieces.values()}
            for item_id in gear:
                item = items.get(item_id)
                if item and item["item_class"] in {"armor", "weapon"} and item["label"].endswith(f"of the {element} Element"):
                    sources[item_id]["exchange"].update(keys)
    else:
        for _, piece_ids, gear in inputs.get(SHRINE_REWARDS, []):
            if not all(item_id in items for item_id in piece_ids):
                continue
            pentagram_pieces.update(piece_ids)
            keys = {items[item_id]["key"] for item_id in piece_ids}
            for item_id in gear:
                item = items.get(item_id)
                if item and item["item_class"] in {"armor", "weapon"}:
                    sources[item_id]["exchange"].update(keys)
    for item_id in pentagram_pieces:
        sources.setdefault(item_id, defaultdict(set))
    champion_bag_data = inputs.get(CHAMPION_REWARDS, [])
    if champion_bag_data:
        _, minimum_kills, names = champion_bag_data[0]
        rewards = {item_id for name in names if (item_id := resolve(name)) is not None}
        npc_keys = {npc["key"] for npc in npcs}
        for member in rows.values():
            if member["kind"] != "member" or member["wave"] != "champion":
                continue
            prefix = "omega25/" if member["key"].startswith("omega25/") else ""
            npc_key = prefix + "core/" + member["target_key"].lower()
            if npc_key in npc_keys:
                champion_profiles[npc_key] = (int(minimum_kills), rewards)
                for item_id in rewards:
                    sources[item_id]["champion"].add(npc_key)
    for recipe in recipes:
        item = items.get(recipe["item_id"])
        if not item:
            continue
        equipment = item["item_class"] in {"weapon", "armor"}
        if (equipment and recipe["profession"] in CRAFT_EQUIPMENT) or (
            not equipment and "product_objtype" in {name.lower() for name, _ in recipe["data"]["properties"]}
        ):
            sources[item["objtype"]]["craft"].add(recipe["key"])

    stock = {}
    merchant_types = {}
    for kind, name, entries in inputs[MERCHANTS]:
        if kind.lower() == "productgroup":
            stock[name.lower()] = {resolve(value.split()[0]) for field, value in entries
                                   if field.lower() == "item" and value and value.split()[1:2] != ["0"]}
        elif kind.lower() == "merchanttype":
            merchant_types[name.lower()] = [value.lower() for field, value in entries if field.lower() == "sells"]

    deed_stock = defaultdict(set)
    for merchant, groups in merchant_types.items():
        for group in groups:
            for item_id in stock.get(group, set()) - {None}:
                deed_stock[item_id].add(merchant)
    house_names = defaultdict(list)
    for item_id, item in items.items():
        profile = house_profile(item, deed_stock[item_id], global_teleporters)
        if profile:
            item["data"]["housing"] = profile
            house_names[profile["name"].casefold()].append((item_id, profile))
    for variants in house_names.values():
        for index, (_, profile) in enumerate(sorted(variants), 1):
            if index > 1:
                profile["variant"] = index

    vanity_amounts = {objtype(key): [int(amount) for _, amount in entries]
                      for _, key, entries in inputs[VANITY_SCRIPT]}
    vanity_labels = {}
    for _, _, entries in inputs.get(VANITY_CATEGORIES, []):
        for field, value in entries:
            parts = value.split(maxsplit=1)
            if field.lower() == "category" and len(parts) == 2:
                vanity_labels[parts[0].lower()] = parts[1]
    fallback = next(reversed(vanity_labels), "")
    for item_id, item in items.items():
        fields = {name.lower(): value for name, value in item["data"]["properties"]}
        price = objtype(fields.get("vanitycost", ""))
        amounts = vanity_amounts.get(item_id, [1])
        if price and amounts:
            category = fields.get("vanitycategory", "").lower()
            label = fields.get("desc", item["label"]).split("%", 1)[0].strip()
            item["data"]["vanity"] = {"name": label or item["label"], "price": price, "amounts": amounts,
                                      "category": vanity_labels.get(category, vanity_labels.get(fallback, ""))}

    loot = loot_targets(inputs[LOOT], resolve)
    for npc in npcs:
        properties = {name.lower(): value for name, value in npc["data"]["properties"]}
        cprops = {name.lower(): value for name, value in npc["data"]["cprops"]}
        merchant = cprops.get("merchanttype", "").removeprefix("s").lower()
        for group in merchant_types.get(merchant, []):
            for item_id in stock.get(group, set()) - {None}:
                sources[item_id]["vendor"].add(merchant)
        if properties.get("privs", "").lower() == "invul" or cprops.get("noloot") in {"i1", "1"}:
            continue
        targets = loot.get(str(npc["loot_group"]), set())
        drops[npc["key"]] = targets
        for item_id in targets:
            sources[item_id]["loot"].add(npc["key"])

    for item_id, section in cache.items():
        if item_id not in items:
            continue
        item = items[item_id]
        properties = {name.lower(): value for name, value in item["data"]["properties"]}
        # The harvest scripts use the package's HarvestChance entries and these two common yields.
        if item["source"] == "pkg/std/mining/itemdesc.cfg" and section.lower() == "ores" and (
            item_id == 0x6009 or "harvestchance" in properties
        ):
            sources[item_id]["gather"].add("45")
        if item["source"] == "pkg/std/lumberjacking/itemdesc.cfg" and section.lower() == "logs" and (
            properties.get("name", "").lower() == "log" or "harvestchance" in properties
        ):
            sources[item_id]["gather"].add("44")

    for item_id, paths in sources.items():
        item = items[item_id]
        data = item["data"]
        properties = {name.lower(): value for name, value in data["properties"]}
        cprops = {name.lower(): value for name, value in data["cprops"]}
        if objtype(item["label"]) is not None or not item["label"].strip():
            continue
        if cprops.get("noloot") in {"i1", "1"} or item_id in {0x1F020, 0x1F022, 0x86EF, 0x86DF}:
            continue
        section = cache.get(item_id, "")
        is_reward = "champion" in paths or item_id in pentagram_pieces
        category = equipment_category(item, properties, section) or ("rewards" if is_reward else "")
        if category:
            data["player_item"] = {
                "category": category,
                "cache_category": section,
                "sources": {kind: sorted(keys) if kind in {"loot", "exchange"} else sorted(keys)[:8]
                            for kind, keys in paths.items()},
                "totals": {kind: len(keys) for kind, keys in paths.items()},
            }

    variants = defaultdict(list)
    grades = {"m": "Mystical", "s": "Swift", "stygian": "Stygian"}
    for item in items.values():
        profile = item["data"].get("player_item")
        if not profile or profile["category"] != "weapons":
            continue
        props = {field.lower(): value for field, value in item["data"]["properties"]}
        name = props.get("name", "").lower()
        match = re.fullmatch(r"(stygian|m|s)(.+)", name)
        if not match:
            continue
        base_id = resolve(match[2])
        if base_id is None:
            continue
        base = items[base_id]
        base_profile = base["data"].get("player_item")
        base_props = {field.lower(): value for field, value in base["data"]["properties"]}
        if (base_profile and base_profile["category"] == "weapons" and item["label"] == base["label"]
                and props.get("attribute") and props.get("attribute") == base_props.get("attribute")):
            grade = grades[match[1]]
            profile["variant"] = grade
            profile["base"] = base["key"]
            variants[base_id].append([grade, item["key"]])
    for base_id, entries in variants.items():
        items[base_id]["data"]["player_item"]["variants"] = sorted(entries)

    visible = {item_id for item_id, item in items.items() if "player_item" in item["data"]}
    drop_keys = {
        key: sorted(items[item_id]["key"] for item_id in targets & visible)
        for key, targets in drops.items() if targets
    }
    for npc in npcs:
        if drop_keys.get(npc["key"]):
            npc["data"]["player_drops"] = drop_keys[npc["key"]]
        if npc["key"] in champion_profiles:
            minimum_kills, rewards = champion_profiles[npc["key"]]
            npc["data"]["champion_rewards"] = {
                "minimum_kills": minimum_kills,
                "items": sorted(items[item_id]["key"] for item_id in rewards & visible),
            }

    # A recipe may name a material class, such as a choice of ingot, instead of an item.
    # Resolve exact object references only so that choices remain visible as plain text.
    for row in rows.values():
        if row["kind"] == "ingredient":
            item_id = resolve(row["data"]["material"])
            if item_id in visible:
                row["data"]["item_key"] = items[item_id]["key"]
                row["label"] = re.sub(r"%[^%]*%|%[a-z]+\b", "", items[item_id]["label"], flags=re.I)
        elif row["kind"] == "recipe" and row["item_id"] in visible:
            item = items[row["item_id"]]
            row["data"]["item_key"] = item["key"]
            if objtype(row["label"]) is not None:
                row["label"] = item["label"]
