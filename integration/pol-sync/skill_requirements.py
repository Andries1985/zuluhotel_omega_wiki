"""Publish reviewed POL rule tables only for the source files they describe."""

import json
import logging
import subprocess
from pathlib import Path


def add_reviewed_requirements(rows, previous, repo, commit, shard):
    manifest = json.loads(Path(__file__).with_name("skill-requirements.json").read_text(encoding="utf-8"))
    profiles = {key: value for key, value in manifest.items() if shard in value["sources"]}
    paths = sorted({path for profile in profiles.values() for path in profile["sources"][shard]})
    listing = subprocess.check_output(["git", "-C", str(repo), "ls-tree", "-r", "-z", commit, "--", *paths])
    objects = {}
    for entry in listing.split(b"\0"):
        if entry:
            meta, path = entry.split(b"\t", 1)
            mode, kind, oid = meta.decode().split()
            if kind == "blob" and mode != "120000":
                objects[path.decode()] = oid

    prefix = "omega25/" if shard == "omega25" else ""
    for skill_id, profile in profiles.items():
        key = f"skill/{prefix}{skill_id}"
        if key not in rows:
            continue
        data = rows[key]["data"]
        tables = profile["tables"] + profile.get("shard_tables", {}).get(shard, [])
        changed = [path for path, oid in profile["sources"][shard].items() if objects.get(path) != oid]
        if changed:
            logging.warning("%s skill %s requires source review: %s", shard, skill_id, ", ".join(changed))
            old = previous.get(key, {}).get("data", {}).get("requirements")
            data["requirements"] = {**(old or {"tables": tables}), "review_pending": True}
        else:
            data["requirements"] = {"tables": tables}

    structured = {18: "fishing_bands" if shard == "omega25" else "catches", 25: "spells"}
    structured[0 if shard == "omega25" else 30] = "potions"
    for skill_id, field in structured.items():
        key = f"skill/{prefix}{skill_id}"
        if key not in rows or rows[key]["data"].get(field):
            continue
        logging.warning("%s skill %s requires review: no usable %s records", shard, skill_id, field)
        data = rows[key]["data"]
        old = previous.get(key, {}).get("data", {}).get(field)
        if old:
            data[field] = old
        data["structured_review_pending"] = True
