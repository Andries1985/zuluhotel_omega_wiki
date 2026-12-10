# Production deployment and recovery

The [Zuluhotel Omega Wiki](https://wiki.zuluhotelomega.com/) runs in Docker on Linux Mint 22. nginx terminates HTTPS and forwards requests to the wiki on port 8080. Docker Compose keeps MediaWiki and MariaDB in separate containers. The database has no published host port.

## Production inventory

| Component | Verified deployment |
|---|---|
| Application | MediaWiki 1.47.0, PHP 8.3.37 and Vector 2022 |
| Database | MariaDB 10.11.18, Compose service `database` |
| Extensions | Cargo 3.9.6, Moderation 1.9.7, CategoryTree, TabberNeue and ZhoPolSync |
| Compose project | `/var/www/zuluhotelomega-wiki` |
| Containers | `zuluhotelomega-wiki` and `zuluhotelomega-wiki-db` |
| Named volumes | `zuluhotelomega-wiki_mediawiki_images` and `zuluhotelomega-wiki_db_data` |
| Source refresh | Hourly `zho-pol-sync.timer`, with Python 3.12 and a dedicated system account |
| Off-host backup | Daily Koofr upload via `zhowiki-koofr-backup.timer` at 03:15 server time |

The production Compose override is a symlink to `$HOME/.local/share/zho-wiki-ops/upgrade-1470/active.override.yml` for the deployment account. The live `LocalSettings.php` and extensions are mounted from `$HOME/.local/share/zho-pol-sync/production/`. The override also mounts the skin bundle, branding and PHP logging overrides. Files inside the container cache are disposable and rebuilt on demand.

[compose.reference.yml](compose.reference.yml) records the verified image digests, service names, volume layout and configuration inputs. It is a standalone reference for recovery or rehearsal. Production uses its existing Compose files. The reference binds to loopback by default. Supply an operator-managed environment file for database credentials and the MediaWiki secret key. Keep the existing secret key when recovering an installation. In the reference, use `getenv( 'WIKI_SERVER' )`, `getenv( 'WIKI_DB_NAME' )`, `getenv( 'WIKI_DB_USER' )`, `getenv( 'WIKI_DB_PASSWORD' )` and `getenv( 'WIKI_SECRET_KEY' )` in the operator-managed `LocalSettings.php`, set the database hostname to `database`, and load the listed skin and extensions. Include the tracked settings after existing cache and skin assignments.

```php
require __DIR__ . '/ZhoSiteSettings.php';
```

In the existing production deployment, apply the equivalent assignments from [site-settings.php](site-settings.php) to the live mounted `LocalSettings.php`. On either deployment confirm that `www-data` can write to `/var/www/html/cache`. [The PHP settings](zz-zho-ops.ini) send errors to container stderr.

## Performance and verification

The production fix enables APCu for MediaWiki’s main object cache and MariaDB for the parser cache. MediaWiki serves localisation strings from CDB files under `/var/www/html/cache`. This replaces repeated database reads for interface strings. The separate cache for customised wiki messages stays disabled because it made no measurable improvement in the isolated comparison.

On 10 December 2026, the median public time to first byte for five warm requests after the change was 0.31 s on the home page, 0.36 s on Dragon, 0.32 s on Animal Taming and 0.30 s on a catalog search. The earlier baseline medians were 2.23 s, 1.56 s, 1.47 s and 1.43 s respectively. Reproduce the public measurements and check the background services with:

```bash
wiki=https://wiki.zuluhotelomega.com
for page in Main_Page Dragon Animal_Taming 'Special:PolCatalog?q=alligator'; do
  for attempt in 1 2 3 4 5; do
    curl --compressed -fsS --max-time 10 -o /dev/null \
      -w "$page status=%{http_code} ttfb=%{time_starttransfer} total=%{time_total}\n" \
      "$wiki/index.php/$page"
  done
done
docker exec -u www-data zuluhotelomega-wiki \
  test -s /var/www/html/cache/l10n_cache-en.cdb
systemctl is-active zho-pol-sync.timer zhowiki-koofr-backup.timer
journalctl -u zho-pol-sync.service -u zhowiki-koofr-backup.service --since today --no-pager
```

For browser verification, use **Next** and **Previous** on Dragon or Alligator and open the Animal Taming link. Then check ordinary wiki search and native category membership using the [NPC verification steps](../pol-sync/README.md#verify-npc-coverage-and-navigation). Keep human edits subject to Moderation. Validate automation with the [existing scoped publisher](../pol-sync/README.md).

## Backups and upgrades

The installed backup service calls `/usr/local/sbin/zhowiki-koofr-backup`. Use the host’s existing private Koofr configuration to retrieve a dated archive. Check the archive’s database, uploads and configuration components and restore them to an isolated Compose project. The job result confirms the service exited successfully. A restore confirms recoverability.

For a version change, take a fresh logical backup and preserve the current Compose files, override target, mounted settings, extension/skin bundles and nginx configuration in the protected recovery directory. The production filesystems are ext4. The completed 1.47.0 upgrade rehearsed the restore and schema update before switching the web image. Keep the database volume in place for an app-only update.

Pause the catalog timer and verify its current run has finished. Put the site into read-only mode using `$wgReadOnly` in the mounted configuration, then stop or quiesce other writers and take the recovery copy. Ensure the daily backup job is not actively copying during the cutover. Use the database container’s existing environment for the dump:

```bash
set -euo pipefail
umask 077
recovery_dir=$(mktemp -d "$HOME/zho-wiki-recovery.XXXXXXXX")
docker exec zuluhotelomega-wiki-db sh -ec '
  export MYSQL_PWD="${MARIADB_ROOT_PASSWORD:-${MYSQL_ROOT_PASSWORD:?}}"
  db="${MARIADB_DATABASE:-${MYSQL_DATABASE:?}}"
  exec mariadb-dump -uroot --single-transaction --quick --hex-blob \
    --routines --events --triggers "$db"
' | gzip > "$recovery_dir/wiki.sql.gz"
docker exec zuluhotelomega-wiki tar -C /var/www/html/images -czf - . \
  > "$recovery_dir/images.tar.gz"
gzip -t "$recovery_dir/wiki.sql.gz"
tar -tzf "$recovery_dir/images.tar.gz" >/dev/null
(cd "$recovery_dir" && sha256sum wiki.sql.gz images.tar.gz > SHA256SUMS)
```

Use a private environment file for the restore, with a different HTTP port and URL, the database name/files for the test deployment, the backed-up `LocalSettings.php` adapted for the reference, and the matching extensions. Explicitly select a new Compose project so it receives fresh volumes. Start the isolated database and wait until it accepts authenticated connections before importing. From the repository root, use:

```bash
restore_project="zho-wiki-restore-$(date +%Y%m%d%H%M%S)"
: "${RESTORE_ENV:?Set the path to the private restore environment file}"
restore=(docker compose --env-file "$RESTORE_ENV" -p "$restore_project" \
  -f integration/wiki-ops/compose.reference.yml)
(cd "$recovery_dir" && sha256sum -c SHA256SUMS)
"${restore[@]}" config --quiet
"${restore[@]}" up -d database
# Proceed after the isolated database accepts its root credentials.
gzip -dc "$recovery_dir/wiki.sql.gz" | "${restore[@]}" exec -T database sh -ec '
  export MYSQL_PWD="$MARIADB_ROOT_PASSWORD"
  exec mariadb -uroot "$MARIADB_DATABASE"
'
"${restore[@]}" run --rm -T --no-deps --entrypoint tar mediawiki \
  -C /var/www/html/images -xzf - < "$recovery_dir/images.tar.gz"
"${restore[@]}" up -d mediawiki
```

On the restored copy, verify a known page, its revision history, an uploaded image, and the catalog. For upgrades, run `php /var/www/html/maintenance/run.php update` as `www-data` in the target application image against this isolated restore before running it against production. When the candidate passes, run the updater and verify production before removing read-only mode and restarting the paused jobs.

If production verification fails before schema changes, restore the previous image and mounted configuration. Once the production updater changes the schema, use the matching pre-upgrade database, uploads and configuration with the previous image. Keep production read-only during recovery and preserve any writes made after the backup before restoring. After recovery, check nginx access and error logs under `/var/log/nginx/`, `docker logs zuluhotelomega-wiki`, catalog pages and the next Koofr job.
