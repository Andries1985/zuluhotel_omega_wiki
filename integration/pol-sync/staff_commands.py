"""Build the staff reference from two unpacked, pinned POL source snapshots."""

import argparse
import json
import re
from pathlib import Path

ROLES = {
    "coun": "Counselor",
    "seer": "Seer",
    "gm": "Game Master",
    "admin": "Administrator",
    "test": "Developer",
}
COMMAND_FOLDER = re.compile(r"(?:textcmd|commands)/([^/]+)$", re.I)
COMMAND_NAME = re.compile(r"[a-z0-9_][a-z0-9_.-]*", re.I)
SYNOPSIS = re.compile(r"^\s*//\s*Synopsis:\s*(.+)", re.I | re.M)
USAGE = re.compile(r'\b(?:Usage|Syntax)\s*:\s*([^"\r\n]+)', re.I)
SHARDS = ("omega25", "omega3")


def read(path):
    return path.read_text(encoding="utf-8-sig", errors="replace")


def enabled(root, folder):
    package_root = root / "pkg"
    while package_root in folder.parents:
        config = folder / "pkg.cfg"
        if config.is_file():
            return not re.search(r"^\s*enabled\s+0\b", read(config), re.I | re.M)
        folder = folder.parent
    return True


def command_levels(config):
    levels = re.findall(r"^\s*CmdLevel\s+(\w+)\s*\{([^}]+)}", config, re.I | re.M)
    declared = {}
    sections = {}
    for level, body in levels:
        role = level.lower()
        if role in ROLES:
            sections[role] = {"role": ROLES[role], "commands": {}}
            for directory in re.findall(r"^\s*DIR\s+(\S+)", body, re.I | re.M):
                declared[directory.lower().rstrip("/")] = role
    if set(sections) != set(ROLES):
        raise ValueError("Unrecognized command levels in config/cmds.cfg")
    return sections, declared


def catalog(root, head, details):
    sections, declared = command_levels(read(root / "config/cmds.cfg"))

    synopses = {}
    synopsis_config = root / "config/command_synopses.cfg"
    if synopsis_config.is_file():
        for name, description, level in re.findall(
            r"^Command\s+(\S+)\s*\{\s*Synopsis[ \t]+([^\n]+)\s+Level[ \t]+([^\n]+)",
            read(synopsis_config), re.M,
        ):
            synopses[(name.lower(), level.strip())] = description.strip()

    for path in sorted(root.rglob("*")):
        if path.suffix.lower() not in {".src", ".ecl"} or not COMMAND_NAME.fullmatch(path.stem):
            continue
        location = path.relative_to(root)
        directory = location.parent.as_posix().lower()
        match = COMMAND_FOLDER.search(directory)
        role = declared.get(directory, match[1].lower() if match else "")
        if role not in sections or not enabled(root, path.parent):
            continue
        if path.suffix.lower() == ".ecl" and path.with_suffix(".src").exists():
            continue
        code = read(path) if path.suffix.lower() == ".src" else ""
        synopsis = SYNOPSIS.search(code)
        name = path.stem.lower()
        entry = sections[role]["commands"].setdefault(name, {"name": name, "definitions": []})
        usage = next(
            (line.strip() for line in USAGE.findall(code) if re.search(rf"\.{re.escape(name)}\b", line, re.I)),
            "",
        )
        entry["definitions"].append({
            "path": location.as_posix(),
            "description": synopsis[1].strip() if synopsis else synopses.get((name, ROLES[role]), ""),
            "usage": usage,
        })

    for section in sections.values():
        for name, entry in section["commands"].items():
            detail = details.get(name)
            if detail and not any(detail in definition["description"] for definition in entry["definitions"]):
                entry["details"] = [detail]
        section["commands"] = [section["commands"][name] for name in sorted(section["commands"])]
    return {"commit": head, "sections": list(sections.values())}


def load_details(path):
    details = json.loads(read(path)) if path is not None else {}
    if not isinstance(details, dict):
        raise ValueError("Reviewed staff details must be a JSON object keyed by shard")
    for shard, commands in details.items():
        if shard not in SHARDS or not isinstance(commands, dict) or any(
            not COMMAND_NAME.fullmatch(name) or name != name.lower() or not isinstance(detail, str)
            for name, detail in commands.items()
        ):
            raise ValueError(f"Invalid reviewed staff details for {shard}")
    return details


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("snapshot", type=Path)
    parser.add_argument("output", type=Path)
    parser.add_argument("--reviewed-details", type=Path)
    args = parser.parse_args()
    details = load_details(args.reviewed_details)
    data = {}
    for shard in SHARDS:
        head = read(args.snapshot / f"{shard}.commit").strip()
        if not re.fullmatch(r"[a-f0-9]{40}", head):
            raise ValueError(f"Invalid source commit for {shard}")
        data[shard] = catalog(args.snapshot / shard, head, details.get(shard, {}))
        commands = [entry for section in data[shard]["sections"] for entry in section["commands"]]
        if not commands:
            raise ValueError(f"No staff commands for {shard}")
        documented = sum(any(definition["description"] for definition in entry["definitions"]) for entry in commands)
        annotated = sum(bool(entry.get("details")) for entry in commands)
        print(f"{shard} {head[:12]}: {len(commands)} rank entries, {documented} with synopses, {annotated} with reviewed details")
    payload = json.dumps(data, ensure_ascii=False, separators=(",", ":"))
    payload = payload.replace("\\", "\\\\").replace("'", "\\'")
    args.output.write_text(f"<?php\n\nreturn json_decode( '{payload}', true, flags: JSON_THROW_ON_ERROR );\n", encoding="utf-8")


if __name__ == "__main__":
    main()
