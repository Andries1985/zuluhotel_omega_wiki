#!/usr/bin/env bash
set -euo pipefail
umask 077
: "${STATE_DIRECTORY:?missing systemd state directory}"
: "${CREDENTIALS_DIRECTORY:?missing systemd credentials}"
if [[ "${1:-}" == omega25 ]]; then
    readonly source_url=https://github.com/Andries1985/zuluhotel_omega_2.5.git
    readonly source_dir="$STATE_DIRECTORY/source"
    export GIT_TERMINAL_PROMPT=0
    if [[ ! -d "$source_dir/.git" ]]; then
        git -c credential.helper= clone --quiet --single-branch --branch Live-Shard \
            --filter=blob:none --no-checkout "$source_url" "$source_dir"
    fi
    test "$(git -C "$source_dir" remote get-url origin)" = "$source_url"
    exec /opt/zho-pol-sync/venv/bin/python /opt/zho-pol-sync/sync.py \
        --shard omega25 --repo "$source_dir" --state-dir "$STATE_DIRECTORY/catalog" \
        --api https://wiki.zuluhotelomega.com/api.php \
        --bot-user ZhoPolSync@pol-sync --password-file "$CREDENTIALS_DIRECTORY/wiki_bot"
fi
readonly source_url=git@github.com:Andries1985/zuluhotel_omega_3.git
readonly source_dir="$STATE_DIRECTORY/source"
export GIT_SSH_COMMAND="ssh -i $CREDENTIALS_DIRECTORY/github_key -o IdentitiesOnly=yes -o BatchMode=yes -o ConnectTimeout=15 -o StrictHostKeyChecking=yes -o UserKnownHostsFile=$CREDENTIALS_DIRECTORY/github_known_hosts"
if [[ ! -d "$source_dir/.git" ]]; then
    git clone --quiet --filter=blob:none --no-checkout "$source_url" "$source_dir"
    git -C "$source_dir" sparse-checkout set --no-cone --stdin < /opt/zho-pol-sync/source-paths
fi
test "$(git -C "$source_dir" remote get-url origin)" = "$source_url"
exec /opt/zho-pol-sync/venv/bin/python /opt/zho-pol-sync/sync.py \
    --repo "$source_dir" --state-dir "$STATE_DIRECTORY/catalog" \
    --api https://wiki.zuluhotelomega.com/api.php \
    --bot-user ZhoPolSync@pol-sync --password-file "$CREDENTIALS_DIRECTORY/wiki_bot"
