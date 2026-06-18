# Artisan commands (this project)

Custom commands live in `app/Console/Commands/` and auto-register in Laravel 12 (no manual registration in a `Kernel`).

| Command | Purpose |
| --- | --- |
| `db:resync-sequences` | Resync auto-increment ID sequences after a DB restore or CSV import with preserved primary keys |
| `pokemon:ingest-showdown` | Ingest generated Pokémon Showdown CSVs into the slug-native version tables |
| `league:import-draft-csv` | Bulk import draft/match CSV exports with preserved IDs |
| `league:pokemon-template-import` | Create or update a league Pokémon pool template from CSV |
| `league:pokemon-template-from-league` | Snapshot a league’s pool into a reusable template |
| `usage-stats:rebuild` | Recompute global Pokémon usage aggregates |

For built-in Laravel commands, run `php artisan list`. A small demo command `inspire` is defined in `routes/console.php`.

---

## `pokemon:ingest-showdown`

**Description:** Ingest generated Pokémon Showdown CSVs (produced by `npm run showdown:generate`) into the slug-native tables: the global `moves`, `abilities`, and `items` metadata tables plus the per-version-group `pokemon_version_data`, `pokemon_version_abilities`, `pokemon_version_moves`, and `version_group_items` tables.

**Signature:**

```text
pokemon:ingest-showdown
    {slug? : Version group slug to ingest (e.g. scarlet-violet). Omit with --all to ingest every configured slug}
    {--all : Ingest every slug listed in config(pokemon.version_group_sources)}
    {--metadata-only : Only (re)load the global moves/abilities/items tables}
    {--skip-metadata : Skip the global metadata load (assume already ingested)}
```

**Behavior:**

- Unless `--skip-metadata` is passed, first loads the global `moves`, `abilities`, and `items` tables from the generated CSVs.
- With `--metadata-only`, stops after the metadata load.
- Otherwise ingests version-group data for each resolved slug (a single `slug`, or every slug in `config('pokemon.version_group_sources')` with `--all`).
- CSVs are read from `config('pokemon.showdown_data_path')`.

**Examples:**

```bash
npm run showdown:generate
php artisan pokemon:ingest-showdown --all
php artisan pokemon:ingest-showdown scarlet-violet --skip-metadata
php artisan pokemon:ingest-showdown --metadata-only
```

---

## `league:import-draft-csv`

**Description:** Import league draft and match CSV exports with preserved primary keys and resynced ID sequences for the active database driver.

**Signature:**

```text
league:import-draft-csv
    {path : Directory containing league_pokemon.csv, draft_config.csv, draft_order.csv, draft_picks.csv, drafts.csv, and sets.csv}
    {--replace : Delete existing draft-related rows for every league_id present in the CSVs before importing}
    {--dry-run : Parse CSVs and validate prerequisites without writing to the database}
    {--skip-db-check : Skip validating leagues, users, teams, pokedex, and pools (insert may still fail on foreign keys)}
```

**Behavior:**

- Resolves `path` as given, or under the application base path if the first attempt is not a directory.
- **`--dry-run`:** Validates and reports row counts per file and league IDs; no DB writes.
- Otherwise delegates to `LeagueDraftCsvImportService::import()` with `replace` and optional full DB prerequisite checks.

**Example:**

```bash
php artisan league:import-draft-csv ./storage/app/imports/my-export --dry-run
php artisan league:import-draft-csv ./storage/app/imports/my-export --replace
```

---

## `league:pokemon-template-import`

**Description:** Create or update a league Pokémon pool template from a CSV file (developer/CLI workflow). Each row is `nationaldex_id` and `cost` (optional header row supported).

**Signature:**

```text
league:pokemon-template-import
    {path : Absolute or relative path to CSV}
    {name : Display name for the template}
    {--slug= : URL-friendly unique key (defaults from display name)}
    {--replace : Replace rows on an existing template with the same slug}
    {--version-group= : Version group slug (e.g. scarlet-violet); defaults to highest sort_order}
    {--no-publish : Create or update template as unpublished (hidden from the public catalog)}
```

**Behavior:**

- Relative paths (non-absolute, non Windows drive paths) are resolved with `base_path()`.
- `--version-group` must match a `version_groups.slug` if provided; otherwise the service picks a default version group.
- Reports template id, name, slug, version group, rows imported, and a warning count for rows skipped due to unknown `nationaldex_id`.

**Example:**

```bash
php artisan league:pokemon-template-import storage/app/templates/pool.csv "VGC 2026 starter pool" --slug=vgc-2026 --version-group=scarlet-violet
```

---

## `league:pokemon-template-from-league`

**Description:** Create a template that copies an existing league’s Pokémon pool (`pokedex_id` + cost per `league_pokemon` row).

**Signature:**

```text
league:pokemon-template-from-league
    {league : League ID to copy the Pokémon pool from}
    {name : Display name for the new template}
    {--slug= : URL-friendly unique key (defaults from display name)}
    {--replace : Overwrite an existing template that uses the same slug}
    {--version-group= : Version group slug; overrides the league's default game version group}
    {--no-publish : Create or update template as unpublished (hidden from the public catalog)}
```

**Behavior:**

- Uses `CreateLeaguePokemonTemplateFromLeaguePoolService::createFromLeague()`.
- `--version-group` overrides the league’s default game version group when set and valid.
- Prints template metadata and `rows_written` on success.

**Example:**

```bash
php artisan league:pokemon-template-from-league 12 "Spring 2026 mirror" --slug=spring-2026-mirror --replace
```

---

## `usage-stats:rebuild`

**Description:** Rebuild global Pokémon usage aggregates: draft picks and bans, match “bring” counts, and game win/loss stats derived from regular sets and playoff matches.

**Signature:**

```text
usage-stats:rebuild
```

**Behavior:**

- Invokes `RebuildPokemonUsageStatsService` inside a database transaction.
- Clears existing `pokemon_usage_stats` rows and repopulates them from draft picks/bans, sets, and playoff match data (see `app/Modules/Stats/Services/RebuildPokemonUsageStatsService.php` for the full query logic).
- No arguments or options.

**Example:**

```bash
php artisan usage-stats:rebuild
```

**Production scheduling:** Laravel’s scheduler (e.g. Laravel Cloud with Scheduler enabled) dispatches `App\Jobs\RebuildPokemonUsageStatsJob` daily at **05:00** (app timezone). The job runs the same service as the command. Ensure **queue workers** are running so the job is executed after dispatch.

---

## `inspire` (demo closure)

Defined in `routes/console.php`. Displays an inspirational quote via Laravel’s `Inspiring` facade. Not used for application data.

```bash
php artisan inspire
```
