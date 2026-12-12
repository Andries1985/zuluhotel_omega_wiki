# Zuluhotel Omega POL catalog

The hourly Omega 3 importer fetches `Andries1985/zuluhotel_omega_3` over SSH and selects the remote branch tip with the newest committer timestamp. The separate Omega 2.5 importer uses `Andries1985/zuluhotel_omega_2.5` and always fetches `Live-Shard`. Each importer records its commit as provenance and parses the source as data.

## MediaWiki

On a new deployment, install Cargo 3.9.6 and copy [ZhoPolSync](ZhoPolSync/) into the mounted extensions directory. Load Cargo, Moderation and ZhoPolSync in `LocalSettings.php`. Use the following after configuring the [wiki deployment](../wiki-ops/README.md). The Docker container name is the production name. Target the relevant app container when rehearsing.

```bash
run_wiki() {
  docker exec -u www-data zuluhotelomega-wiki php /var/www/html/maintenance/run.php "$@"
}
run_wiki update
run_wiki /var/www/html/extensions/ZhoPolSync/maintenance/seedTemplates.php
for table in ZhoNPCs ZhoItems ZhoSpawns ZhoClasses ZhoRecipes ZhoSkills ZhoSpawnMembers ZhoRecipeIngredients; do
  run_wiki /var/www/html/extensions/Cargo/maintenance/cargoRecreateData.php \
    --table "$table" --create-missing-tables-only
  run_wiki protect --user 'Zho catalog installer' --reason 'Protect machine-owned Cargo schema' \
    "Template:${table}Record"
done
```

Create the dedicated account `ZhoPolSync`, assign it to the `zho-pol-sync` group, and issue its BotPassword with app ID `pol-sync` and grants `basic,zhopolsync`. Human edits go to Moderation. The named sync bot can publish directly. The named catalog installer and MediaWiki’s maintenance actor run from CLI.

The protected `POLData:` namespace owns the machine records, Cargo indexes them, and the extension renders a card above the public page body. The body contains human notes. The importer creates public pages only when they are missing and marks removed records retired. `Special:PolCatalog` lists active records and searches by name or entity key from the sidebar. Full-text search adds shard filters and grouped catalog matches for active NPCs, player items, playable skills, classes and recipes. Search for `elderratman1`, `Animal Taming`, or `Longsword` to check template IDs, a skill alias, and combined item and recipe results. NPC cards show applicable gameplay fields, link to local skill articles, and slide between variants without reloading. Each variant keeps its own notes link. Source commits are retained for audit in the catalog records.

| Source | Output |
|---|---|
| `config/npcdesc.cfg` and package NPC definitions | `NPC:`, `ZhoNPCs` |
| `config/itemdesc.cfg` and package item definitions | `Item:`, `ZhoItems` |
| Spawnpoint, area spawner, champion and decoration definitions | `Spawn:`, `ZhoSpawns`, `ZhoSpawnMembers` |
| `scripts/include/classes.inc` | `Class:`, `ZhoClasses` |
| Crafting configs | `Recipe:`, `ZhoRecipes`, `ZhoRecipeIngredients` |
| `pkg/systems/attributes/config/skillsdef.cfg` | `Skill:`, `ZhoSkills` |

[source-paths](source-paths) lists the exact tracked inputs. [Catalog.php](ZhoPolSync/includes/Catalog.php) defines the table schemas.

NPC family categories come from the source `Type`, for example `Ratkin` maps to Ratmen and `Elemental` maps to Elementals. Boss flags add the corresponding boss category. The extension reads the protected record and registers it as a dependency so later imports refresh category links. The [subgroup index](ZhoPolSync/npc-subcategories.json), generated from `develop` at `4fa48c5e6d24`, also records reviewed source sections such as Drakes, Golems and Shrine Lords. Refresh it from the selected source ref when those section headings or assignments change:

```bash
set -euo pipefail
git -C "$POL_CHECKOUT" show "$POL_REF:config/npcdesc.cfg" | python3 npc_categories.py > npc-subcategories.next.json
python3 -m json.tool npc-subcategories.next.json >/dev/null
mv npc-subcategories.next.json ZhoPolSync/npc-subcategories.json
```

Run this from `integration/pol-sync/` using the shard checkout and selected source ref. After deploying category rule or subgroup changes, run `run_wiki refreshLinks --namespace 3200` using the function above to backfill memberships without creating article revisions. Then run `run_wiki recountCategories --mode all --skip-cleanup` to update the stored totals shown by the category directory and API.

The shard catalog and categories list one entry per NPC variant group. Grouping uses the normalized name, shard, source file, package and source family. A number at the end of a display name is removed when its stem matches the numbered template ID. For example, `arcanedaemon2` and `arcanedaemon` appear together as **Arcane Daemon**, while **Orc** and **Orc Warrior** remain separate. The catalog capitalizes NPC labels and shows the shard beside them. An exact template search such as `orc2` opens that variant.

The NPC catalog opens with category tiles for the selected shard. The tiles use the existing family, subgroup, and boss assignments, and count grouped NPCs rather than individual templates. Active records without a public category appear under **Other NPCs**. Open a tile for a grid of up to 100 NPC profiles per page with numbered navigation. Search within the category or use the tile overview to search across the selected shard.

The breadcrumb links back to the selected shard's NPC overview and, when browsing within one, the originating category. Profile links opened from a category carry that browsing context through the NPC variant links. A shard switch keeps the category when it also contains the destination NPC group. Otherwise the destination breadcrumb links to that shard's NPC overview. Opening a profile directly shows its shard's overview as the parent.

Class profiles and the existing Class guides link to the skills listed in each shard's class definition. Skill profiles show their configured stat advancement and the classes that list them. Crafting skill profiles include the indexed recipes and their configured requirements. **Animal Taming** lists the shard's active tameable templates with food and the minimum effective skill to attempt the tame, sorted lowest first. Identical NPC variants share a row when their requirements and food match. Template-level taming blocks are respected. Changes at runtime, such as a creature becoming diseased, can affect individual encounters.

A category reuses an existing legacy profile when it links to the group and is already listed there. Otherwise it uses the oldest eligible catalog record. A variant with a category of its own remains discoverable there. Both profile types use the same variant grouping, and each variant retains its stable article URL and notes.

NPC display names and sort keys omit generated name markers, leftover leading commas, and leading `a`, `an`, and `the`. For example, `<random>, an Undead Pirate` appears as **Undead Pirate**. Commas within a name are preserved. The catalog keeps the original labels for source records and variant matching.

On NPC article views, the page heading and browser title use the display name and shard, for example **Orc Warrior (Omega 2.5)**. The template ID remains part of the stable wiki URL and can still be used to find a specific variant.

## Wiki homepage

[Main Page wikitext](wiki/Main_Page.wiki) provides the shard cards and Start Here links. [Browse Guides wikitext](wiki/Browse_Guides.wiki) contains the category trees from the previous homepage. The extension applies a device-width viewport and [homepage styling](ZhoPolSync/resources/home.css) to the current Main Page article view. The card buttons use [MediaWiki’s built-in icon library](ZhoPolSync/resources/home-icons.less). The hero uses the existing `File:Npc-body-12.gif` walking animation, hidden for readers who prefer reduced motion. The header uses the [supplied logo](ZhoPolSync/resources/logo.png), centers desktop search, and abbreviates the wordmark to **ZH Wiki** at narrow widths. Update the versioned wikitext when changing either wiki page.

## Verify NPC coverage and navigation

- Compare the selected source's template IDs with the canonical `NPC:` pages and active Cargo records. The 10 December 2026 audit of `Patch-3.1.8` at `3dbc515b72ba` found 1,527 current templates, zero missing pages, and zero stale records.
- Search the normal wiki search form for **Elder Ratman**. The first three NPC catalog matches should be `elderratman1`, `elderratman2`, and `elderratman3`. Searching for **elderratman1** should return the [exact article](https://wiki.zuluhotelomega.com/index.php/NPC:core/elderratman1).
- Open [Category:Ratmen](https://wiki.zuluhotelomega.com/index.php/Category:Ratmen) and check that Elder Ratman appears once. Its profile should show all three variants. In [Category:Elementals](https://wiki.zuluhotelomega.com/index.php/Category:Elementals), check that Energy Vortex opens the older profile with both variants, and Ember Phoenix opens one imported profile with both forms. The number of category entries can be lower than the number of NPC articles because profiles group variants.

## Portraits and dice ranges

Upload an exact portrait to MediaWiki with the NPC template ID as its filename, capitalizing the first letter. For example, use `Airelemental.gif` for `core/airelemental`. The catalog supports PNG, WebP, GIF, JPG and JPEG. An animated file takes priority over a still of the same kind of match. Animation uses the original file, and small sprites stay at their native size. When no exact portrait exists, the card can also use an uploaded body image such as `Npc-body-13.png` or an image that matches the creature name, with a representative-image label. Cards without a matching file show a placeholder.

Both shards can reuse `Npc-body-<decimal-id>.gif` for the same POL body. Body sprites represent the base appearance, since NPC hues and equipment vary. Omega 2.5 uses the body IDs for its portrait lookup. To stage the supplied asset bundle, export active Cargo NPC rows as JSONL with `entity_key` and `body_id`, then run `python stage_npc_gifs.py npc_body_gifs.zip active-npcs.jsonl staged-gifs` with Pillow installed. The script reads `index.csv` from the ZIP and validates one animated walking GIF per active body marked **In use**. Copy the staged folder into the wiki container and run `php /var/www/html/maintenance/run.php importImages --extensions gif /path/to/staged-gifs` as the web user. The default import preserves existing files. The GIFs are stored in the wiki's media repository.

Dice-based values show the minimum and maximum decimal result. For Air Elemental, `1d7+26` displays as **27–33** Strength, `1d39+170` displays as **171–209** Hit points, and the typed resistance `s1d21+29` displays as **30–50** Air protection. The unprefixed formula is shown on hover. The original source value is retained in the record.

## Host operation

### Omega 2.5 source and schedule

The Shard Catalog accepts `shard=omega3` and `shard=omega25`. URLs with an omitted shard or the legacy `shard=all` open the Omega 3 view. Omega 2.5 stores records under an `omega25/` key prefix inside the same namespaces and tables. Categories, scoped catalog results, and variant lists stay within their shard. An NPC profile shows **View on Omega 3** or **View on Omega 2.5** when the selected variant has an active article with the same package, template ID, and normalized display name on the other shard. The switch is hidden for variants without an exact match. Empty Bottle retains its verified item counterpart link.

The [Omega 2.5 service](systemd/zho-pol-sync-omega25.service) fetches only `refs/heads/Live-Shard` from the public Omega 2.5 repository over HTTPS. Every publishing run reads the exact commit returned by that fetch. A missing branch or failed fetch stops the run. The separate checkout, lock and publish checkpoint live under `/var/lib/zho-pol-sync-omega25`.

The 2.5 parser reads core and package NPC and item definitions, numeric spawn definitions, spawn groups, champion spawns, classes, Shilhook skill definitions and supported crafting tables. The importer logs malformed hexadecimal item IDs and omits those entries. `pilot_omega25.py <source-directory>` remains a read-only check for the original three-record snapshot.

The [Omega 2.5 timer](systemd/zho-pol-sync-omega25.timer) runs hourly at 30 minutes past the hour. Check its state with `systemctl status zho-pol-sync-omega25.timer` and its source commit and import counts with `journalctl -u zho-pol-sync-omega25.service -n 40`. Run an immediate refresh with `sudo systemctl start zho-pol-sync-omega25.service`.

Use the systemd units under [systemd/](systemd/) and the Python 3.12 venv. The dedicated service account has no shell or Docker group membership. Put the GitHub read-only deploy key, verified GitHub host keys and bot secret outside the repository. systemd delivers them to the process via `LoadCredential` from root-owned files in `/etc/zho-pol-sync/`.

The [host installer](install-host.sh) expects the contents of this directory under `$stage/code/`, the source repo deploy key at `$stage/github_ed25519`, verified host keys at `$stage/github_known_hosts`, and the bot password at `$stage/production/bot-password`. After the wiki and tables have passed verification and the bot is provisioned, the operator records readiness with `$stage/production/WEB_DEPLOYED`. Then run:

```bash
sudo bash "$stage/code/install-host.sh" "$stage"
```

- Check the timer with `systemctl status zho-pol-sync.timer`.
- Check imports with `journalctl -u zho-pol-sync.service`.
- Run an immediate refresh with `sudo systemctl start zho-pol-sync.service`.
- Pause automation with `sudo systemctl disable --now zho-pol-sync.timer`.

The script verifies indexed hashes before updating its checkpoint. On retry it reuses atomically cached parsed files and reconciles partially published batches. For a dry run, pass a previously fetched checkout and a private state directory to `sync.py --preview --local-ref <ref>`. For a repair pass, use `--reconcile` with the normal service credentials.

Source placements that cannot be decoded retain the coordinates and original configuration in the record. Their spawn-member lists remain empty until the source encoding is corrected. The catalog documents tracked configuration. The live world’s runtime-only placements require a separate source export.

The canonical item ID is its hexadecimal entity key. Cargo’s signed `objtype` Integer is populated where representable. Values above its range remain available through the hexadecimal key and protected source record. A repeat import reindexes a protected record if its revision is current and its Cargo row is missing or stale, without creating another wiki revision.
## Classes and skill requirements

The homepage links directly to the classes for each shard. `Category:Classes` keeps the leveling guide and renders class cards from the active records for each shard. The catalog keeps shard switching, section-specific search, and NPC drill-down navigation.

| Skill pages | Data and interpretation |
| --- | --- |
| Animal Taming | Active NPC templates. Show the effective minimum skill and food. |
| Provocation, Peacemaking, Enticement | Active NPC templates and the matching POL scripts. Omega 3 reads `provoke`, `peacemake`, and `entice`. Omega 2.5 reads `provoke` for all three. Show base roll difficulty. Missing or zero values use 100 and values above 150 use 150. Instance overrides and targeting rules still apply. |
| Herding | The template taming value or its `tamableAt` property sets the base roll difficulty. The herding scripts also check the target in game. |
| Snooping, Stealing | Omega 3 reads NPC template fields, and Omega 2.5 reads the NPC object properties. The tables expose configured NPC baselines. The generated item can carry its own Stealing difficulty. |
| Archery, Fencing, Mace Fighting, Swordsmanship, Parrying | Show configured weapon damage and speed or shield armor from the active item catalog. |
| Mining, Lumberjacking | Show harvesting difficulty from each package's `itemdesc.cfg`. Mining also shows smelting difficulty. Lumberjacking joins the log item IDs to Carpentry material difficulty and quality in `pkg/std/carpentry/carpentry.cfg`. |
| Alchemy, Blacksmithy, Bowcraft and Fletching, Carpentry, Cooking, Inscription, Tailoring, Tinkering | Show synced recipes, minimum skill and any materials indexed by the recipe parser. Tailoring also shows hide material difficulty, crafting quality and the configured properties applied to crafted gear. |
| Magery | The updater adds the 64 standard spells from `pkg/std/spells/spells.cfg` and joins each to `config/circles.cfg` for casting difficulty and base mana. |
| Fishing | The Omega 3 updater adds locations, realms, and minimum effective skill from `pkg/std/fishing/catchtable.cfg`. For Omega 2.5 it reads the catch roll bands from `RandomFish` in `pkg/std/fishing/fishing.inc`. |

The guide pages under `wiki/skill-guides/` preserve the legacy prose while pointing readers to the shard-specific Animal Taming, Provocation, Peacemaking, Enticement and Herding profiles. Their original revisions retain the old tables. Keep other legacy tables pending rule-by-rule verification, especially for target-dependent Lockpicking, healing and poison mechanics, appraisal, and cartography. Omega 3's checked-in `lockpicking.cfg` is marked unused, and the live lockpicking script reads difficulty from the specific chest.

The public Info Vault documents Omega 2.5. Both hourly jobs build independent profiles from the matching GitHub source. Skill ID links and player notes remain on their respective shard pages.

The [legacy catalog redirects](wiki/legacy-catalog-redirects.tsv) send old class article URLs and the Animal Taming, Blacksmithy, Logs and Hides pages to the corresponding Omega 3 profiles. The profile's shard switch opens the Omega 2.5 counterpart. The legacy articles' revision histories retain the previous text. Independent guides with additional instructions or mechanics still link to the current shard-specific data.

The [legacy guide redirects](wiki/legacy-guide-redirects.tsv) consolidate duplicate guide titles and send the old housing pages to the shard selector at `Category:Houses`. Each redirect retains the previous article revision in page history.

Old main-namespace creature cards route to the Omega 3 NPC profile when the old article contains only a generated card and its category links, and all referenced variants belong to one active catalog group. An explicit variant selection carries through to the matching NPC URL. Use page history or `?redirect=no` to see the legacy card. Articles containing additional notes or unmatched variants keep their existing view.

The Weapons tables filter the intrinsic Wrestling attack and weapons whose configured equip script rejects players because of a `noloot` property. Ordinary weapons can appear in both NPC outfits and player skill tables. Item pages and the Parrying shield table remain available independently of this filter.

Structured data such as spells, potion recipes, cooking, and fishing is rebuilt from the tracked config or recognized script pattern. Omega 2.5 alchemy comes from `pkg/std/alchemy/alchemy.cfg`, which maps reagents to potions and provides each potion's roll difficulty. Cooking recipes show the configured preparation method and food value. Omega 3 Throwing uses the weapon catalog; reserved client skills without advancement are hidden from the player catalog.

For rules that are implemented directly in gameplay scripts, `skill-requirements.json` records separately reviewed tables and the Git blob IDs of their source files. A source change for one skill logs a review warning for that shard and retains its previous verified table. Other skills continue importing. Before accepting a source change, review the new behavior, update the affected table and blob IDs for that shard, then preview and install the new manifest. To look up the blob ID, run `git rev-parse <commit>:<path>` in the relevant POL checkout. Malformed or unrecognized structured inputs also retain the previous usable table where one exists.
## Player item catalog

The Items entry resolves separately for each shard. It uses the Omega Cache category file as the baseline for supplies. Equipable gear uses its combat definition, and storage eligibility does not control wiki visibility. The updater joins certified player acquisition evidence from active recipe records, configured merchant stock, creature loot groups, and the Mining and Lumberjacking definitions. It skips unnamed records and player-blocked equipment. Loot links show configured examples without translating selection weights into drop probabilities.

NPC profiles show possible drops for the selected variant in a scrollable list. Item pages show the complete list of creatures with that drop, grouping variant families and opening the matching version. The importer reads the champion bag eligibility threshold and named bag rewards separately from corpse loot. Omega 2.5 equipment documented in the Info Vault Pentagram Items guide is matched by object ID and element to the Live-Shard item definitions, with links to the nine tracked pieces and the existing wiki guide. Other scripted award systems require their own source mappings.

Recipe profiles link to their products and ingredients when the source provides a unique player-item reference. Generic inputs such as ingots link to the matching shard's materials catalog. A missing or ambiguous ingredient reference remains readable on the recipe.

The shard catalog uses numbered links with 100 results per category page and 50 results per search or other catalog page. The links preserve the shard, search, category, and acquisition filter. Spawn profiles also paginate member lists at 100 entries. Existing offset links open the page containing that offset.

The Vector sidebar uses the current catalog, search or profile to select a shard. Shared pages default to Omega 3. The two shard links open their own overviews, with the same NPCs, Items, Classes, Skills, Crafting, and Housing sections as the homepage. Section-level shard switches keep the current category, search, and acquisition filter and restart on page one. Search switches retain the search term. Moderation links require the `moderation` right. Tools & Logs requires a block, delete, or protect right.

## Housing

The Housing cards on the homepage and shard overviews show deeds offered by the shard's configured vendors. The importer joins house deeds in `itemdesc.cfg` with active `Sells` groups in `config/mrcspawn.cfg`. Gold prices come from `VendorSellsFor` and Omega Token prices come from `VanityCost`. Storage limits come from the deed properties. Omega 3's house teleporter setting supplies the fallback for standard deeds.

Housing uses the existing item keys and Cargo rows. The hourly import updates the gallery and deed profiles along with the other item data. Upload a screenshot to MediaWiki as `<house name>.png`, for example `Small Stone House.png`. The catalog reuses existing files with matching names and shows an image placeholder otherwise. The [Omega 2.5 houses reference](https://zuluhotelomega.com/infovault/misc/houses/) documents the original gallery layout. Purchase availability and figures come from each shard's source.

The [house image manifest](wiki/house-image-matches.tsv) records the verified UOFiddler archive member, deed key, model ID and published filename for 56 Omega 3 houses. The Omega 2.5 Large Patio house uses the shared `Large Patio House.png` image for model `0x008C`.

## Vanity Shop

The [Vanity Shop guide](wiki/Vanity_Shop.wiki) selects a shard. The catalog uses `VanityCost` from item definitions and follows the shard's `GetConfigItems` rules for exclusions and bundle sizes. Bundle prices multiply the configured unit price by the item count. Omega 3 supplies shop categories in `pkg/opt/vanityshop/categories.cfg`. House listings open the same deed pages used by the Housing catalog.

Player item pages use the item name for the heading and show usage, acquisition and gameplay stats where available. Object IDs and raw properties remain in the protected record and Cargo. The [reviewed descriptions](ZhoPolSync/item-descriptions.json) match item definition path, use script and shard. They were reviewed against Omega 3 at `427abb0b9fcd` and Omega 2.5 at `ee51441a7d39`. Review the matching gameplay scripts when they change. Ordinary records awaiting a usage description still keep their notes and known acquisition information.
