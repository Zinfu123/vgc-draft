<?php

namespace App\Modules\League\Services;

use App\Enums\Playoffs\PlayoffFormat;
use App\Enums\Playoffs\PlayoffStatus;
use App\Modules\League\Enums\LeagueStatus;
use App\Modules\Matches\Models\MatchConfig;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * Imports leagues from the prototype app's database dump (headerless CSVs, one per table)
 * into the current schema with fresh primary keys.
 *
 * Writes go straight through the query builder so no model events, broadcasts or Discord
 * notifications fire, and the historical timestamps are kept.
 */
class LegacyLeagueImportService
{
    public const PLACEHOLDER_EMAIL_DOMAIN = 'legacy.pillarbois.invalid';

    /**
     * Column order of each prototype table, as created by its migrations
     * (Postgres appends columns added later, ignoring `->after()`).
     *
     * @var array<string, list<string>>
     */
    private const COLUMNS = [
        'users' => ['id', 'name', 'email', 'email_verified_at', 'password', 'remember_token', 'created_at', 'updated_at', 'role', 'match_wins', 'match_losses', 'game_wins', 'game_losses'],
        'leagues' => ['id', 'admin_id', 'name', 'frequency', 'days_per_week', 'draft_start_date', 'league_end_date', 'is_active', 'created_at', 'updated_at', 'deleted_at'],
        'league_users' => ['id', 'league_id', 'user_id', 'victory_points', 'draft_points', 'wins', 'losses', 'is_active', 'seed', 'created_at', 'updated_at', 'deleted_at', 'player_trades', 'free_agency_trades'],
        'pokedex' => ['id', 'pokedex_number', 'name', 'type1', 'type2', 'speed', 'created_at', 'updated_at', 'sprite_url'],
        'league_pokemon' => ['id', 'league_id', 'pokedex_id', 'cost', 'created_at', 'updated_at'],
        'league_user_pokemon' => ['id', 'league_id', 'league_user_id', 'pokedex_id', 'draft_points_spent', 'created_at', 'updated_at'],
        'league_weeks' => ['id', 'league_id', 'week_number', 'start_date', 'end_date', 'is_completed', 'created_at', 'updated_at'],
        'league_game_sets' => ['id', 'league_id', 'league_week_id', 'player_1_name', 'player_2_name', 'is_completed', 'created_at', 'updated_at'],
        'league_game_set_players' => ['id', 'league_game_set_id', 'league_user_id', 'user_id', 'created_at', 'updated_at', 'winner', 'games_won'],
        'league_games' => ['id', 'league_game_set_id', 'player_1_name', 'player_2_name', 'is_completed', 'created_at', 'updated_at', 'winner_id', 'replay_url'],
        'league_game_players' => ['id', 'league_game_id', 'league_user_id', 'user_id', 'created_at', 'updated_at', 'winner'],
        'league_game_pokemon' => ['id', 'league_game_id', 'league_game_set_pokemon_id', 'pokedex_id', 'tera_type', 'created_at', 'updated_at', 'league_game_player_id'],
    ];

    /** @var array<string, list<array<string, string>>> */
    private array $tables = [];

    /**
     * Parse the dump and work out everything the import would write, without writing.
     *
     * @param  list<int>  $legacyLeagueIds
     * @param  array<int, int>  $userOverrides  legacy user id => current user id
     * @return array<string, mixed>
     */
    public function plan(string $directory, array $legacyLeagueIds, array $userOverrides = []): array
    {
        $this->load($directory);
        $playoffs = $this->loadPlayoffs($directory);

        $leagues = collect($this->tables['leagues'])->keyBy('id');
        foreach ($legacyLeagueIds as $legacyLeagueId) {
            if (! $leagues->has((string) $legacyLeagueId)) {
                throw new InvalidArgumentException("League {$legacyLeagueId} is not in leagues.csv.");
            }
        }

        $leaguePlans = [];
        $legacyUserIds = [];
        foreach ($legacyLeagueIds as $legacyLeagueId) {
            $leaguePlan = $this->planLeague($leagues->get((string) $legacyLeagueId), $playoffs[(string) $legacyLeagueId] ?? null);
            $leaguePlans[] = $leaguePlan;
            $legacyUserIds = [...$legacyUserIds, $leaguePlan['owner_legacy_user_id'], ...array_column($leaguePlan['teams'], 'legacy_user_id')];
        }

        return [
            'users' => $this->planUsers(array_values(array_unique($legacyUserIds)), $userOverrides),
            'leagues' => $leaguePlans,
        ];
    }

    /**
     * Write a plan made by {@see plan()} in one transaction.
     *
     * @param  array<string, mixed>  $plan
     * @return array<int, int> legacy league id => new league id
     */
    public function import(array $plan): array
    {
        return DB::transaction(function () use ($plan): array {
            $userIds = $this->writeUsers($plan['users']);

            $created = [];
            foreach ($plan['leagues'] as $leaguePlan) {
                $created[$leaguePlan['legacy_id']] = $this->writeLeague($leaguePlan, $userIds);
            }

            return $created;
        });
    }

    private function load(string $directory): void
    {
        foreach (self::COLUMNS as $table => $columns) {
            $path = rtrim($directory, '/\\').DIRECTORY_SEPARATOR.$table.'.csv';
            if (! is_file($path)) {
                throw new InvalidArgumentException("Missing {$table}.csv in {$directory}.");
            }

            $rows = [];
            $handle = fopen($path, 'r');
            while (($line = fgetcsv($handle, 0, ',', '"', '')) !== false) {
                if ($line === [null] || $line === []) {
                    continue;
                }
                if (count($line) !== count($columns)) {
                    fclose($handle);
                    throw new InvalidArgumentException(sprintf('%s.csv: expected %d columns, found %d in row starting "%s".', $table, count($columns), count($line), $line[0] ?? ''));
                }
                $row = array_combine($columns, $line);
                foreach ($row as $column => $value) {
                    // Some prototype rows have blank timestamps, which Postgres rejects.
                    if ($value === '' && str_ends_with($column, '_at')) {
                        $row[$column] = null;
                    }
                }
                $rows[] = $row;
            }
            fclose($handle);

            $this->tables[$table] = $rows;
        }
    }

    /**
     * @param  array<string, string>  $league
     * @param  array<string, mixed>|null  $playoffSpec
     * @return array<string, mixed>
     */
    private function planLeague(array $league, ?array $playoffSpec): array
    {
        $legacyLeagueId = $league['id'];
        $warnings = [];
        $league['updated_at'] ??= $league['created_at'];

        $oldUsers = collect($this->tables['users'])->keyBy('id');
        $leagueUsers = collect($this->tables['league_users'])->where('league_id', $legacyLeagueId)->keyBy('id');
        $weeks = collect($this->tables['league_weeks'])->where('league_id', $legacyLeagueId)->keyBy('id');

        if ($this->existingLeagueId($league) !== null) {
            $warnings[] = 'A league with this name and creation time already exists, so it will be skipped.';
        }

        $teams = $leagueUsers->map(fn (array $leagueUser): array => [
            'legacy_league_user_id' => (int) $leagueUser['id'],
            'legacy_user_id' => (int) $leagueUser['user_id'],
            'coach' => $oldUsers->get($leagueUser['user_id'])['name'] ?? 'Unknown',
            'pick_position' => $leagueUser['seed'] !== '' ? (int) $leagueUser['seed'] : 1,
            'draft_points' => (int) $leagueUser['draft_points'],
            'trades' => (int) $leagueUser['free_agency_trades'],
            'victory_points' => (int) $leagueUser['victory_points'],
            'set_wins' => (int) $leagueUser['wins'],
            'set_losses' => (int) $leagueUser['losses'],
            'game_wins' => 0,
            'game_losses' => 0,
            'medal_placement' => 0,
            'created_at' => $leagueUser['created_at'] ?? $league['created_at'],
            'updated_at' => $leagueUser['updated_at'] ?? $leagueUser['created_at'] ?? $league['updated_at'],
            'dropped_at' => null,
        ])->all();

        $legacyDex = collect($this->tables['pokedex'])->keyBy('id');
        $rosterByDex = collect($this->tables['league_user_pokemon'])
            ->where('league_id', $legacyLeagueId)
            ->keyBy('pokedex_id');

        $pool = collect($this->tables['league_pokemon'])
            ->where('league_id', $legacyLeagueId)
            ->map(fn (array $row): array => [
                'pokedex_id' => (int) $row['pokedex_id'],
                'legacy_name' => $legacyDex->get($row['pokedex_id'])['name'] ?? null,
                'cost' => (int) $row['cost'],
                'drafted_by_legacy_league_user_id' => isset($rosterByDex[$row['pokedex_id']]) ? (int) $rosterByDex[$row['pokedex_id']]['league_user_id'] : null,
                'created_at' => $row['created_at'] ?? $league['created_at'],
            ])
            ->values()
            ->all();

        $pool = $this->resolvePokedex($pool, $warnings);

        foreach ($rosterByDex as $pokedexId => $rosterRow) {
            if (! collect($pool)->contains('legacy_pokedex_id', (int) $pokedexId)) {
                $warnings[] = 'Roster pokemon '.($legacyDex->get($pokedexId)['name'] ?? $pokedexId).' is not in the pool and was left out.';
            }
        }

        [$sets, $gameTotals] = $this->planSets($legacyLeagueId, $leagueUsers, $oldUsers, $weeks, $warnings);

        foreach ($teams as $leagueUserId => &$team) {
            $team['game_wins'] = $gameTotals[$leagueUserId]['won'] ?? 0;
            $team['game_losses'] = $gameTotals[$leagueUserId]['lost'] ?? 0;

            $playedSets = collect($sets)->filter(fn (array $set): bool => in_array($leagueUserId, [$set['team1'], $set['team2']], true));
            $hasRoster = collect($pool)->contains('drafted_by_legacy_league_user_id', $leagueUserId);
            if (! $hasRoster && $playedSets->isNotEmpty()) {
                $team['dropped_at'] = $team['updated_at'];
            }
        }
        unset($team);

        // The prototype stored no budget; spent plus remaining points gives it for most teams
        // (free-agency point trades skew a few), so take the most common total.
        $draftBudget = collect($teams)
            ->map(fn (array $team, int $leagueUserId): int => $team['draft_points'] + (int) collect($pool)->where('drafted_by_legacy_league_user_id', $leagueUserId)->sum('cost'))
            ->filter(fn (int $total, int $leagueUserId): bool => collect($pool)->contains('drafted_by_legacy_league_user_id', $leagueUserId))
            ->countBy()
            ->sortDesc()
            ->keys()
            ->first() ?? 110;

        $playoff = $playoffSpec !== null ? $this->planPlayoff($playoffSpec, $leagueUsers, $oldUsers) : null;
        if ($playoff !== null) {
            $final = collect($playoff['matches'])->sortByDesc('round')->first();
            $teams[$final['winner']]['medal_placement'] = 1;
            $teams[$final['winner'] === $final['team1'] ? $final['team2'] : $final['team1']]['medal_placement'] = 2;
        }

        $standingsLeader = collect($teams)->sortByDesc(fn (array $team): array => [$team['victory_points'], $team['set_wins'], $team['game_wins'] - $team['game_losses']])->first();
        $champion = collect($teams)->firstWhere('medal_placement', 1) ?? $standingsLeader;
        $playoffDate = $leagueUsers->max('updated_at');

        $sortedWeeks = $weeks->sortBy(fn (array $week): int => (int) $week['week_number']);

        return [
            'legacy_id' => (int) $legacyLeagueId,
            'name' => $league['name'],
            'owner_legacy_user_id' => (int) $league['admin_id'],
            'winner_legacy_user_id' => $champion['legacy_user_id'] ?? null,
            'champion_from_standings' => collect($teams)->firstWhere('medal_placement', 1) === null,
            'draft_date' => $league['draft_start_date'],
            'set_start_date' => $sortedWeeks->first()['start_date'] ?? $league['draft_start_date'],
            'set_end_date' => $sortedWeeks->last()['end_date'] ?? ($league['league_end_date'] ?: null),
            'round_count' => $sortedWeeks->count(),
            'draft_budget' => (int) $draftBudget,
            'created_at' => $league['created_at'],
            'updated_at' => $league['updated_at'],
            'teams' => $teams,
            'pool' => $pool,
            'sets' => $sets,
            'playoff' => $playoff,
            'playoff_date' => $playoffDate,
            'warnings' => $warnings,
        ];
    }

    /**
     * Match each prototype pokedex row to the current pokedex: same id and name first, then by name.
     *
     * @param  list<array<string, mixed>>  $pool
     * @param  list<string>  $warnings
     * @return list<array<string, mixed>>
     */
    private function resolvePokedex(array $pool, array &$warnings): array
    {
        $current = DB::table('pokedex')->get(['id', 'name']);
        $byId = $current->keyBy('id');
        $byName = $current->groupBy(fn (object $row): string => Str::lower($row->name));

        $resolved = [];
        foreach ($pool as $row) {
            $name = Str::lower((string) $row['legacy_name']);
            $match = $byId->get($row['pokedex_id']);
            if ($match === null || Str::lower($match->name) !== $name) {
                $match = $byName->get($name)?->first();
            }

            if ($match === null) {
                $warnings[] = "Pool pokemon {$row['legacy_name']} has no match in the current pokedex and was left out.";

                continue;
            }

            $resolved[] = [...$row, 'legacy_pokedex_id' => $row['pokedex_id'], 'pokedex_id' => (int) $match->id, 'name' => $match->name];
        }

        return $resolved;
    }

    /**
     * @return array{0: list<array<string, mixed>>, 1: array<int, array{won: int, lost: int}>}
     */
    private function planSets(string $legacyLeagueId, $leagueUsers, $oldUsers, $weeks, array &$warnings): array
    {
        $setPlayers = collect($this->tables['league_game_set_players'])->groupBy('league_game_set_id');
        $games = collect($this->tables['league_games'])->groupBy('league_game_set_id');
        $gamePlayers = collect($this->tables['league_game_players'])->keyBy('id');
        $gamePokemon = collect($this->tables['league_game_pokemon'])->groupBy('league_game_id');
        $leagueUserByUserId = $leagueUsers->keyBy('user_id');

        $sets = [];
        $gameTotals = [];

        foreach (collect($this->tables['league_game_sets'])->where('league_id', $legacyLeagueId)->sortBy(fn (array $s): int => (int) $s['id']) as $set) {
            $label = "{$set['player_1_name']} vs {$set['player_2_name']}";
            $set['created_at'] ??= ($weeks->get($set['league_week_id'])['start_date'] ?? null) ?? $set['updated_at'];
            $set['updated_at'] ??= $set['created_at'];
            $players = $setPlayers->get($set['id'], collect())->keyBy('league_user_id');
            $team1 = $this->leagueUserIdForName($set['player_1_name'], $oldUsers, $leagueUserByUserId);
            $team2 = $this->leagueUserIdForName($set['player_2_name'], $oldUsers, $leagueUserByUserId);

            if ($team1 === null || $team2 === null || $players->count() !== 2) {
                $warnings[] = "Set {$label} (week ".($weeks->get($set['league_week_id'])['week_number'] ?? '?').') could not be matched to two coaches and was left out.';

                continue;
            }

            $setGames = $games->get($set['id'], collect())->sortBy(fn (array $g): int => (int) $g['id'])->values();
            $gameResults = [];
            $replays = [];
            $wins = [$team1 => 0, $team2 => 0];
            foreach ($setGames as $game) {
                if (max($wins) >= 2) {
                    // Best of three: anything recorded after a side reached two wins was a data-entry mistake.
                    break;
                }

                $winnerLeagueUserId = isset($gamePlayers[$game['winner_id']]) ? (int) $gamePlayers[$game['winner_id']]['league_user_id'] : null;
                $replay = trim((string) $game['replay_url']);
                if ($replay !== '' && in_array($replay, $replays, true)) {
                    continue;
                }
                if ($replay !== '') {
                    $replays[] = $replay;
                }
                if ($winnerLeagueUserId === null || ! array_key_exists($winnerLeagueUserId, $wins)) {
                    continue;
                }
                $wins[$winnerLeagueUserId]++;

                $picksBySide = $gamePokemon->get($game['id'], collect())
                    ->groupBy(fn (array $p): int => (int) ($gamePlayers[$p['league_game_player_id']]['league_user_id'] ?? 0))
                    ->map(fn ($rows): array => $rows->pluck('pokedex_id')->map(fn ($id): int => (int) $id)->values()->all());

                $gameResults[] = [
                    'winner' => $winnerLeagueUserId,
                    'p1_pokemon' => $picksBySide->has($team1) && $picksBySide->has($team2) ? $picksBySide[$team1] : null,
                    'p2_pokemon' => $picksBySide->has($team1) && $picksBySide->has($team2) ? $picksBySide[$team2] : null,
                    'created_at' => $game['created_at'] ?? $set['updated_at'],
                ];
            }

            if (max($wins) < 2) {
                // Game-level winners are missing; fall back to the set totals the prototype stored.
                $wins = [$team1 => (int) $players[$team1]['games_won'], $team2 => (int) $players[$team2]['games_won']];
                $gameResults = [];
            }

            if ($wins[$team1] === $wins[$team2]) {
                $warnings[] = "Set {$label} has no winner on record ({$wins[$team1]}-{$wins[$team2]}) and was left out.";

                continue;
            }

            $gameTotals[$team1]['won'] = ($gameTotals[$team1]['won'] ?? 0) + $wins[$team1];
            $gameTotals[$team1]['lost'] = ($gameTotals[$team1]['lost'] ?? 0) + $wins[$team2];
            $gameTotals[$team2]['won'] = ($gameTotals[$team2]['won'] ?? 0) + $wins[$team2];
            $gameTotals[$team2]['lost'] = ($gameTotals[$team2]['lost'] ?? 0) + $wins[$team1];

            $sets[] = [
                'legacy_id' => (int) $set['id'],
                'round' => (int) ($weeks->get($set['league_week_id'])['week_number'] ?? 1),
                'team1' => $team1,
                'team2' => $team2,
                'team1_score' => $wins[$team1],
                'team2_score' => $wins[$team2],
                'winner' => $wins[$team1] > $wins[$team2] ? $team1 : $team2,
                'replays' => array_slice($replays, 0, 3),
                'games' => $gameResults,
                'created_at' => $set['created_at'],
                'updated_at' => $set['updated_at'],
            ];
        }

        return [$sets, $gameTotals];
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    private function loadPlayoffs(string $directory): array
    {
        $path = rtrim($directory, '/\\').DIRECTORY_SEPARATOR.'playoffs.json';

        return is_file($path) ? json_decode((string) file_get_contents($path), true, flags: JSON_THROW_ON_ERROR) : [];
    }

    /**
     * Resolve a hand-written bracket (seeds by coach name, matches with 1-based seeds) to legacy league user ids.
     *
     * @param  array<string, mixed>  $spec
     * @return array{seeds: list<int>, matches: list<array<string, mixed>>}
     */
    private function planPlayoff(array $spec, $leagueUsers, $oldUsers): array
    {
        $leagueUserByUserId = $leagueUsers->keyBy('user_id');
        $seeds = array_map(function (string $coach) use ($oldUsers, $leagueUserByUserId): int {
            return $this->leagueUserIdForName($coach, $oldUsers, $leagueUserByUserId)
                ?? throw new InvalidArgumentException("Playoff seed {$coach} is not a coach in this league.");
        }, $spec['seeds']);

        $winners = [];
        $matches = [];
        foreach ($spec['matches'] as $match) {
            $sides = [];
            $feeds = [];
            foreach (['team1', 'team2'] as $side) {
                if (isset($match[$side]['seed'])) {
                    $sides[$side] = $seeds[$match[$side]['seed'] - 1];
                    $feeds[$side] = ['kind' => 'seed', 'index' => $match[$side]['seed'] - 1];
                } else {
                    $sides[$side] = $winners[$match[$side]['winner_of']]
                        ?? throw new InvalidArgumentException("Playoff match {$match['slot']} feeds from unknown match {$match[$side]['winner_of']}.");
                    $feeds[$side] = ['kind' => 'winner_of', 'slot' => $match[$side]['winner_of']];
                }
            }

            [$score1, $score2] = $match['score'];
            $winners[$match['slot']] = $score1 > $score2 ? $sides['team1'] : $sides['team2'];
            $matches[] = [
                'slot' => $match['slot'],
                'round' => (int) $match['round'],
                'team1' => $sides['team1'],
                'team2' => $sides['team2'],
                'team1_score' => (int) $score1,
                'team2_score' => (int) $score2,
                'winner' => $winners[$match['slot']],
                'feeds' => $feeds,
            ];
        }

        return ['seeds' => $seeds, 'matches' => $matches];
    }

    private function leagueUserIdForName(string $name, $oldUsers, $leagueUserByUserId): ?int
    {
        $user = $oldUsers->first(fn (array $u): bool => Str::lower($u['name']) === Str::lower($name));

        return $user !== null && $leagueUserByUserId->has($user['id'])
            ? (int) $leagueUserByUserId[$user['id']]['id']
            : null;
    }

    /**
     * Pick a current account for each prototype coach.
     *
     * @param  list<int>  $legacyUserIds
     * @param  array<int, int>  $overrides
     * @return array<int, array{legacy_name: string, user_id: int|null, matched_by: string, placeholder_email: string|null}>
     */
    private function planUsers(array $legacyUserIds, array $overrides): array
    {
        $oldUsers = collect($this->tables['users'])->keyBy('id');
        $plans = [];

        foreach ($legacyUserIds as $legacyUserId) {
            $old = $oldUsers->get((string) $legacyUserId);
            $name = $old['name'] ?? "Coach {$legacyUserId}";

            if (isset($overrides[$legacyUserId])) {
                if (! DB::table('users')->where('id', $overrides[$legacyUserId])->exists()) {
                    throw new InvalidArgumentException("User map points {$name} at user {$overrides[$legacyUserId]}, which does not exist.");
                }
                $plans[$legacyUserId] = ['legacy_name' => $name, 'user_id' => $overrides[$legacyUserId], 'matched_by' => 'user map', 'placeholder_email' => null];

                continue;
            }

            [$userId, $matchedBy] = $this->matchUser($old);
            $plans[$legacyUserId] = [
                'legacy_name' => $name,
                'user_id' => $userId,
                'matched_by' => $matchedBy,
                'placeholder_email' => $userId === null ? "legacy-coach-{$legacyUserId}@".self::PLACEHOLDER_EMAIL_DOMAIN : null,
            ];
        }

        return $plans;
    }

    /**
     * @param  array<string, string>|null  $old
     * @return array{0: int|null, 1: string}
     */
    private function matchUser(?array $old): array
    {
        if ($old === null) {
            return [null, 'new placeholder'];
        }

        $email = Str::lower(trim($old['email']));
        if ($email !== '') {
            $byEmail = DB::table('users')->whereRaw('LOWER(email) = ?', [$email])->pluck('id');
            if ($byEmail->count() === 1) {
                return [(int) $byEmail->first(), 'email'];
            }
        }

        $name = Str::lower(trim($old['name']));
        foreach (['name', 'discord_username', 'showdown_username'] as $column) {
            $byName = DB::table('users')
                ->whereRaw("LOWER({$column}) = ?", [$name])
                ->where('email', 'not like', '%@'.self::PLACEHOLDER_EMAIL_DOMAIN)
                ->pluck('id');
            if ($byName->count() === 1) {
                return [(int) $byName->first(), $column];
            }
        }

        $placeholder = DB::table('users')->where('email', 'like', '%@'.self::PLACEHOLDER_EMAIL_DOMAIN)->whereRaw('LOWER(name) = ?', [$name])->value('id');

        return $placeholder !== null ? [(int) $placeholder, 'existing placeholder'] : [null, 'new placeholder'];
    }

    /**
     * @param  array<int, array<string, mixed>>  $users
     * @return array<int, int> legacy user id => user id
     */
    private function writeUsers(array $users): array
    {
        $ids = [];
        foreach ($users as $legacyUserId => $user) {
            if ($user['user_id'] !== null) {
                $ids[$legacyUserId] = $user['user_id'];

                continue;
            }

            $ids[$legacyUserId] = DB::table('users')->insertGetId([
                'name' => $user['legacy_name'],
                'email' => $user['placeholder_email'],
                'password' => Hash::make(Str::random(64)),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        return $ids;
    }

    /**
     * @param  array<string, mixed>  $plan
     * @param  array<int, int>  $userIds
     */
    private function writeLeague(array $plan, array $userIds): int
    {
        $existing = $this->existingLeagueId(['name' => $plan['name'], 'created_at' => $plan['created_at']]);
        if ($existing !== null) {
            return $existing;
        }

        $timestamps = ['created_at' => $plan['created_at'], 'updated_at' => $plan['updated_at']];

        $leagueId = DB::table('leagues')->insertGetId([
            'name' => $plan['name'],
            'status' => LeagueStatus::Completed->value,
            'league_owner' => $userIds[$plan['owner_legacy_user_id']],
            'winner' => $plan['winner_legacy_user_id'] !== null ? $userIds[$plan['winner_legacy_user_id']] : null,
            'set_frequency' => 1,
            'set_start_date' => $plan['set_start_date'],
            'set_end_date' => $plan['set_end_date'],
            'open' => false,
            'playoffs_enabled' => $plan['playoff'] !== null,
            'maximum_teams' => count($plan['teams']),
            'pokemon_generation' => 9,
            'pokemon_game' => 'scarlet_violet',
            'regulation' => 'scarlet-violet',
            ...$timestamps,
        ]);

        DB::table('draft_config')->insert([
            'league_id' => $leagueId,
            'draft_date' => $plan['draft_date'],
            'draft_points' => $plan['draft_budget'],
            'minimum_drafts' => 0,
            'ban_enabled' => false,
            'bans_per_user' => null,
            'minimum_cost_to_ban' => null,
            'draft_ended_at' => $plan['draft_date'],
            ...$timestamps,
        ]);

        $matchConfigId = DB::table('match_configs')->insertGetId([
            'league_id' => $leagueId,
            'enforce_round_count' => true,
            'round_count' => $plan['round_count'],
            'best_of' => 3,
            ...$timestamps,
        ]);

        $poolId = DB::table('pools')->insertGetId([
            'match_config_id' => $matchConfigId,
            'league_id' => $leagueId,
            'name' => 'Pool 1',
            ...$timestamps,
        ]);

        $teamIds = [];
        foreach ($plan['teams'] as $legacyLeagueUserId => $team) {
            $userId = $userIds[$team['legacy_user_id']];
            $teamIds[$legacyLeagueUserId] = DB::table('teams')->insertGetId([
                'league_id' => $leagueId,
                'user_id' => $userId,
                'name' => $team['coach']."'s Team",
                'pick_position' => $team['pick_position'],
                'trades' => $team['trades'],
                'draft_points' => $team['draft_points'],
                'victory_points' => $team['victory_points'],
                'set_wins' => $team['set_wins'],
                'set_losses' => $team['set_losses'],
                'game_wins' => $team['game_wins'],
                'game_losses' => $team['game_losses'],
                'admin_flag' => $userId === $userIds[$plan['owner_legacy_user_id']] ? 1 : 0,
                'pool_id' => $poolId,
                'seed' => $team['pick_position'],
                'medal_placement' => $team['medal_placement'],
                'created_at' => $team['created_at'],
                'updated_at' => $team['updated_at'],
                'dropped_at' => $team['dropped_at'],
            ]);
        }

        $draftId = DB::table('drafts')->insertGetId([
            'league_id' => $leagueId,
            'round_number' => 1,
            'status' => 0,
            'pick_number' => 0,
            ...$timestamps,
        ]);

        $picksByTeam = [];
        foreach ($plan['pool'] as $pokemon) {
            $draftedBy = $pokemon['drafted_by_legacy_league_user_id'] !== null ? $teamIds[$pokemon['drafted_by_legacy_league_user_id']] : null;
            $leaguePokemonId = DB::table('league_pokemon')->insertGetId([
                'league_id' => $leagueId,
                'pokedex_id' => $pokemon['pokedex_id'],
                'name' => $pokemon['name'],
                'cost' => $pokemon['cost'],
                'is_drafted' => $draftedBy !== null,
                'drafted_by' => $draftedBy,
                'created_at' => $pokemon['created_at'],
                'updated_at' => $pokemon['created_at'],
            ]);

            if ($draftedBy !== null) {
                $picksByTeam[$draftedBy][] = ['league_pokemon_id' => $leaguePokemonId, 'cost' => $pokemon['cost']];
            }
        }

        // Only final rosters survive in the dump, so picks are listed most expensive first per team.
        foreach ($picksByTeam as $teamId => $picks) {
            usort($picks, fn (array $a, array $b): int => $b['cost'] <=> $a['cost']);
            foreach ($picks as $index => $pick) {
                DB::table('draft_picks')->insert([
                    'draft_id' => $draftId,
                    'team_id' => $teamId,
                    'league_pokemon_id' => $pick['league_pokemon_id'],
                    'league_id' => $leagueId,
                    'round_number' => $index + 1,
                    'pick_number' => $index + 1,
                    'created_at' => $plan['draft_date'],
                    'updated_at' => $plan['draft_date'],
                ]);
            }
        }

        foreach ($plan['sets'] as $set) {
            $team1Id = $teamIds[$set['team1']];
            $team2Id = $teamIds[$set['team2']];
            $setId = DB::table('sets')->insertGetId([
                'league_id' => $leagueId,
                'pool_id' => $poolId,
                'round' => $set['round'],
                'team1_id' => $team1Id,
                'team2_id' => $team2Id,
                'team1_score' => $set['team1_score'],
                'team2_score' => $set['team2_score'],
                'team1_points' => MatchConfig::victoryPointsFor($set['team1_score'], $set['team2_score']),
                'team2_points' => MatchConfig::victoryPointsFor($set['team2_score'], $set['team1_score']),
                'winner_id' => $teamIds[$set['winner']],
                'replay1' => $set['replays'][0] ?? null,
                'replay2' => $set['replays'][1] ?? null,
                'replay3' => $set['replays'][2] ?? null,
                'status' => 0,
                'is_bye' => false,
                'created_at' => $set['created_at'],
                'updated_at' => $set['updated_at'],
            ]);

            foreach ($set['games'] as $index => $game) {
                DB::table('set_game_results')->insert([
                    'set_id' => $setId,
                    'game_number' => $index + 1,
                    'p1_team_id' => $team1Id,
                    'p2_team_id' => $team2Id,
                    'winner_team_id' => $teamIds[$game['winner']],
                    'p1_pokemon' => $game['p1_pokemon'] !== null ? json_encode($game['p1_pokemon']) : null,
                    'p2_pokemon' => $game['p2_pokemon'] !== null ? json_encode($game['p2_pokemon']) : null,
                    'created_at' => $game['created_at'],
                    'updated_at' => $game['created_at'],
                ]);
            }
        }

        if ($plan['playoff'] !== null) {
            $this->writePlayoff($plan['playoff'], $plan['playoff_date'], $leagueId, $poolId, $teamIds);
        }

        return $leagueId;
    }

    /**
     * @param  array{seeds: list<int>, matches: list<array<string, mixed>>}  $playoff
     * @param  array<int, int>  $teamIds
     */
    private function writePlayoff(array $playoff, string $playedAt, int $leagueId, int $poolId, array $teamIds): void
    {
        $playoffId = DB::table('playoffs')->insertGetId([
            'league_id' => $leagueId,
            'format' => PlayoffFormat::SingleElimination->value,
            'bracket_size' => count($playoff['seeds']),
            'status' => PlayoffStatus::Completed->value,
            'seed_order' => json_encode(array_map(fn (int $legacyId): int => $teamIds[$legacyId], $playoff['seeds'])),
            'created_at' => $playedAt,
            'updated_at' => $playedAt,
        ]);

        foreach ($playoff['matches'] as $sortOrder => $match) {
            $matchId = DB::table('playoff_matches')->insertGetId([
                'playoff_id' => $playoffId,
                'slot' => $match['slot'],
                'round_index' => $match['round'],
                'sort_order' => $sortOrder,
                'is_bronze' => false,
                'team1_id' => $teamIds[$match['team1']],
                'team2_id' => $teamIds[$match['team2']],
                'team1_score' => $match['team1_score'],
                'team2_score' => $match['team2_score'],
                'winner_team_id' => $teamIds[$match['winner']],
                'completed_at' => $playedAt,
                'feeds' => json_encode($match['feeds']),
                'created_at' => $playedAt,
                'updated_at' => $playedAt,
            ]);

            DB::table('sets')->insert([
                'league_id' => $leagueId,
                'playoff_match_id' => $matchId,
                'pool_id' => $poolId,
                'round' => $match['round'] + 1,
                'team1_id' => $teamIds[$match['team1']],
                'team2_id' => $teamIds[$match['team2']],
                'team1_score' => $match['team1_score'],
                'team2_score' => $match['team2_score'],
                'winner_id' => $teamIds[$match['winner']],
                'status' => 0,
                'is_bye' => false,
                'created_at' => $playedAt,
                'updated_at' => $playedAt,
            ]);
        }
    }

    /**
     * @param  array<string, string>  $league
     */
    private function existingLeagueId(array $league): ?int
    {
        $id = DB::table('leagues')
            ->where('name', $league['name'])
            ->where('created_at', Carbon::parse($league['created_at']))
            ->value('id');

        return $id !== null ? (int) $id : null;
    }
}
