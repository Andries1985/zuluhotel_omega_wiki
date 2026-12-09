# Zuluhotel Omega POL catalog

The importer reads Git objects from the shard repository. It picks the remote branch tip with the newest committer timestamp and uses the selected commit as provenance. The source checkout is data. The importer never runs eScript or shard programs.

## MediaWiki

Load Cargo 3.9.6 and `ZhoPolSync` in the MediaWiki 1.47 container. Run the database updater, then `php maintenance/run.php /var/www/html/extensions/ZhoPolSync/maintenance/seedTemplates.php`. Use Cargo’s `cargoRecreateData.php --table NAME --create-missing-tables-only` for `ZhoNPCs`, `ZhoItems`, `ZhoSpawns`, `ZhoClasses`, `ZhoRecipes`, `ZhoSkills`, `ZhoSpawnMembers`, and `ZhoRecipeIngredients`. Protect the corresponding `Template:<NAME>Record` pages at sysop level.

The importer authenticates a dedicated user in `zho-pol-sync` with a BotPassword restricted to `basic,zhopolsync`. The public page body contains human notes. The importer only creates missing public pages, the protected `POLData:` namespace owns the data, and Cargo indexes that namespace. Changes to source data do not create new revisions on existing public pages. Removed records stay available at stable titles and are marked retired.

`Special:PolCatalog` lists active records and is added to the sidebar. Public namespaces are `NPC`, `Item`, `Spawn`, `Class`, `Recipe`, and `Skill`. Generated pages link to the source commit. Vector 2022 uses the extension’s ResourceLoader styles.

## Host operation

Use the systemd units under `systemd/` and the Python 3.12 venv. The dedicated service account has no shell or Docker group membership. Store the GitHub read-only deploy key and bot secret with root-owned permissions. systemd delivers them to the process via `LoadCredential`.

- Check the timer with `systemctl status zho-pol-sync.timer`.
- Check imports with `journalctl -u zho-pol-sync.service`.
- Run an immediate refresh with `sudo systemctl start zho-pol-sync.service`.
- Pause automation with `sudo systemctl disable --now zho-pol-sync.timer`.

The script verifies the indexed hash of each batch before updating its checkpoint. On retry it reuses atomically cached parsed files and reconciles the partially published batch. Source deletes are represented by inactive records. For a dry run, invoke `sync.py` with the checkout and state directory plus `--preview`. For a repair pass, use `--reconcile` with the normal service credentials.

Source placements that cannot be decoded retain the coordinates and original configuration in the record. Their spawn-member lists remain empty until the source encoding is corrected. The catalog documents tracked configuration. The live world’s runtime-only placements require a separate source export.

The canonical item ID is its hexadecimal entity key. Cargo’s signed `objtype` Integer is populated where representable. Values above its range remain available through the hexadecimal key and protected source record. A repeat import reindexes a protected record if its revision is current and its Cargo row is missing or stale, without creating another wiki revision.
