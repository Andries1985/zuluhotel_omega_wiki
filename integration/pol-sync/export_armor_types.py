"""Export armor families from each shard's item helpers and tailoring recipes."""
import argparse
import json
import re
import subprocess
from pathlib import Path


FAMILIES = {
    "Leather": "leather",
    "StuddedLeather": "studded",
    "Chainmail": "chainmail",
    "Ringmail": "ringmail",
    "Platemail": "plate",
    "Bone": "bone",
}


def source(repo, revision, path):
    text = subprocess.check_output(["git", "-C", repo, "show", f"{revision}:{path}"])
    return re.sub(r"/\*.*?\*/|//[^\n]*", "", text.decode("utf-8-sig", "replace"), flags=re.S)


def armor_types(repo, revision):
    revision = subprocess.check_output(["git", "-C", repo, "rev-parse", revision], text=True).strip()
    itemutil = source(repo, revision, "scripts/include/itemutil.inc")
    graphics = {}
    for family, label in FAMILIES.items():
        match = re.search(
            rf"^function\s+Get{family}ArmorGraphics\(\s*\)\s*return\s*\{{([^}}]+)\}}",
            itemutil, re.M | re.I,
        )
        if not match:
            raise ValueError(f"{revision}: no graphic list for {family}")
        for value in match[1].split(","):
            graphic = int(value.strip(), 0)
            if graphic in graphics and graphics[graphic] != label:
                raise ValueError(f"{revision}: ambiguous armor family for {value}")
            graphics[graphic] = label

    # Crafting materials identify cloth and hide recipes outside the restricted armor families.
    tailoring = source(repo, revision, "pkg/std/tailoring/tailoring.cfg")
    materials = {}
    for objtype, entry in re.findall(r"^Tailoring\s+(0x[\da-f]+)\s*\{([^{}]*)\}", tailoring, re.M | re.I):
        material = re.search(r"^\s*MaterialType\s+(Cloth|Hide)\b", entry, re.M | re.I)
        if material:
            materials[int(objtype, 0)] = "cloth" if material[1].lower() == "cloth" else "leather"
        else:
            # The legacy tailor's menu encodes cloth as category 2 and hides as category 1.
            legacy = re.search(r"^\s*Type\s+([12])\d\b", entry, re.M | re.I)
            if legacy:
                materials[int(objtype, 0)] = "cloth" if legacy[1] == "2" else "leather"
    if not materials:
        raise ValueError(f"{revision}: no cloth or hide tailoring recipes")
    return {"revision": revision, "graphics": dict(sorted(graphics.items())),
            "materials": dict(sorted(materials.items()))}


if __name__ == "__main__":
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("--omega25", nargs=2, metavar=("REPO", "REVISION"), required=True)
    parser.add_argument("--omega3", nargs=2, metavar=("REPO", "REVISION"), required=True)
    parser.add_argument("--output", type=Path, required=True)
    args = parser.parse_args()
    types = {shard: armor_types(*getattr(args, shard)) for shard in ("omega25", "omega3")}
    args.output.write_text(json.dumps(types, separators=(",", ":")) + "\n", encoding="utf-8")
