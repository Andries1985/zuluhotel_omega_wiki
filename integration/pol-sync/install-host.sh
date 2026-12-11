#!/usr/bin/env bash
set -euo pipefail
umask 077
if [[ $(id -u) != 0 || $# != 1 ]]; then
    printf 'Run with sudo and pass the server staging directory.\n' >&2
    exit 2
fi
stage=$(realpath -- "$1")
test -f "$stage/production/WEB_DEPLOYED"
test -s "$stage/production/bot-password"
test -s "$stage/github_ed25519"
test -s "$stage/github_known_hosts"
if ! id zho-pol-sync >/dev/null 2>&1; then
    useradd --system --user-group --home-dir /var/lib/zho-pol-sync --shell /usr/sbin/nologin zho-pol-sync
fi
install -d -m 755 /opt/zho-pol-sync
install -d -m 700 /etc/zho-pol-sync
install -d -m 700 -o zho-pol-sync -g zho-pol-sync /var/lib/zho-pol-sync
for file in sync.py pol_catalog.py player_items.py skill_requirements.py skill-requirements.json source-paths; do
    install -m 644 "$stage/code/$file" "/opt/zho-pol-sync/$file"
done
install -m 755 "$stage/code/run-sync.sh" /opt/zho-pol-sync/run-sync.sh
install -m 600 "$stage/github_ed25519" /etc/zho-pol-sync/github_ed25519
install -m 600 "$stage/github_known_hosts" /etc/zho-pol-sync/github_known_hosts
install -m 600 "$stage/production/bot-password" /etc/zho-pol-sync/bot-password
(umask 022; python3.12 -m venv --without-pip /opt/zho-pol-sync/venv)
chmod 755 /opt/zho-pol-sync/venv /opt/zho-pol-sync/venv/bin
chmod 644 /opt/zho-pol-sync/venv/pyvenv.cfg
for unit in zho-pol-sync.service zho-pol-sync.timer zho-pol-sync-omega25.service zho-pol-sync-omega25.timer; do
    install -m 644 "$stage/code/systemd/$unit" "/etc/systemd/system/$unit"
done
systemd-analyze verify /etc/systemd/system/zho-pol-sync{,-omega25}.{service,timer}
systemctl daemon-reload
systemctl enable --now zho-pol-sync.timer zho-pol-sync-omega25.timer
systemctl start --no-block zho-pol-sync.service zho-pol-sync-omega25.service
printf 'Hourly timers enabled. Follow with journalctl -u zho-pol-sync.service -u zho-pol-sync-omega25.service.\n'
