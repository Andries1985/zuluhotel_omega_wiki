"""Refresh both source snapshots and atomically publish the protected staff reference."""

import fcntl
import hashlib
import json
import os
import re
import shlex
import subprocess
import sys
import tarfile
from pathlib import Path
from tempfile import NamedTemporaryFile, TemporaryDirectory

from staff_commands import command_levels

SOURCES = {
    "omega25": ("https://github.com/Andries1985/zuluhotel_omega_2.5.git", "Live-Shard"),
    "omega3": ("git@github.com:Andries1985/zuluhotel_omega_3.git", "develop"),
}
SOURCE_PATH = re.compile(
    r"(?:^|/)(?:textcmd|commands)/(?:coun|seer|gm|admin|test)/[^/]+\.(?:src|ecl)$"
    r"|(?:^|/)(?:pkg\.cfg|cmds\.cfg|command_synopses\.cfg)$",
    re.I,
)


def git(repo, *args):
    return subprocess.check_output(["git", "-C", str(repo), *args])


def fetch(state, shard, url, branch):
    repo = state / shard
    if not repo.exists():
        git(state, "init", "--bare", "--quiet", shard)
    if not (repo / "config").exists():
        raise ValueError(f"{repo} is not a bare Git repository")
    remotes = git(repo, "remote").splitlines()
    if b"origin" not in remotes:
        git(repo, "remote", "add", "origin", url)
    if git(repo, "remote", "get-url", "origin").decode().strip() != url:
        raise ValueError(f"Unexpected origin for {shard}")
    git(repo, "config", "remote.origin.promisor", "true")
    git(repo, "config", "remote.origin.partialclonefilter", "blob:none")
    ref = f"refs/remotes/origin/{branch}"
    git(repo, "fetch", "--quiet", "--depth=1", "--no-tags", "--filter=blob:none",
        "origin", f"+refs/heads/{branch}:{ref}")
    return repo, git(repo, "rev-parse", ref).decode().strip()


def export(repo, commit, target):
    paths = git(repo, "ls-tree", "-r", "-z", "--name-only", commit).decode().split("\0")
    config = git(repo, "show", f"{commit}:config/cmds.cfg").decode("utf-8-sig", errors="replace")
    _, declared = command_levels(config)
    paths = [
        path for path in paths
        if SOURCE_PATH.search(path) or (
            Path(path).suffix.lower() in {".src", ".ecl"} and
            Path(path).parent.as_posix().lower() in declared
        )
    ]
    target.mkdir()
    with TemporaryDirectory() as work:
        archive = Path(work) / "commands.tar"
        subprocess.run(["git", "-C", str(repo), "archive", "-o", str(archive), commit, "--", *paths], check=True)
        with tarfile.open(archive) as source:
            source.extractall(target, filter="data")


def refresh(base, state, live):
    generator = Path(__file__).with_name("staff_commands.py")
    details = base / "staff-command-details.json"
    details_bytes = details.read_bytes() if details.exists() else None
    os.environ["GIT_TERMINAL_PROMPT"] = "0"
    os.environ["GIT_SSH_COMMAND"] = shlex.join([
        "ssh", "-i", str(base / "github_ed25519"), "-o", "IdentitiesOnly=yes", "-o", "BatchMode=yes",
        "-o", "ConnectTimeout=15", "-o", "StrictHostKeyChecking=yes",
        "-o", f"UserKnownHostsFile={base / 'github_known_hosts'}",
    ])
    sources = {shard: fetch(state, shard, *source) for shard, source in SOURCES.items()}
    fingerprint = json.dumps({
        "commits": {shard: commit for shard, (_, commit) in sources.items()},
        "generator": hashlib.sha256(generator.read_bytes()).hexdigest(),
        "exporter": hashlib.sha256(Path(__file__).read_bytes()).hexdigest(),
        "reviewed_details": hashlib.sha256(details_bytes).hexdigest() if details_bytes is not None else None,
    })
    stamp = state / "published.json"
    if live.is_file() and stamp.is_file() and stamp.read_text() == fingerprint:
        print("Staff command source and generator are current.")
        return

    with TemporaryDirectory(dir=state) as work:
        snapshot = Path(work)
        for shard, (repo, commit) in sources.items():
            export(repo, commit, snapshot / shard)
            (snapshot / f"{shard}.commit").write_text(commit)
        with NamedTemporaryFile(dir=state, prefix=".staff-commands-", delete=False) as temp:
            pending = Path(temp.name)
        try:
            command = [sys.executable, str(generator), str(snapshot), str(pending)]
            if details_bytes is not None:
                details_snapshot = snapshot / details.name
                details_snapshot.write_bytes(details_bytes)
                command.extend(["--reviewed-details", str(details_snapshot)])
            subprocess.run(command, check=True)
            pending.chmod(0o644)
            pending.replace(live)
            stamp.write_text(fingerprint)
        finally:
            pending.unlink(missing_ok=True)


if __name__ == "__main__":
    base = Path(sys.argv[1]).resolve(strict=True)
    state = base / "staff-command-sync"
    state.mkdir(mode=0o700, exist_ok=True)
    output = base / "production/extensions/ZhoPolSync/includes/staff-command-index.php"
    with (state / "refresh.lock").open("a") as lock:
        fcntl.flock(lock, fcntl.LOCK_EX)
        refresh(base, state, output)
