# Artisan commands (this project)

Custom commands live in `app/Console/Commands/` and auto-register in Laravel 12 (no manual registration in a `Kernel`).

| Command | Purpose |
| --- | --- |
| `db:resync-sequences` | Resync auto-increment ID sequences after a DB restore or CSV import with preserved primary keys |
| `pokemon:ingest-showdown` | Ingest generated Pokémon Showdown CSVs into the slug-native version tables |
| `league:import-draft-csv` | Bulk import draft/match CSV exports with preserved IDs |
| `league:import-legacy` | Import the prototype app's completed leagues (teams, pools, rosters, sets, playoffs) as historical leagues, dry run by default |
| `user:merge-legacy` | Move a legacy-import placeholder coach's teams and titles onto their real account |
| `league:pokemon-template-import` | Create or update a league Pokémon pool template from CSV |
| `league:pokemon-template-from-league` | Snapshot a league’s pool into a reusable template |
| `league:pokemon-template-from-regulation` | Build a regulation’s pool template from its Drafteon board, or from every legal Pokémon with usage/stat-based starting costs |
| `usage-stats:rebuild` | Recompute global Pokémon usage aggregates |
| `matches:flag-overdue` | Flag regular-season matches past deadline + grace period and send admins a Discord digest (scheduled nightly) |
| `pokemon:setup-regulation` | One-step setup for a new regulation/game version: upsert its `version_groups` row and ingest its Showdown data |
| `league:health` | List what active leagues need from their admins (same checks as the Commissioner overview panel) |
| `leagues:wrap-up-seasons` | Finalize or start playoffs for leagues whose regular-season matches are all reported (scheduled every 15 minutes) |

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

## `pokemon:setup-regulation`

**Description:** Replaces the hand-written version-group migration + ingest steps when a new regulation or game version comes out.

**Signature:**

```text
pokemon:setup-regulation
    {slug : Version group slug, as listed in config(pokemon.version_group_sources)}
    {--name= : Display name (defaults to the matching PokemonGame label)}
    {--sort-order= : New rows default to 100 above the current highest}
    {--mechanic=* : none, tera, mega, dynamax}
    {--format-key= : Showdown/Smogon format key for the usage-stats sync}
    {--ladder-rating= : Smogon ladder rating cutoff}
    {--generate : Run `npm run showdown:generate <slug>` first}
    {--skip-metadata : Skip reloading global moves/abilities/items}
    {--skip-template : Do not build the regulation's full legal pool template}
    {--dry-run : Show the planned version group changes only}
```

**New regulation checklist:**

1. In `config/regulations.json`, mark the outgoing regulation `"frozen": true` with its last `modVersion`, then add one entry for the new one (slug, name, game, generation, mod, mechanics, sortOrder, `"selectable": true`). The Laravel app and `scripts/showdown/generate.mjs` both read this file; leagues pick from the selectable entries. No enum case or migration is needed.
2. Bump `@pkmn/mods` if Showdown shipped the regulation in a new release.
3. Run `php artisan pokemon:setup-regulation <slug> --generate`. Name, mechanics, sort order and format key come from the JSON entry unless you pass options. New Megas or other new battle formes found in the Showdown data are added to the pokedex automatically during ingest.
4. Optionally drop a Drafteon board at `database/data/pool-templates/drafteon/<slug>.csv` and run `league:pokemon-template-from-regulation <slug> --refresh`.

Re-running is safe: options you pass overwrite, everything else keeps its current value. After ingesting, it runs `league:pokemon-template-from-regulation` for the slug, which leaves an existing template untouched.

---

## `league:health`

**Description:** Prints the same "needs attention" checks shown on **Commissioner → Overview** for every active league (or one league): overdue matches, playoffs ready to close, blocked or missing season start, missing match config, paused or stalled drafts, missing Discord webhook, stale schedule requests and trades, and an upcoming trade deadline.

```bash
php artisan league:health          # every active league
php artisan league:health 12 --strict   # exit 1 when league 12 has a warning
```

---

## `league:import-legacy`

**Description:** Import completed leagues from the prototype app's database dump as historical leagues with fresh IDs. Writes go through the query builder, so no Discord notifications or broadcasts fire.

**Signature:**

```text
league:import-legacy
    {path=database/data/legacy-leagues : Directory with the prototype CSV dump (one headerless CSV per table) and an optional playoffs.json}
    {--league=* : Prototype league id to import (default 1 and 2)}
    {--user-map=* : Pin a prototype coach to an existing account as legacyUserId:userId}
    {--commit : Write to the database; without it the command only prints the plan}
```

**Behavior:**

- Each coach is matched to an account by email, then by name, Discord username or Showdown username (only when exactly one account matches). Unmatched coaches get a placeholder account with an `@legacy.pillarbois.invalid` email; merge it later with `user:merge-legacy`.
- Standings (set W-L, victory points) come from the prototype's stored totals, which include forfeits credited by hand; game wins and losses are recomputed from the imported sets.
- Only final rosters survive in the dump, so draft picks are listed per team, most expensive first.
- `playoffs.json` holds the brackets, which the prototype did not store. The final's winner becomes the league champion.
- A league whose name and creation time already exist is skipped, so re-running is safe.

## `user:merge-legacy`

**Description:** Move a placeholder account created by `league:import-legacy` onto a real account (teams, league titles, leagues owned), then delete the placeholder. Dry run unless `--commit` is passed; refuses non-placeholder accounts and accounts that both have a team in the same league.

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

## `league:pokemon-template-from-regulation`

**Description:** Build the pool template for a regulation (slug `<version-group-slug>-legal-pool`). When `database/data/pool-templates/drafteon/<version-group-slug>.csv` exists (`pokemon,cost`, pokedex names), the template is that draft board as-is, named “<version group> — Drafteon board”; Megas are separate picks, and forms the app drafts as one species (e.g. Meowstic-F) merge at the higher cost; every Rotom form is its own pick. Boards ship for Champions Reg M-A to M-D, copied from Drafteon’s public boards (110-point budget). Without a board, the template lists every Pokémon ingested for the regulation once (Megas folded into the base) with starting costs from `config('pokemon.regulation_template_costs')`: Showdown ladder usage % for the version group’s `showdown_format_key`, or base stat total of its strongest form. League creators adjust costs after applying the template.

To refresh a board, replace its CSV and run the command with `--refresh`.

**Signature:**

```text
league:pokemon-template-from-regulation
    {slug?* : Version group slug(s); defaults to every Champions regulation in config(pokemon.version_group_sources)}
    {--refresh : Rebuild templates that already exist (overwrites cost edits)}
    {--no-publish : Create or update the templates as unpublished}
    {--dry-run : Show the costs that would be written without saving}
```

**Example:**

```bash
php artisan league:pokemon-template-from-regulation --dry-run      # preview every Champions regulation
php artisan league:pokemon-template-from-regulation champions-reg-md --refresh   # re-price after new usage data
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

## `matches:flag-overdue`

**Description:** Flags unplayed, non-bye sets in Regular Season leagues once they are past their deadline plus the league's grace period (`match_configs.overdue_grace_days`, default 2), and sends one Discord digest per league that mentions the league admins and links to **Commissioner → Overdue Matches**.

**Behavior:**

- A set's deadline is `sets.deadline_at` when an admin extended it; otherwise the round calendar (round ends the day before the next round starts, America/New_York). The final round, or every round for "all at once" leagues, uses `set_end_date` when it is set.
- Already flagged sets are not sent again. Extending a deadline clears the flag.
- Admins resolve flagged sets from the admin page: award a 2-0 forfeit (stored in `sets.forfeit_team_id`, undone by Reopen Match) or extend the deadline.

**Scheduling:** daily at 00:30 America/New_York.

---

## `leagues:wrap-up-seasons`

**Description:** Closes out Regular Season leagues once every non-bye set is reported.

**Behavior:**

- Playoffs disabled: sets the winner to the top team (victory points, then set wins, then fewest set losses), marks the league Completed, and announces the champion on Discord.
- Playoffs enabled: seeds from the same standings order, keeps the configured bracket size when enough active teams qualify (otherwise the largest supported size that fits), generates the bracket, moves the league to Playoffs, and posts the seeds on Discord. Admins can still reset and regenerate from the Playoffs admin page.
- Leagues whose playoff bracket already exists are skipped.

**Scheduling:** every 15 minutes.

---

## `inspire` (demo closure)

Defined in `routes/console.php`. Displays an inspirational quote via Laravel’s `Inspiring` facade. Not used for application data.

```bash
php artisan inspire
```
