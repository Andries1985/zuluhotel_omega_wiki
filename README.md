# Zuluhotel Omega Wiki

This repository contains the [player wiki](https://wiki.zuluhotelomega.com/), the tools that generate and publish its catalog, and the configuration and runbooks used by its operators.

- [Production deployment and recovery](integration/wiki-ops/README.md) covers Docker, the MediaWiki upgrade, performance settings, Koofr backups, and verification.
- [POL catalog and hourly sync](integration/pol-sync/README.md) covers the source branch selection, Cargo, human moderation, and the scheduled importer.
- [NPC and category exports](scripts/output/) contains legacy wiki markup. Export filenames are safe to check out on Windows. The publisher translates category export filenames back into MediaWiki category titles.
