#!/usr/bin/env python3
"""Refresh the wiki's protected POL records from each shard's Git source."""

import argparse
import fcntl
import http.cookiejar
import json
import logging
import os
import subprocess
import time
import urllib.error
import urllib.parse
import urllib.request
from collections import Counter
from pathlib import Path

from pol_catalog import digest, input_blocks, json_bytes, make_catalog
from skill_requirements import add_reviewed_requirements


LOG = logging.getLogger("zho-pol-sync")
MAX_BATCH = 50
BATCH_BYTES = 850_000
RETRY_CODES = {"maxlag", "ratelimited", "readonly", "internal_api_error_DBConnectionError"}


class APIError(RuntimeError):
    def __init__(self, code):
        super().__init__(f"MediaWiki API returned {code}")
        self.code = code


class NoRedirect(urllib.request.HTTPRedirectHandler):
    def redirect_request(self, req, fp, code, msg, headers, newurl):
        return None


class Wiki:
    def __init__(self, endpoint, username, password, allow_http=False):
        url = urllib.parse.urlsplit(endpoint)
        if url.scheme != "https" and not (allow_http and url.scheme == "http"):
            raise ValueError("The wiki API must use HTTPS")
        if url.username or url.password or url.query or url.fragment:
            raise ValueError("Use a plain API URL without credentials or query parameters")
        self.endpoint = endpoint
        self.username = username
        self.password = password
        self.client = urllib.request.build_opener(
            NoRedirect(),
            urllib.request.HTTPCookieProcessor(http.cookiejar.CookieJar()),
        )
        self.csrf = None

    def request(self, **params):
        params.update(format="json", formatversion="2", maxlag="5")
        data = urllib.parse.urlencode(params).encode("utf-8")
        request = urllib.request.Request(
            self.endpoint, data=data,
            headers={"User-Agent": "ZhoPolSync/0.1 (Zuluhotel Omega Wiki server)",
                     "Content-Type": "application/x-www-form-urlencoded"},
        )
        for attempt in range(6):
            try:
                with self.client.open(request, timeout=100) as response:
                    result = json.load(response)
                if "error" in result:
                    raise APIError(result["error"].get("code", "unknown"))
                return result
            except APIError as error:
                if error.code not in RETRY_CODES or attempt == 5:
                    raise
            except urllib.error.HTTPError as error:
                if error.code not in {429, 502, 503, 504} or attempt == 5:
                    raise RuntimeError(f"MediaWiki HTTP {error.code}") from None
            except (urllib.error.URLError, TimeoutError, json.JSONDecodeError):
                if attempt == 5:
                    raise RuntimeError("The MediaWiki response could not be verified") from None
            time.sleep(min(2 ** attempt, 30))
        raise AssertionError("unreachable")

    def login(self):
        token = self.request(action="query", meta="tokens", type="login")["query"]["tokens"]["logintoken"]
        login = self.request(action="login", lgname=self.username, lgpassword=self.password, lgtoken=token)
        if login.get("login", {}).get("result") != "Success":
            raise RuntimeError("MediaWiki bot authentication failed")
        info = self.request(action="query", meta="userinfo", uiprop="rights")["query"]["userinfo"]
        if "pol-sync" not in info.get("rights", []):
            raise RuntimeError("The bot account cannot import POL records")
        self.csrf = self.request(action="query", meta="tokens")["query"]["tokens"]["csrftoken"]

    def index_status(self, items):
        response = self.request(action="zhostatus", ids="|".join(key for key, _ in items))["zhostatus"]
        statuses = {row["id"]: row for row in response}
        if statuses.keys() != {key for key, _ in items}:
            raise RuntimeError("The wiki did not report every requested Cargo status")
        return statuses

    @staticmethod
    def indexed(row, status):
        return status["hash"] == row["hash"] and (not row["active"] or status["stub_exists"])

    def write(self, items):
        records = [row for _, row in items]
        encoded = json_bytes(records).decode("utf-8")
        for attempt in range(2):
            try:
                reply = self.request(action="zhoimport", records=encoded, token=self.csrf)["zhoimport"]
                break
            except APIError as error:
                if error.code not in {"badtoken", "assertuserfailed", "permissiondenied"} or attempt:
                    raise
                self.login()
        expected = {key: row["hash"] for key, row in items}
        if {entry["id"] for entry in reply} != expected.keys():
            raise RuntimeError("The wiki did not acknowledge the whole batch")
        if any("failed" in (entry["record"], entry["stub"]) for entry in reply):
            raise RuntimeError("A protected record or public stub failed to save")
        return Counter(entry["record"] for entry in reply), Counter(entry["stub"] for entry in reply)

    def import_batch(self, items):
        current = self.index_status(items)
        pending = [entry for entry in items if not self.indexed(entry[1], current[entry[0]])]
        records = Counter({"unchanged": len(items) - len(pending)})
        stubs = Counter()
        if not pending:
            return records, stubs

        # Cargo can recover a stale page reliably in its own request and transaction.
        new = [entry for entry in pending if not current[entry[0]]["protected_exists"]]
        repairs = [entry for entry in pending if current[entry[0]]["protected_exists"]]
        if new:
            try:
                written, stub_result = self.write(new)
                records.update(written)
                stubs.update(stub_result)
            except APIError as error:
                if "DBQueryError" not in error.code:
                    raise
            now = self.index_status(new)
            repairs.extend(entry for entry in new if not self.indexed(entry[1], now[entry[0]]))
        for entry in repairs:
            for attempt in range(3):
                try:
                    written, stub_result = self.write([entry])
                    records.update(written)
                    stubs.update(stub_result)
                except APIError as error:
                    if "DBQueryError" not in error.code or attempt == 2:
                        raise
                if self.indexed(entry[1], self.index_status([entry])[entry[0]]):
                    break
                time.sleep(2 ** attempt)
            else:
                raise RuntimeError(f"Cargo could not index {entry[0]}")

        verified = self.index_status(items)
        missing = [key for key, row in items if not self.indexed(row, verified[key])]
        if missing:
            raise RuntimeError("Cargo could not verify: " + ", ".join(missing))
        return records, stubs


def git(repo, *args):
    return subprocess.check_output(["git", "-C", str(repo), *args], text=True).strip()


def newest_tip(repo):
    git(repo, "fetch", "--prune", "--no-tags", "origin")
    refs = git(repo, "for-each-ref", "--sort=refname", "--sort=-committerdate",
               "--format=%(refname)|%(symref)", "refs/remotes/origin")
    ref = next((name for row in refs.splitlines() for name, symref in [row.split("|", 1)] if not symref), None)
    if not ref:
        raise RuntimeError("No remote branches found")
    branch = ref.removeprefix("refs/remotes/origin/")
    git(repo, "switch", "--quiet", "--detach", ref)
    git(repo, "pull", "--ff-only", "--no-tags", "origin", branch)
    return branch, git(repo, "rev-parse", "HEAD")


def live_shard_tip(repo):
    branch = "Live-Shard"
    git(repo, "fetch", "--no-tags", "origin", f"refs/heads/{branch}")
    return branch, git(repo, "rev-parse", "FETCH_HEAD^{commit}")


def plan_records(catalog, previous, commit, reconcile):
    planned, pending = dict(previous), {}
    for key, row in catalog.items():
        hash_value = digest(row)
        existing = previous.get(key)
        current = existing if existing and existing["hash"] == hash_value else {
            **row, "commit": commit, "hash": hash_value
        }
        planned[key] = current
        if current is not existing or reconcile:
            pending[key] = current
    for key in previous.keys() - catalog.keys():
        old = previous[key]
        if old["active"]:
            removed = {name: value for name, value in old.items() if name not in {"hash", "commit"}}
            removed["active"] = False
            planned[key] = pending[key] = {**removed, "commit": commit, "hash": digest(removed)}
    return planned, pending


def batches(records):
    group, size = [], 0
    for item in records.items():
        length = len(json_bytes(item[1]))
        if group and (len(group) >= MAX_BATCH or size + length > BATCH_BYTES):
            yield group
            group, size = [], 0
        group.append(item)
        size += length + 1
    if group:
        yield group


def atomic_json(path, data):
    temporary = path.with_suffix(".tmp")
    with temporary.open("wb") as stream:
        stream.write(json_bytes(data) + b"\n")
        stream.flush()
        os.fsync(stream.fileno())
    temporary.replace(path)


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("--repo", type=Path, required=True)
    parser.add_argument("--state-dir", type=Path, required=True)
    parser.add_argument("--shard", choices=("omega3", "omega25"), default="omega3")
    parser.add_argument("--api")
    parser.add_argument("--bot-user")
    parser.add_argument("--password-file", type=Path)
    parser.add_argument("--preview", action="store_true")
    parser.add_argument("--reconcile", action="store_true")
    parser.add_argument("--local-ref", help="Use an already fetched ref, for testing and preview")
    parser.add_argument("--allow-http", action="store_true", help="Allow HTTP in the isolated lab")
    args = parser.parse_args()
    if args.shard == "omega25" and args.local_ref and not args.preview:
        parser.error("Omega 2.5 publishing requires a fresh fetch of Live-Shard")
    if not args.preview and not all((args.api, args.bot_user, args.password_file)):
        parser.error("--api, --bot-user and --password-file are required when publishing")
    os.umask(0o077)
    args.state_dir.mkdir(parents=True, exist_ok=True)
    with (args.state_dir / "sync.lock").open("a") as lock:
        fcntl.flock(lock, fcntl.LOCK_EX | fcntl.LOCK_NB)
        checkpoint = args.state_dir / "published.json"
        state = json.loads(checkpoint.read_bytes()) if checkpoint.exists() else {}
        if state and state.get("shard", "omega3") != args.shard:
            raise RuntimeError("The checkpoint belongs to a different shard")
        previous = state.get("records", {})
        if args.local_ref:
            branch, commit = args.local_ref, git(args.repo, "rev-parse", args.local_ref)
        else:
            get_tip = live_shard_tip if args.shard == "omega25" else newest_tip
            branch, commit = get_tip(args.repo)
        rows = make_catalog(input_blocks(args.repo, commit, args.state_dir / "parsed", args.shard), args.shard)
        add_reviewed_requirements(rows, previous, args.repo, commit, args.shard)
        planned, pending = plan_records(rows, previous, commit, args.reconcile)
        LOG.info("Source %s %s: %s", branch, commit, dict(Counter(row["kind"] for row in rows.values())))
        LOG.info("%d pending records; %d explicitly retired", len(pending),
                 sum(not row["active"] for row in pending.values()))
        if args.preview:
            return
        if pending:
            password = args.password_file.read_text().rstrip("\r\n")
            wiki = Wiki(args.api, args.bot_user, password, args.allow_http)
            wiki.login()
            done = 0
            for group in batches(pending):
                records, stubs = wiki.import_batch(group)
                done += len(group)
                LOG.info("Indexed %d/%d: records=%s stubs=%s", done, len(pending), dict(records), dict(stubs))
        atomic_json(checkpoint, {"shard": args.shard, "branch": branch, "commit": commit, "records": planned})


if __name__ == "__main__":
    logging.basicConfig(level=logging.INFO, format="%(levelname)s %(message)s")
    main()
