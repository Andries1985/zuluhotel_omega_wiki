"""Export Craft of Omega rules from reviewed shard refs into the extension."""

import argparse
import json
import subprocess
from pathlib import Path

from pol_catalog import fields_of, number, object_key, parse_blocks


def git(repo, *args):
    return subprocess.check_output(["git", "-C", str(repo), *args]).decode("utf-8-sig", "replace")


def rules(repo, ref):
    commit = git(repo, "rev-parse", "--verify", f"{ref}^{{commit}}").strip()

    def blocks(path):
        return parse_blocks(git(repo, "show", f"{commit}:{path}"), path)

    slayers = {}
    for kind, key, entries in blocks("pkg/systems/combat/config/hitscriptdesc.cfg"):
        fields = fields_of(entries)
        if kind.lower() == "enchantment" and fields.get("hitscripttype") == "Slayer":
            slayers[f"slayer-{key}"] = [fields["name"], fields["type"].split()]

    ores = {}
    for kind, key, entries in blocks("pkg/std/blacksmithy/blacksmithy.cfg"):
        fields = fields_of(entries)
        objtype = number(key)
        difficulty = number(fields.get("difficulty"))
        if kind.lower() != "blacksmithy" or objtype is None or difficulty is None or "quality" not in fields:
            continue
        damage = {element: int(percent) for element, percent in
                  (entry.split(":") for entry in fields.get("elemdamage", "").split())}
        ores[object_key(objtype)] = {
            "name": fields.get("name") or "Iron", "difficulty": difficulty,
            "quality": float(fields["quality"]), "elements": damage, "slays": fields.get("slaytype", "").split(),
        }

    enchantable = [
        name.lower() for kind, key, entries in blocks("pkg/systems/combat/config/enchantableitems.cfg")
        if kind.lower() == "group" and key == "1" for name, enabled in entries if number(enabled)
    ]
    if not slayers or not ores or not enchantable:
        raise ValueError(f"{repo}: missing slayers, ingots, or eligible weapons")
    return {"commit": commit, "slayers": slayers, "ores": ores, "enchantable": sorted(set(enchantable))}


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("omega25", type=Path)
    parser.add_argument("omega3", type=Path)
    parser.add_argument("--omega25-ref", default="origin/Live-Shard")
    parser.add_argument("--omega3-ref", default="origin/develop")
    args = parser.parse_args()
    payload = {"omega25": rules(args.omega25, args.omega25_ref), "omega3": rules(args.omega3, args.omega3_ref)}
    target = Path(__file__).with_name("ZhoPolSync") / "craft-of-omega-rules.json"
    target.write_text(json.dumps(payload, ensure_ascii=False, indent=2) + "\n", encoding="utf-8")


if __name__ == "__main__":
    main()
