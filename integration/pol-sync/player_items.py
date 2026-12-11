"""Join item definitions to player acquisition routes within one POL shard."""

import re
from collections import defaultdict

MERCHANTS = "config/mrcspawn.cfg"
LOOT = "config/nlootgroup.cfg"
CACHE_CATEGORIES = "pkg/opt/omegacache/categories.cfg"
INPUTS = {MERCHANTS, LOOT, CACHE_CATEGORIES}

MATERIALS = {"cloth", "clothandfibre", "gems", "hides", "ingots", "logs", "ores", "seeds", "reagents"}
CONSUMABLES = {"bandages", "food", "potions", "rawfoodandherbs", "fish", "crustaceans"}
TOOLS = {"miningmaterials", "fishingtools", "tinkering", "cartography"}
CRAFT_EQUIPMENT = {"blacksmithy", "bowcraft", "carpentry", "tailoring", "tinkering"}


def objtype(value):
    if not re.fullmatch(r"(?:0x[0-9a-f]+|[0-9]+)", value, re.I):
        return None
    return int(value, 16 if value.lower().startswith("0x") else 10)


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


def add_player_items(rows, inputs):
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
        for item_id in loot.get(str(npc["loot_group"]), set()):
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
        category = equipment_category(item, properties, section)
        if category:
            data["player_item"] = {
                "category": category,
                "cache_category": section,
                "sources": {kind: sorted(keys)[:8] for kind, keys in paths.items()},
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
