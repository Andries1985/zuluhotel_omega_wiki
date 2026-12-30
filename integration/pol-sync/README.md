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

A standalone legacy NPC card opens the synced profile. If the file stem contains separators missing from the source template ID, the fallback requires the legacy page title to match the active NPC's display name.

NPC display names and sort keys omit generated name markers, leftover leading commas, and leading `a`, `an`, and `the`. For example, `<random>, an Undead Pirate` appears as **Undead Pirate**. Commas within a name are preserved. The catalog keeps the original labels for source records and variant matching.

On NPC article views, the page heading and browser title use the display name and shard, for example **Orc Warrior (Omega 2.5)**. The template ID remains part of the stable wiki URL and can still be used to find a specific variant.

## Wiki homepage

[Main Page wikitext](wiki/Main_Page.wiki) provides both shard cards, direct category tiles, and Start here links. [Browse Guides wikitext](wiki/Browse_Guides.wiki) defines the topic cards. [User:Nagash wikitext](wiki/User_Nagash.wiki) records the source for the public profile. The extension applies a device-width viewport and [homepage styling](ZhoPolSync/resources/home.css) to the current Main Page article view. The banner uses [an in-game island screenshot](ZhoPolSync/resources/home-island.webp) from the Zuluhotel Omega screenshot archive. The header uses the [supplied logo](ZhoPolSync/resources/logo.png), centers desktop search, and abbreviates the wordmark to **ZH Wiki** at narrow widths.

The [Vector navigation styles](ZhoPolSync/resources/sidebar.css) define the shared palette for Light and Dark. The extension defaults new visitors to Dark through Vector's `vector-theme` user option, and the native Appearance control retains the reader's selection. Shared palette values style the header and catalog search buttons, search results form, title and toolbar dividers, active tabs, Guides and Preferences. The wordmark bypasses Vector's logo filter because it already has a theme-specific color. New Browse, Guides and Staff links get a fallback icon from [home-icons.less](ZhoPolSync/resources/home-icons.less). Add an icon next to the relevant selector there when an entry needs its own visual cue.

The New Player Guide, Rules and Browse Guides share [guide styles](ZhoPolSync/resources/guides.css). Browse Guides also loads [directory styles](ZhoPolSync/resources/guide-directory.css) through its own ResourceLoader module. The directory uses the article's available width to size the topic cards, with a wider Character classes card and four Skills columns on wide layouts. The Skills grid lays out the entries inside the CategoryTree wrapper. The pinned Contents panel uses Vector's native active-section state. The class directories and Monster manual query live Cargo data using [GuideDirectory](ZhoPolSync/includes/GuideDirectory.php). Both shards have their own category expanders.

When changing wikitext, compare the live revision with the tracked copy and save the old revision before publishing. Deploy the extension before adding wikitext that depends on a new parser tag. Verify the following on the live wiki after a release.

- Open the homepage in a fresh browser session, switch to Light, then reload. Check the wordmark, search corners, and footer in both themes. Search for **Gelatinous Cube** to check the thumbnail background and animation.
- Open Browse Guides at desktop and mobile widths. Check that the top cards fill the article area and Skills uses four columns on a wide layout and stacks on a phone. Click **Skills** in Contents and verify it jumps to the section and highlights the link. Open **Slime Boss** under each shard and check its profile links.
- Sign in and check the header profile link, pinned sidebar, and Preferences tabs in both themes.

## Verify NPC coverage and navigation

- Compare the selected source's template IDs with the canonical `NPC:` pages and active Cargo records. The 10 December 2026 audit of `Patch-3.1.8` at `3dbc515b72ba` found 1,527 current templates, zero missing pages, and zero stale records.
- Search for **Dragon** from the homepage. The dropdown should show a Dragon result for each shard, with variants grouped within each shard. **Dragon3** should link straight to [Omega 3's third variant](https://wiki.zuluhotelomega.com/index.php/NPC:core/dragon3).
- Submit **dae** as a full search. The form should sit above the grouped catalog cards, the shard filters should retain the query, and **Wiki pages** should report general article results separately. Check the Search button, title divider, and active tabs in both themes on the results page, a shard catalog, and a class profile.
- Open the **Small Wood and Straw House** from the housing gallery. Check that the image and details sit side by side on desktop and stack on narrow screens. Lockdowns and Secure chests use the same compact stat block in the gallery and on the house profile.
- Open [Category:Ratmen](https://wiki.zuluhotelomega.com/index.php/Category:Ratmen) and check that Elder Ratman appears once. Its profile should show all three variants. In [Category:Elementals](https://wiki.zuluhotelomega.com/index.php/Category:Elementals), check that Energy Vortex opens the older profile with both variants, and Ember Phoenix opens one imported profile with both forms. The number of category entries can be lower than the number of NPC articles because profiles group variants.

## Portraits and dice ranges

Upload an exact portrait to MediaWiki with the NPC template ID as its filename, capitalizing the first letter. For example, use `Airelemental.gif` for `core/airelemental`. The catalog supports PNG, WebP, GIF, JPG and JPEG. An animated file takes priority over a still of the same kind of match. Animation uses the original file, and small sprites stay at their native size. When no exact portrait exists, the card can also use an uploaded body image such as `Npc-body-13.png` or an image that matches the creature name, with a representative-image label. Cards without a matching file show a placeholder.

Both shards can reuse `Npc-body-<decimal-id>.gif` for the same POL body. Body sprites represent the base appearance, since NPC hues and equipment vary. Omega 2.5 uses the body IDs for its portrait lookup. To stage the supplied asset bundle, export active Cargo NPC rows as JSONL with `entity_key` and `body_id`, then run `python stage_npc_gifs.py npc_body_gifs.zip active-npcs.jsonl staged-gifs` with Pillow installed. The script reads `index.csv` from the ZIP and validates one animated walking GIF per active body marked **In use**. Copy the staged folder into the wiki container and run `php /var/www/html/maintenance/run.php importImages --extensions gif /path/to/staged-gifs` as the web user. The default import preserves existing files. The GIFs are stored in the wiki's media repository.

Vector uses the extension's NPC autocomplete route to find grouped, active profiles. Shared pages search both shards, while a catalog or profile page uses its current shard. An exact variant key takes precedence. The standard wiki suggestions handle queries without an NPC match. NPC suggestions reuse the portrait lookup and serve a pre-generated still WebP up to 60 pixels across. An NPC without a preview uses the wiki crest until previews are generated. NPC articles keep their GIF animations.

After uploading or replacing NPC artwork, rebuild previews from the Linux wiki host. The command requires FFmpeg on the host. It reads uploaded portraits through the wiki container and writes small, content-addressed WebP files into the persistent uploads volume under `zho-npc-search-previews/`.

```bash
bash build-npc-search-previews.sh zuluhotelomega-wiki
```

The command skips previews already built for the same source file. Verify that typing **dra**, **orc**, or **air** in the search box returns suggestions promptly with still portraits. Open an NPC with an animated portrait to verify the animation there.

Dice-based values show the minimum and maximum decimal result. For Air Elemental, `1d7+26` displays as **27–33** Strength, `1d39+170` displays as **171–209** Hit points, and the typed resistance `s1d21+29` displays as **30–50** Air protection. The unprefixed formula is shown on hover. The original source value is retained in the record.

## Host operation

### Omega 2.5 source and schedule

The Shard Catalog accepts `shard=omega3` and `shard=omega25`. URLs with an omitted shard or the legacy `shard=all` open the Omega 3 view. Omega 2.5 stores records under an `omega25/` key prefix inside the same namespaces and tables. Categories, scoped catalog results, and variant lists stay within their shard. An NPC profile shows **View on Omega 3** or **View on Omega 2.5** when the selected variant has an active article with the same package, template ID, and normalized display name on the other shard. The switch is hidden for variants without an exact match. Empty Bottle retains its verified item counterpart link.

The [Omega 2.5 service](systemd/zho-pol-sync-omega25.service) fetches only `refs/heads/Live-Shard` from the public Omega 2.5 repository over HTTPS. Every publishing run reads the exact commit returned by that fetch. A missing branch or failed fetch stops the run. The separate checkout, lock and publish checkpoint live under `/var/lib/zho-pol-sync-omega25`.

The 2.5 parser reads core and package NPC and item definitions, numeric spawn definitions, spawn groups, champion spawns, classes, Shilhook skill definitions and supported crafting tables. The importer logs malformed hexadecimal item IDs and omits those entries. `pilot_omega25.py <source-directory>` remains a read-only check for the original three-record snapshot.

The [Omega 2.5 timer](systemd/zho-pol-sync-omega25.timer) runs hourly at 30 minutes past the hour. Check its state with `systemctl status zho-pol-sync-omega25.timer` and its source commit and import counts with `journalctl -u zho-pol-sync-omega25.service -n 40`. Run an immediate refresh with `sudo systemctl start zho-pol-sync-omega25.service`.

Omega 3 decoration placement keys include their source facet so repeated IDs in separate facet files can be indexed independently. The record validator permits up to 65,535 bytes of decoded detail and 100,000 bytes for the encoded record so large source records fit within Cargo's storage limits. Refresh the installed importer and extension together when these formats change.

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
## Crafting planner

Crafting links to the Blacksmithy, Tailoring, and Carpentry planners. Players switch professions inside the planner, and each profession reads only the selected shard's records.

Supported recipe pages and their output item pages open the matching planner with the recipe selected. Item links use the imported output object type, including furniture deeds, within the current shard. An item with several supported recipes shows the available plans. Tailoring selects cloth or plain leather to match the recipe when opening it directly.

The crafting catalog groups recipes by profession. The shopping list combines ingredients by material and grade, with a separate list for each shard in browser storage. It links to available gathering guides and calculates ore and bolt alternatives from the quantity still needed. Use **−1** to remove one craft, **Remove all** to remove a saved line, or **Clear shopping list** to remove all plans for the current shard while retaining on-hand counts.

Enter material already owned in **On hand**. Counts are saved separately by material and shard, even when removing the matching plan. **Still needed** shows the amount left to gather, and **Copy remaining** copies only materials with a positive balance.

Carpentry reads the selected shard's furniture and container recipes and the wood grades already imported into Lumberjacking. Its checklist includes the primary logs and configured secondary cloth, bones, or ingots. The selected ingot grade can require additional Carpentry on both shards. On Omega 2.5 it can also raise the secondary skill roll and menu threshold. On Omega 3 the secondary skill uses the configured value. The plans link to the log items and the Lumberjacking table, and explain how many 50-piece bolts to cut when a recipe uses cloth. Workshop recipes with special station or extra skill gates are outside this first catalog. Review the calculations when `pkg/std/carpentry/carpentry.src` or `pkg/systems/crafting/include/craftmenu.inc` changes.

Tailoring reads the active recipe and hide grade records already imported from `pkg/std/tailoring/tailoring.cfg`. It plans cloth and hide recipes, links active material item pages, and calculates how many 50-piece bolts to cut. Omega 2.5's cloth route leads through the bolt item page. Plain leather has the same requirements for both hide shapes. On Omega 3, the sewing menu checks the base recipe threshold and enforces the selected hide's skill gate before the craft roll. Omega 2.5 adjusts the menu threshold for the selected hide too. Its sewing menu consumes four cloth per bandage even though the recipe lists two. Review these rules when `tailoringfunctions.inc`, `make_cloth_items.src`, `craftmenu.inc`, or `scissors.src` change. The existing hourly import keeps recipe and grade data current.

The planner opens from Crafting and Blacksmithy. It uses the active Blacksmithy recipe records for the selected shard, checks ingot-grade and effective skill thresholds, and calculates materials for one to 1,000 successful crafts. It shows the default cost before Power Hour discounts or failed attempts. Bone armor uses the shard's actual ingredient counts and Tinkering eligibility rule. An ore alternative appears only when the shard's active Mining data provides a matching smelting recipe input. Smelting successfully converts ore to ingots one for one, so the ore amount replaces the ingot amount as a starting material.

`pol_catalog.py` imports the configured ingot grades into each shard's Blacksmithy skill record along with the recipe material updates. Until the updated importer runs, `ZhoPolSync/smithing-metals.json` supplies grades read from Omega 3 `develop` at `427abb0b9fcd` and Omega 2.5 `Live-Shard` at `ee51441a7d39`. The two menu thresholds and material consumption logic were reviewed in `pkg/std/blacksmithy/blacksmithgump.inc`, `pkg/systems/crafting/include/craftmenu.inc`, and the Omega 2.5 `pkg/std/blacksmithy/make_blacksmith_items.src`. Review the planner when those scripts change.

## Class guides

The ten class guides per shard use the imported class skill lists and shard-local skill pages. The reviewed progression and perk formulas are rendered in `ClassSkillProfiles.php`. They were checked on Omega 3 `develop` at `427abb0b9fcd` and Omega 2.5 `Live-Shard` at `ee51441a7d39`. Review the formulas when these scripts change. The hourly import continues to refresh the class skill lists independently.

- `scripts/include/classes.inc` and `scripts/include/skillpoints.inc` define the skill totals, specialization share, and gain multipliers. Powerplayer uses a combined total for 50 skills on Omega 3 and 49 on Omega 2.5. Its all-skill multiplier begins at level 2.
- `pkg/std/taming/taming.src` and `pkg/std/veterinary/vet.src` lower roll difficulty and define the full pet heal chance. The skill needed to attempt these actions is unchanged.
- `pkg/systems/combat/include/hitscriptinc.inc` defines the shard-specific Archery falloff for Ranger and Mystic Archer, Mage astral damage, and creature melee mitigation for Paladin, Warrior and Bladesinger.
- `scripts/include/spelldata.inc` applies magical efficiency for Mage and Mystic Archer. Individual spell scripts determine which effects use it.
- `pkg/std/peacemaking/peacemaking.src`, `pkg/std/musicianship/musicianship.src`, and `pkg/opt/versebook/include/versefunctions.inc` define the Bard area and verse eligibility and the Bard and Bladesinger stamina scaling.
- `pkg/std/healing/healing.src` defines the Warrior bandage bonus. `pkg/std/blacksmithy/meltdown.src` defines the Crafter smelting bonus. `pkg/std/stealth/stealth.src` grants Thief a flat multiplier to stealth steps.

## NPC display and staff access

NPC cards show shard-specific skill links and render Additional stats inline. The Animal Taming skill table and NPC cards publish taming requirements. Spawn locations are omitted.

Attributes lists base hit point, mana and stamina regeneration in points per minute. It uses each shard’s 12-point default where applicable, keeps explicit zero rates on Omega 3, and shows the engine’s 300-point cap. Individual NPC instances can have runtime modifiers.

The NPC spell label map is in `ZhoPolSync/npc-spell-names.json`. Use the names in the shards' `spells.cfg` files and descriptive labels for NPC-only effects mapped in `npccast.inc`. The staff drop list groups items by their displayed name, with each matching item record available inside the group.

The renderer includes resistances, possible drops, magic item chance, Graphic ID and reverse creature loot links only for accounts with moderation or protection rights. Staff see a **Staff only** badge on these fields. Magic item level remains public. Raw POLData reads are available to staff and the sync bot. Cargo raw views and queries are reserved for staff, and wikitext Cargo queries cannot use the private catalog tables.

## Player item catalog

The Items entry resolves separately for each shard. It uses the Omega Cache category file as the baseline for supplies. Equipable gear uses its combat definition, and storage eligibility does not control wiki visibility. The updater joins certified player acquisition evidence from active recipe records, configured merchant stock, creature loot groups, and the Mining and Lumberjacking definitions. It skips unnamed records and player-blocked equipment. Loot links show configured examples without translating selection weights into drop probabilities.

Item profiles show player details and acquisition methods above the variant links. Staff can open the creature and champion reward sources at the bottom of the profile.
The item summary highlights damage or armor, the weapon skill, the strength requirement and the primary acquisition action where applicable. Variant comparisons use each version’s own stats. The summary looks for a verified native item sprite uploaded as `Item-graphic-<four-digit lowercase hex>.png`, keyed by the configured graphic. A missing sprite leaves the summary usable without artwork.
The Weapons catalog groups records with the same displayed name before paging and prefers the craftable record. Alternate weapon stats remain accessible through Variants. Public item cards omit staff-only acquisition sources.

Omega 3 fixed Pentagram equipment rewards and their pieces come from `pkg/opt/shrinelords/include/shrinepieces.inc`. The importer accepts both the older weapon and armor lists and the current nested shrine prize records. The catalog links each reward to its nine configured pieces. Omega 2.5 retains its reviewed Live-Shard reward mapping.

NPC profiles show possible drops for the selected variant in a scrollable list. Item pages show the complete list of creatures with that drop, grouping variant families and opening the matching version. The importer reads the champion bag eligibility threshold and named bag rewards separately from corpse loot. Omega 2.5 equipment documented in the Info Vault Pentagram Items guide is matched by object ID and element to the Live-Shard item definitions, with links to the nine tracked pieces and the existing wiki guide. Other scripted award systems require their own source mappings.

Recipe profiles link to their products and ingredients when the source provides a unique player-item reference. Generic inputs such as ingots link to the matching shard's materials catalog. A missing or ambiguous ingredient reference remains readable on the recipe.

The shard catalog uses numbered links with 100 results per category page and 50 results per search or other catalog page. The links preserve the shard, search, category, and acquisition filter. Spawn profiles also paginate member lists at 100 entries. Existing offset links open the page containing that offset.

### Equipment Finder

Open **Equipment Finder** from either shard overview, a Weapons, Armor, or Shields catalog, or a supported item or class page. The class page sets the primary class. An equipment page opens its own shard and category, and an armor page also selects its slot and type when known. Weapon skill pages link to the matching combat skill in the Finder. Their base weapon lists use the same name groups as the Weapons catalog.

| Tab | Filters and results |
| --- | --- |
| Weapons | Combat skill, range, minimum base damage at the low end of the range, minimum speed, and minimum estimated DPS. Enter Dexterity and choose **Highest estimated DPS first** to sort by the unrounded estimate. The minimum uses the displayed one-decimal DPS, so an item at exactly the cutoff is included. |
| Armor | Equip slot, armor type, and minimum base armor rating. Slot comes from the item's equip layer. Type uses the shard's armor families and tailoring definitions. Items outside those families appear as **Other**. |
| Shields | Minimum base armor rating. This includes the Buckler, which older source imports categorized as Armor. |

All three tabs accept a primary class and base Strength. **Only show gear I can equip** requires both and removes entries that fail either check. Equip checks use the highest-level class, the shard's item and graphic restrictions, and fixed enchantments in the item definition. Requirements and enchantments on individual in-game items can affect eligibility. Browse results in pages of 30 with the active filters retained.

Class eligibility on item pages links to the matching class profiles. Armor summaries show slot and type. Weapon summaries show estimated DPS at the browser's saved Dexterity for that shard. The Finder and Craft of Omega use the same swing formula and display rounding. Dexterity defaults to **100**, and the DPS estimate assumes every swing hits. Character damage bonuses, defenses, and on-hit effects are excluded.

Applying the Finder filters saves primary class, base Strength, the equip-only checkbox, Dexterity, and minimum DPS separately per shard in browser storage. Armor and Shields submissions preserve the saved weapon preferences. URL presets take precedence for the fields supplied in the link. **Reset saved settings** clears the selected shard's saved values and keeps the current category and sort.

#### Refresh equipment rules

The hourly import supplies item stats and acquisition sources. Equipment rule snapshots travel with the extension. Regenerate them when a shard changes its equip rules, armor families, or tiledata. Run these commands from this directory using the source revisions and tiledata files that match each shard's active data. Use a pinned revision in place of a branch name when the deployment is pinned.

```bash
python export_equipment_classes.py \
  --omega25 /path/to/omega25 origin/Live-Shard \
  --omega3 /path/to/omega3 origin/develop \
  --output ZhoPolSync/includes/equipment-class-rules.json
python export_armor_types.py \
  --omega25 /path/to/omega25 origin/Live-Shard \
  --omega3 /path/to/omega3 origin/develop \
  --output ZhoPolSync/includes/armor-types.json
python export_armor_slots.py \
  --omega25 /path/to/omega25/tiledata.mul \
  --omega3 /path/to/omega3/tiledata.mul \
  --output ZhoPolSync/includes/armor-layers.json
```

The first two exports record the exact Git revisions used. Keep the original tiledata files with the client assets and deploy the three exported JSON files with the extension. Slot and type are resolved using the configured item graphic when present.

For a release check on each shard, open a chainmail coif and follow its Finder link to **Head** and **Chainmail**. Check **Thief** on Shields and confirm the Buckler appears. Enter 150 Dexterity on Weapons and compare the base Axe's **8.8 DPS** in the Finder, item page, and Craft of Omega. With enough Strength for the Axe, check that a minimum of 8.8 includes it and 8.9 excludes it. Save different filters on the two shards and reset one to verify each profile stays independent.

### Craft of Omega

Open **Craft of Omega** from Crafting, Weapons, or a supported weapon profile. The simulator compares a base weapon with its assembled preview. It reads active weapon records and linked variants from the selected shard, so newly indexed variants appear after the regular import. The simulator covers enchantable weapons, indexed variants, and weapons with Blacksmithy recipes. Ingot previews show standard material quality, elemental damage distribution, and built-in slayers.

**Crafted** and **Non-crafted** have independent builds. The URL carries the active build so it can be refreshed or shared. Switching modes retains both builds in the current history entry. **Reset build** keeps the selected base weapon, clears the active build's modifiers and rituals, and returns a crafted weapon to Iron. The info icons beside Ingot grade and Blood Seeking applications open their help. Press Escape or click outside to dismiss it.

**Save for comparison** pins one preview per shard in the current browser. The comparison labels both builds above their stats and shows changes from the saved build. The effects panels sit side by side where space allows and stack on narrow screens. **Copy build link** shares the active build URL. When a comparison is open, **Copy comparison link** includes the saved build’s name, stats and effects along with the active build settings. Opening the link leaves the recipient’s browser-saved build intact. On a crafted weapon with one supported Blacksmithy recipe, **Open in Blacksmithy planner** passes the recipe and selected ingot grade to the planner. The planner's **Preview in Craft of Omega** link carries that weapon and ingot grade back to the simulator.

Choose **Exceptional** under Crafting quality to enter effective Arms Lore and Crafter level. On both shards, the preview adds `5 + trunc(Arms Lore / 10)` percent to ingot quality, scaled by the Crafter multiplier `1 + 0.25 × level`. It truncates the scaled percentage to a whole number and the resulting quality to two decimal places. Weapon damage gains `15 × (quality − 1)`. Weapons with a configured hit script also gain `8 × (1 + 0.25 × level)` speed. The preview uses the ingot grade’s configured starting quality and assumes the craft rolls exceptional.

The shared **Dexterity** input starts at 100 and applies to the base or saved build and the active preview. **Estimated DPS** divides average weapon damage by POL's speed-based swing interval, `15000 / ((Dexterity + 100) × weapon speed)` seconds. It assumes every swing hits and excludes character damage bonuses, target defenses, and procs. Saved builds keep their original weapon stats and recalculate at the current Dexterity. The build URL retains the Dexterity setting.

The [source exporter](export_craft_of_omega.py) reads each shard’s slayers, ingot grades, and enchantable weapon names. It writes the two source commit hashes to `ZhoPolSync/craft-of-omega-rules.json`. Refresh both source checkouts and regenerate the file after the relevant shard configuration changes. The wiki deployment needs the new JSON with the extension files.

```bash
python export_craft_of_omega.py /path/to/zuluhotel_omega_2.5 /path/to/zuluhotel_omega_3
```

Omega 3 also previews Blood Seeking, Perilous Theurgy, and Racial Theurgy. Blood Seeking advances damage in +5 steps up to a total bonus of +30. Use **Weapon variant** to preview the Mystical, Swift, or Stygian forms produced by Advanced Theurgy. Perilous and Racial Theurgy require a weapon without another special hit effect. Racial Theurgy binds a randomly selected slayer family, while Executor ingots choose a family per hit. Omega 2.5 `Live-Shard` has no active equivalent ritual package. The old Ritual of Enhancement entry also remains disabled on Omega 3.

To verify a release, compare the Stygian Axe of Power on both shards. Check 24–48 damage and 50 speed. On Omega 3, apply Blood Seeking twice to reach 34–58 damage. Select Pyrite for a smithable weapon and verify the +4.5 quality bonus, 20% fire damage, and the Ophidian and Terathan slayer. Check that selecting Assassin’s prevents a simultaneous Theurgy hit effect.

On each shard, preview an exceptional New Zulu War Hammer at effective Arms Lore 100 and Crafter level 4. Check quality 3.12, +31.8 damage and +16 speed. Save the build, switch modes and copy the comparison link. Open it in a fresh browser session and verify both builds, the Dexterity setting and the DPS recalculation.

The Vector sidebar uses the current catalog, search or profile to select a shard. Shared pages default to Omega 3. The two shard links open their own overviews, with the same NPCs, Items, Classes, Skills, Crafting, and Housing sections as the homepage. Section-level shard switches keep the current category, search, and acquisition filter and restart on page one. Search switches retain the search term. Moderation links require the `moderation` right. Tools & Logs requires a block, delete, or protect right.

Browse Guides reads both shards’ active classes and NPCs from Cargo. Its Character classes links open the canonical class profiles. Its Monster manual uses the same category and variant grouping as the NPC catalog, with one expander per category and a link to the full catalog section.

## Staff Commands

`Special:PolStaffCommands` requires the wiki’s `moderation` or `protect` right. The sidebar applies the same check. MediaWiki serves the reference with caching disabled. The Copy button uses the browser clipboard on HTTPS and copies only the dot command.

The separate hourly timer follows Omega 2.5 `Live-Shard` and Omega 3 `develop`. It reads `config/cmds.cfg`, conventional staff command directories, package enablement, source synopses, and configured synopses. Command counts are per configured rank and exclude player scripts and explicitly disabled packages. The refresh skips an unchanged pair of revisions and inputs. It replaces the index atomically after both shards build successfully, leaving the previous index available on failure.

For a new host, stage this directory under `$HOME/.local/share/zho-pol-sync/code` with the deploy key and pinned GitHub host keys from [Host operation](#host-operation). The installed extension must be writable by the deployment user at `production/extensions/ZhoPolSync`. Run the following as that user. The first command requires administrator access and lets the user timer run when the user is logged out.

```bash
sudo loginctl enable-linger "$(id -un)"
base="$HOME/.local/share/zho-pol-sync"
install -d "$HOME/.config/systemd/user"
install -m 0644 "$base/code/systemd/"zho-staff-commands.{service,timer} "$HOME/.config/systemd/user/"
systemctl --user daemon-reload
systemctl --user start zho-staff-commands.service
systemctl --user enable --now zho-staff-commands.timer
systemctl --user list-timers zho-staff-commands.timer
```

Keep any reviewed changelog details in `$base/staff-command-details.json` with mode `0600`. Use a JSON object keyed by `omega25` and `omega3`, with lowercase command names without the period as keys and plain-text descriptions as values. The entire file is optional. Write the command's current behavior and usage. Release headings and version numbers are not shown. Keep this file, the generated index, Git snapshots, keys and credentials outside the public GitHub repository. Include reviewed details in the private operations backup. The Git snapshots and generated PHP can be rebuilt.

## Shard Sync Status

`Special:PolSyncStatus` and its Staff sidebar link require `moderation` or `protect`. The dashboard displays each importer’s latest successful systemd completion in Amsterdam time. **Run catalog checks** compares active Cargo records with their generated wiki pages and flags redirects into generated namespaces when the target page is missing or its record is inactive or unindexed. Read the results before making any repairs.

The five-minute user timer reads systemd’s successful start-job completion events and atomically publishes a PHP data file with timestamps only. Use the deployment account with access to the system journal and an active user systemd instance. Enable lingering as described under Staff Commands to run while logged out.

```bash
base="$HOME/.local/share/zho-pol-sync"
install -d "$HOME/.config/systemd/user"
install -m 0644 "$base/code/systemd/"zho-sync-status.{service,timer} "$HOME/.config/systemd/user/"
systemctl --user daemon-reload
systemctl --user start zho-sync-status.service
systemctl --user enable --now zho-sync-status.timer
systemctl --user list-timers zho-sync-status.timer
```

The generated `ZhoPolSync/includes/sync-status-data.php` stays on the host. A stale refresh timestamp calls for checking `journalctl --user -u zho-sync-status.service`. An unavailable success time means the publisher found no successful completion in the journal it could read.

For an offline rebuild, export the two shard trees into separate `omega25/` and `omega3/` directories under one snapshot directory. Put their full commit hashes in `omega25.commit` and `omega3.commit` beside the directories. Generate the PHP into a private work directory and lint it before installing it.

```bash
python3 "$base/code/staff_commands.py" /path/to/snapshot /path/to/private/staff-command-index.php \
  --reviewed-details "$base/staff-command-details.json"
docker exec -i zuluhotelomega-wiki php -l < /path/to/private/staff-command-index.php
journalctl --user -u zho-staff-commands.service -n 25
```

Omit `--reviewed-details` when you have no notes file. Verify that staff can switch shards and copy a command, and that an anonymous request to the special page returns HTTP 403. The generated index lives at `production/extensions/ZhoPolSync/includes/staff-command-index.php` on the host. A clean deployment shows a waiting-for-sync message to staff until the first index is installed.
## Housing

The Housing cards on the homepage and shard overviews show deeds offered by the shard's configured vendors. The importer joins house deeds in `itemdesc.cfg` with active `Sells` groups in `config/mrcspawn.cfg`. Gold prices come from `VendorSellsFor` and Omega Token prices come from `VanityCost`. Storage limits come from the deed properties. Omega 3's house teleporter setting supplies the fallback for standard deeds.

Housing uses the existing item keys and Cargo rows. The hourly import updates the gallery and deed profiles along with the other item data. Upload a screenshot to MediaWiki as `<house name>.png`, for example `Small Stone House.png`. The catalog reuses existing files with matching names and shows an image placeholder otherwise. The [Omega 2.5 houses reference](https://zuluhotelomega.com/infovault/misc/houses/) documents the original gallery layout. Purchase availability and figures come from each shard's source.

The [house image manifest](wiki/house-image-matches.tsv) records the verified UOFiddler archive member, deed key, model ID and published filename for 56 Omega 3 houses. The Omega 2.5 Large Patio house uses the shared `Large Patio House.png` image for model `0x008C`.

## Vanity Shop

The [Vanity Shop guide](wiki/Vanity_Shop.wiki) selects a shard. The catalog uses `VanityCost` from item definitions and follows the shard's `GetConfigItems` rules for exclusions and bundle sizes. Bundle prices multiply the configured unit price by the item count. Omega 3 supplies shop categories in `pkg/opt/vanityshop/categories.cfg`. House listings open the same deed pages used by the Housing catalog.

Player item pages use the item name for the heading and show usage, acquisition and gameplay stats where available. Object IDs and raw properties remain in the protected record and Cargo. The [reviewed descriptions](ZhoPolSync/item-descriptions.json) match item definition path, use script and shard. They were reviewed against Omega 3 at `427abb0b9fcd` and Omega 2.5 at `ee51441a7d39`. Review the matching gameplay scripts when they change. Ordinary records awaiting a usage description still keep their notes and known acquisition information.
