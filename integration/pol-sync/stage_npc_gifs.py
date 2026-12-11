#!/usr/bin/env python3
"""Stage original walking GIFs for body IDs in a live POL catalog export."""

import argparse
import csv
import json
import re
from io import BytesIO, StringIO
from pathlib import Path
from zipfile import ZipFile

from PIL import Image


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("archive", type=Path)
    parser.add_argument("catalog", type=Path, help="JSONL records with entity_key and body_id")
    parser.add_argument("output", type=Path, help="New directory for importImages")
    args = parser.parse_args()
    with args.catalog.open(encoding="utf-8-sig") as source:
        rows = [json.loads(line) for line in source if line.strip()]
    bodies = {int(row["body_id"]) for row in rows if row["body_id"] and int(row["body_id"]) > 0}
    args.output.mkdir()
    accepted = set()
    with ZipFile(args.archive) as source:
        index = csv.DictReader(StringIO(source.read("index.csv").decode("utf-8-sig")))
        for row in index:
            body = int(row["body"])
            filename = row["walk"]
            if body not in bodies or row["status"] != "In use" or not filename:
                continue
            if body in accepted or not re.fullmatch(rf"{body:04d}_[a-z0-9._-]+_walk\.gif", filename):
                raise ValueError(f"Unexpected walking GIF in CSV for body {body}: {filename}")
            data = source.read(filename)
            with Image.open(BytesIO(data), formats=["GIF"]) as sprite:
                if sprite.n_frames < 2:
                    raise ValueError(f"Walking sprite for body {body} has a single frame")
            (args.output / f"Npc-body-{body}.gif").write_bytes(data)
            accepted.add(body)
    covered = sum(bool(row["body_id"]) and int(row["body_id"]) in accepted for row in rows)
    print(f"Staged {len(accepted)} animated GIFs for {covered} NPC records. "
          f"{len(bodies - accepted)} active body IDs have no verified walking GIF.")


if __name__ == "__main__":
    main()
