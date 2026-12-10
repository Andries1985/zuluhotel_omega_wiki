#!/usr/bin/env python3
"""Build the wiki's explicit NPC subgroup index from config/npcdesc.cfg on stdin."""

import json
import re
import sys

from pol_catalog import component, details, parse_blocks


# Restrict source headings to the families the subgroup can actually contain.
# Some older blocks have no CATEGORY marker after the next section starts.
SUBGROUPS = {
    "animal boss": ("Animal Boss", {"Animal"}),
    "black orcs": ("Black Orcs", {"Orc"}),
    "champion boss": ("Champion Boss", {"Champion"}),
    "daemon boss": ("Daemon Boss", {"Daemon", "Undead"}),
    "donator animals": ("Donator Animals", {"Miscellaneous"}),
    "dragon boss": ("Dragon Boss", {"Dragonkin"}),
    "dragons": ("Dragons", {"Dragonkin"}),
    "drakes": ("Drakes", {"Dragonkin"}),
    "elemental boss": ("Elemental Boss", {"Elemental"}),
    "elemental lesser boss": ("Elemental Boss", {"Elemental"}),
    "elemental super boss": ("Elemental Boss", {"Elemental"}),
    "elemental summons": ("Summon", {"Elemental"}),
    "frenzied ostards": ("Frenzied Ostards", {"Animal"}),
    "gargoyle boss": ("Gargoyle Boss", {"Gargoyle"}),
    "giantkin boss": ("Giantkin Boss", {"Giantkin"}),
    "golems": ("Golems", {"Animated"}),
    "harder elemental lesser boss": ("Elemental Boss", {"Elemental"}),
    "human boss": ("Human Boss", {"Human"}),
    "kobolds": ("Kobolds", {"Orc"}),
    "lizardmen": ("Lizardmen", {"Dragonkin"}),
    "minotaurs & satyrs": ("Minotaurs & Satyrs", {"Orc"}),
    "mounts": ("Mounts", {"Animal", "Daemon"}),
    "ophidian boss": ("Ophidian Boss", {"Ophidian", "Orc"}),
    "orc boss": ("Orc Boss", {"Orc"}),
    "ostards": ("Ostards", {"Animal"}),
    "plant boss": ("Plant Boss", {"Plant"}),
    "ratmen boss": ("Ratmen Boss", {"Ratkin"}),
    "ratmen lesser boss": ("Ratmen Boss", {"Ratkin"}),
    "ratmen super boss": ("Ratmen Boss", {"Ratkin"}),
    "shrine lords": ("Shrine Lords", {"Elemental", "Slime"}),
    "skeletons, mummys, zombies": ("Skeletons, Mummys, Zombies", {"Undead"}),
    "slime boss": ("Slime Boss", {"Slime"}),
    "summon": ("Summon", {"Elemental", "Human"}),
    "terathan boss": ("Terathan Boss", {"Terathan"}),
    "testing mobs": ("Testing Mobs", {"Animal"}),
    "testnpcs": ("Testnpcs", {"Miscellaneous"}),
    "troll boss": ("Troll Boss", {"Troll"}),
    "undead boss": ("Undead Boss", {"Undead"}),
    "unknown": ("Unknown", {"Human"}),
}


def build_index(text):
    family_by_template = {
        key.lower(): dict(details(entries)["cprops"]).get("Type", "").removeprefix("s")
        for kind, key, entries in parse_blocks(text, "config/npcdesc.cfg")
        if kind.lower() == "npctemplate"
    }
    categories = {}
    section = None
    for line in text.splitlines():
        heading = re.match(r"^\s*//\s*CATEGORY:\s*(.+?)\s*$", line, re.I)
        if heading:
            name = heading[1].split(" (", 1)[0].strip().lower()
            name = re.sub(r"\bboss(?:['’]s|es)\b", "boss", name)
            section = SUBGROUPS.get(name)
            continue
        template = re.match(r"^\s*NpcTemplate\s+(\S+)", line, re.I)
        if section and template:
            title, families = section
            key = template[1].lower()
            family = family_by_template.get(key)
            if family in families:
                categories["core/" + component(key)] = [title, family]
    return categories


if __name__ == "__main__":
    raw = sys.stdin.buffer.read()
    try:
        source = raw.decode("utf-8-sig")
    except UnicodeDecodeError:
        source = raw.decode("cp1252")
    lines = (
        "  " + json.dumps(key) + ": " + json.dumps(value, ensure_ascii=False)
        for key, value in sorted(build_index(source).items())
    )
    print("{\n" + ",\n".join(lines) + "\n}")
