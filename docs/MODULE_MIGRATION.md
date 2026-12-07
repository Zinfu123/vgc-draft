# V2 module migration tracker

Agent and human handoff file for the parallel v2 rebuild. See [architecture/adr/001-parallel-v2-modules.md](architecture/adr/001-parallel-v2-modules.md).

## Current focus

**Integration branch:** `Dev` (Laravel Cloud dev environment)

**Next PR:** none. The migration is complete.

**Remaining v1 controllers:** none. `/v2` preview routes, the preview nav and `V2_PREVIEW_NAV` are removed, and the V2 folders are merged into `app/Modules/{Name}` (see `app/Modules/README.md`).

**Blocked:** none

## Dev environment workflow

| Branch | Environment | Deploy |
|--------|-------------|--------|
| `Dev` | Laravel Cloud **dev** | GitHub Actions → `LARAVEL_CLOUD_DEV_DEPLOY_HOOK` |
| `main` | Laravel Cloud **production** | GitHub Actions → `LARAVEL_CLOUD_DEPLOY_HOOK` |

**Day-to-day v2 work:**

1. `git checkout Dev && git pull origin Dev`
2. `git checkout -b v2/{module}-{add|cutover}`
3. Open PR **into `Dev`** (not `main`)
4. QA on the dev environment after merge to `Dev`
5. When a release batch is ready, merge `Dev` → `main`

**Dev env checklist (Laravel Cloud):**

- Run migrations after deploy: `php artisan migrate --force`
- Integrity check: `php artisan module:audit` (all modules) or `module:audit {Module}`

## PR queue

| # | Branch | Status | PR | Notes |
|---|--------|--------|-----|-------|
| 1 | `v2/phase-0-scaffold` | merged | #13 | |
| 2 | `v2/kernel-showdown-backend` | merged | #14 | Kernel ShowdownFormatHelper + frontend shims |
| 3 | `v2/pokedex-add` | merged | #15 | Preview routes + ability/move filters |
| 4 | `v2/pokedex-cutover` | merged | #16 | Production `/pokedex` serves v2 |
| 5 | `v2/team-coverage-add` | merged | #17 | Preview at `/v2/team-coverage` |
| 6 | `v2/team-coverage-cutover` | merged | #18 | Production `/team-coverage` serves v2 |
| 7 | `v2/teams-add` | merged | #19 | Preview at `/v2/teams` |
| 8 | `v2/teams-cutover` | merged | #20 | Production `/teams` serves v2 |
| 9 | `v2/draft-add` | merged | #21 | Preview at `/v2/draft` |
| 10 | `v2/draft-cutover` | merged | #22 | Production `/draft` serves v2 |
| 11 | `v2/matches-add` | merged | #24 | Preview at `/v2/match` |
| 12 | `v2/matches-cutover` | merged | #25 | Production `/match` serves v2; QA passed |
| 13 | `v2/trade-add` | merged | #26 | Preview at `/v2/leagues/{id}/trades` |
| 14 | `v2/trade-cutover` | merged | #27 | Production `/leagues/{id}/trades` serves v2; QA passed |
| 15 | `v2/playoffs-add` | merged | #28 | Preview at `/v2/leagues/{id}/admin/playoffs`; QA passed |
| 16 | `v2/playoffs-cutover` | merged | #29 | Production admin playoffs serves v2; QA passed |
| 17 | `v2/league-add` | merged | #30 | Preview at `/v2/leagues/{id}`; QA passed |
| 18 | `v2/league-cutover` | merged | — | Production `/leagues/*` serves v2 |
| 19 | `v2/league-wrap-up` | merged | #36 | Match config on v2 Matches (admin-only `PUT /leagues/{id}/admin/match-config`); removed v1 `MatchConfigController` and orphaned League/match pages |
| 20 | `v2/pokepaste` | merged | #38 | Add + cutover in one PR: `PokepasteOperations` contract, production `/pokepaste/*` serves v2; no `/v2` preview (preview shims are being removed) |
| 21 | `v2/match-prep` | merged | #41 | Add + cutover: `MatchPrepOperations` contract, production `/match-prep*` serves v2 |
| 22 | `v2/dashboard-calendar` | merged | #42 | Add + cutover: `DashboardOperations` + `CalendarOperations` contracts, `/dashboard` and `/calendar` serve v2 |
| 23 | `v2/stats` | merged | #43 | Add + cutover: `UsageStatsPages` contract, `/usage-stats*` serves v2 |
| 24 | `v2/league-pool-pages` | merged | #46 | `LeaguePoolPages` contract: league Pokémon page, pool template catalog and pool builder serve v2 |
| 25 | `v2/league-pool-admin` | merged | #48 | `LeaguePoolAdminOperations` contract: commissioner pool page serves v2; last v1 controller removed |
| 26 | `v2/remove-preview-scaffolding` | merged | #50 | Removed `/v2/*` redirect routes, `routes/v2.php`, preview nav (config, shared prop, banner), `V2_PREVIEW_NAV` |
| 27 | `v2/flatten-modules` | open | — | Moved `app/Modules/V2/{Name}/{Http,Providers,Audit}` into `app/Modules/{Name}/`; deptrac layers are now `ModuleHttp` → `Kernel` and `ModuleDomain` → `Kernel` + `ModuleDomain` |

## Module status

| Module | Phase | Add PR | Cutover PR | Audit passed | v1 deleted | Preview URLs |
|--------|-------|--------|------------|--------------|------------|--------------|
| Kernel | 1 | #13 | — | in progress | — | — |
| Pokedex | 2 | #15 | #16 | ☐ | partial | `/pokedex` |
| TeamCoverage | 2 | #17 | #18 | ☐ | partial | `/team-coverage` |
| Teams | 3 | #19 | #20 | ☐ | partial | `/teams` |
| Draft | 3 | #21 | #22 | ☐ | partial | `/draft` |
| Matches | 3 | #24 | #25 | ☐ | yes | `/match` |
| Trade | 3 | #26 | #27 | ☐ | yes | `/leagues/{id}/trades` |
| Playoffs | 3 | #28 | #29 | ☐ | yes | `/leagues/{id}/admin/playoffs` |
| League | 3 | #30 | merged | ☐ | yes | `/leagues/{id}` |
| Pokepaste | 4 | open | open | ☐ | yes | `/pokepaste/{id}` |
| MatchPrep | 4 | open | open | ☐ | yes | `/match-prep` |
| Dashboard | 4 | open | open | n/a (no own tables) | yes | `/dashboard` |
| Calendar | 4 | open | open | n/a (no own tables) | yes | `/calendar` |
| Stats | 5 | open | open | ☐ | yes | `/usage-stats` |

## Module providers

Module service providers are listed in `config('modules.providers')` and registered by `ModuleServiceProvider`. Each one registers its module auditor for `module:audit`. There are no `/v2/*` routes any more.
