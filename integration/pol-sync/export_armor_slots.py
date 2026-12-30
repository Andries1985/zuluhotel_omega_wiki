"""Export POL equip layers from the local tiledata.mul for each shard."""
import argparse
import json
from pathlib import Path


# POL stores land and item tiles in groups of 32 records with a four-byte header.
# The HSA format widens flags by four bytes in both record types.
FORMATS = {
    1036288: (26, 37, 5),
    1644544: (26, 37, 5),
    3188736: (30, 41, 9),
}
BLOCK_HEADER = 4
BLOCK_SIZE = 32
LAND_TILES = 0x4000
EQUIPPABLE = 0x00400000


def equipment_layers(path):
    data = path.read_bytes()
    try:
        land_size, item_size, layer_offset = FORMATS[len(data)]
    except KeyError:
        raise ValueError(f"{path}: unsupported tiledata size {len(data)}") from None
    item_offset = LAND_TILES * land_size + LAND_TILES // BLOCK_SIZE * BLOCK_HEADER
    block_bytes = BLOCK_HEADER + BLOCK_SIZE * item_size
    layers = {}
    for block, offset in enumerate(range(item_offset, len(data), block_bytes)):
        for index in range(BLOCK_SIZE):
            record = offset + BLOCK_HEADER + index * item_size
            flags = int.from_bytes(data[record:record + 4], "little")
            layer = data[record + layer_offset]
            if flags & EQUIPPABLE and layer:
                layers[block * BLOCK_SIZE + index] = layer
    return layers


if __name__ == "__main__":
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("--omega25", type=Path, required=True, help="Omega 2.5 tiledata.mul")
    parser.add_argument("--omega3", type=Path, required=True, help="Omega 3 tiledata.mul")
    parser.add_argument("--output", type=Path, required=True)
    args = parser.parse_args()
    slots = {name: equipment_layers(getattr(args, name)) for name in ("omega25", "omega3")}
    args.output.write_text(json.dumps(slots, separators=(",", ":")) + "\n", encoding="utf-8")
