#!/usr/bin/env python3
"""Preview or publish the three reviewed Omega 2.5 pilot records."""

import argparse
import hashlib
import json
from pathlib import Path

from pol_catalog import details, digest, fields_of, number, parse_blocks


COMMIT = "ee51441a7d39a496ab7cd86e8f81420a1848bd48"
INPUTS = {
    "npcdesc.cfg": "8da546fea03f06d984ce973633f9560fb1b716a84dafa0c436979c5fe749f314",
    "itemdesc.cfg": "93ed19a69b1bc5610ce8d76696ebe333fb3064cd100ad476b008b6c9852ce10e",
}


def blocks(directory, filename):
    raw = (directory / filename).read_bytes()
    if hashlib.sha256(raw).hexdigest() != INPUTS[filename]:
        raise ValueError(f"{filename} does not match the reviewed {COMMIT} snapshot")
    try:
        text = raw.decode("utf-8-sig")
    except UnicodeDecodeError:
        text = raw.decode("cp1252")
    return parse_blocks(text, "config/" + filename)


def pilot_records(directory):
    records = []
    for kind, key, entries in blocks(directory, "npcdesc.cfg"):
        if kind.lower() != "npctemplate" or key.lower() not in {"dragon1", "dragon2"}:
            continue
        props = fields_of(entries)
        data = details(entries)
        cprops = dict(data["cprops"])
        records.append(dict(kind="npc", key="omega25/core/" + key.lower(), label=props["name"],
                            source="config/npcdesc.cfg", active=True, body_id=number(props.get("objtype")),
                            alignment=props.get("alignment"), slayer=cprops.get("Type", "").removeprefix("s") or None,
                            loot_group=number(props.get("lootgroup")), data=data))
    for kind, key, entries in blocks(directory, "itemdesc.cfg"):
        if kind.lower() != "item" or number(key) != 0x0F0E:
            continue
        props = fields_of(entries)
        if props.get("name", "").lower() != "emptybottle":
            raise ValueError("The reviewed Empty bottle identifier no longer matches")
        records.append(dict(kind="item", key="omega25/0x0f0e", label=props.get("desc") or "Empty bottle",
                            source="config/itemdesc.cfg", active=True, objtype=0x0F0E,
                            graphic=number(props.get("graphic")), item_class="item",
                            weight=props.get("weight"), armor=number(props.get("ar")), data=details(entries)))
    keys = [(row["kind"], row["key"]) for row in records]
    if sorted(keys) != [("item", "omega25/0x0f0e"), ("npc", "omega25/core/dragon1"),
                        ("npc", "omega25/core/dragon2")]:
        raise ValueError("The reviewed pilot records were not found exactly once")
    return [(row["kind"] + "/" + row["key"], {**row, "commit": COMMIT, "hash": digest(row)}) for row in records]


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("source_directory", type=Path)
    parser.add_argument("--publish", action="store_true")
    parser.add_argument("--password-file", type=Path)
    args = parser.parse_args()
    items = pilot_records(args.source_directory)
    if not args.publish:
        print(json.dumps({key: {
            "label": row["label"], "body_id": row.get("body_id"), "weight": row.get("weight"),
            "strength": dict(row["data"]["properties"]).get("STR")
        } for key, row in items}, indent=2))
        return
    if not args.password_file:
        parser.error("--publish requires --password-file")
    from sync import Wiki

    wiki = Wiki("https://wiki.zuluhotelomega.com/api.php", "ZhoPolSync@pol-sync",
                args.password_file.read_text().rstrip("\r\n"))
    wiki.login()
    records, stubs = wiki.import_batch(items)
    print(json.dumps({"records": records, "stubs": stubs, "keys": [key for key, _ in items]}))


if __name__ == "__main__":
    main()
