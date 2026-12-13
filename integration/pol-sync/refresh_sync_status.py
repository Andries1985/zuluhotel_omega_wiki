"""Publish the last successful systemd import for each shard."""

import json
import subprocess
import sys
import time
from pathlib import Path
from tempfile import NamedTemporaryFile


SERVICES = {"omega25": "zho-pol-sync-omega25.service", "omega3": "zho-pol-sync.service"}
UNIT_STARTED = "39f53479d3a045ac8e11786248231fbf"


def last_success(unit):
    entry = subprocess.check_output([
        "journalctl", "--quiet", "--no-pager", "-n", "1", "-o", "json",
        "--output-fields=__REALTIME_TIMESTAMP", "_PID=1", f"UNIT={unit}",
        f"MESSAGE_ID={UNIT_STARTED}", "JOB_TYPE=start", "JOB_RESULT=done",
    ], text=True, timeout=30)
    if not entry.strip():
        return "null"
    return str(int(json.loads(entry)["__REALTIME_TIMESTAMP"]) // 1_000_000)


def publish(base):
    destination = base / "production/extensions/ZhoPolSync/includes/sync-status-data.php"
    shards = ", ".join(f"'{shard}' => {last_success(unit)}" for shard, unit in SERVICES.items())
    snapshot = f"<?php\nreturn ['checked' => {int(time.time())}, 'success' => [{shards}]];\n"
    with NamedTemporaryFile(mode="w", dir=base, prefix=".sync-status-", delete=False) as pending:
        temporary = Path(pending.name)
        try:
            pending.write(snapshot)
            pending.close()
            temporary.chmod(0o644)
            temporary.replace(destination)
        finally:
            temporary.unlink(missing_ok=True)


if __name__ == "__main__":
    publish(Path(sys.argv[1]).resolve(strict=True))
