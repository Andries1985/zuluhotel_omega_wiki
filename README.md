# Zuluhotel Omega Wiki

This repository contains the [player wiki](https://wiki.zuluhotelomega.com/) source and wikitext, the tools that generate and publish its shard catalogs, and operator documentation.

- [Production deployment and recovery](integration/wiki-ops/README.md) covers Docker, the MediaWiki upgrade, performance settings, Koofr backups, and verification.
- [POL catalog and hourly sync](integration/pol-sync/README.md) covers the source branch selection, Cargo, human moderation, and the scheduled importer.
- [Wiki appearance and page sources](integration/pol-sync/README.md#wiki-homepage) covers both Vector themes, the shared navigation, and the guide directory.
- [Staff command refresh](integration/pol-sync/README.md#staff-commands) covers installation, private changelog notes, and verification.
- [NPC and category exports](scripts/output/) contains legacy wiki markup. Export filenames are safe to check out on Windows. The publisher translates category export filenames back into MediaWiki category titles.
