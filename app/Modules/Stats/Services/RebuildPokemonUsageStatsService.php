<?php

namespace App\Modules\Stats\Services;

use App\Modules\Draft\Models\Bans;
use App\Modules\Draft\Models\DraftPick;
use App\Modules\League\Models\League;
use App\Modules\Matches\Models\Set;
use App\Modules\Matches\Models\SetGameResult;
use App\Modules\Playoffs\Models\PlayoffMatch;
use App\Modules\Stats\Models\PokemonUsageStat;
use App\Modules\Stats\Models\PokemonUsageStatsMeta;
use Illuminate\Support\Facades\DB;

/**
 * Rebuilds usage stats from scratch: once across all leagues (regulation '')
 * and once per league regulation, so the usage page can filter by regulation.
 */
class RebuildPokemonUsageStatsService
{
    public function __invoke(): void
    {
        $leagueIdsByRegulation = League::query()
            ->get(['id', 'regulation', 'pokemon_game'])
            ->groupBy(fn (League $league): string => $league->regulationSlug())
            ->map(fn ($leagues): array => $leagues->pluck('id')->map(fn ($id): int => (int) $id)->all());

        DB::transaction(function () use ($leagueIdsByRegulation): void {
            PokemonUsageStat::query()->delete();

            $this->rebuildScope('', null);

            foreach ($leagueIdsByRegulation as $regulation => $leagueIds) {
                $this->rebuildScope((string) $regulation, $leagueIds);
            }

            PokemonUsageStatsMeta::query()
                ->whereNotIn('regulation', ['', ...$leagueIdsByRegulation->keys()->map(fn ($r): string => (string) $r)->all()])
                ->delete();
        });
    }

    /**
     * @param  list<int>|null  $leagueIds  null = every league
     */
    private function rebuildScope(string $regulation, ?array $leagueIds): void
    {
        $setClass = Set::class;
        $playoffClass = PlayoffMatch::class;

        $totalPicks = (int) DraftPick::query()
            ->join('league_pokemon as lp', 'lp.id', '=', 'draft_picks.league_pokemon_id')
            ->whereNotNull('lp.pokedex_id')
            ->when($leagueIds !== null, fn ($q) => $q->whereIn('lp.league_id', $leagueIds))
            ->count();
        $totalBans = (int) Bans::query()
            ->whereNotNull('pokedex_id')
            ->when($leagueIds !== null, fn ($q) => $q->whereIn('league_id', $leagueIds))
            ->count();

        $pickRows = DB::table('draft_picks as dp')
            ->join('league_pokemon as lp', 'lp.id', '=', 'dp.league_pokemon_id')
            ->whereNotNull('lp.pokedex_id')
            ->when($leagueIds !== null, fn ($q) => $q->whereIn('lp.league_id', $leagueIds))
            ->selectRaw('lp.pokedex_id as pokedex_id, COUNT(*) as c')
            ->groupBy('lp.pokedex_id')
            ->get()
            ->keyBy('pokedex_id');

        $banRows = DB::table('draft_bans as db')
            ->whereNotNull('db.pokedex_id')
            ->when($leagueIds !== null, fn ($q) => $q->whereIn('db.league_id', $leagueIds))
            ->selectRaw('db.pokedex_id as pokedex_id, COUNT(*) as c')
            ->groupBy('db.pokedex_id')
            ->get()
            ->keyBy('pokedex_id');

        // Bring counts and game win/loss come from per-game replay data (set_game_results).
        // Each entry represents a single game; p1_pokemon / p2_pokemon are JSON arrays of pokedex_ids
        // for the 4 pokemon each side actually selected.
        $bringByDex = [];
        $gameWins = [];
        $gameLosses = [];
        $totalBringUnits = 0;

        $koByDex = [];

        $gameResults = SetGameResult::query()
            ->whereNotNull('p1_pokemon')
            ->whereNotNull('p2_pokemon')
            ->when($leagueIds !== null, fn ($q) => $q->whereIn('set_id', Set::query()->whereIn('league_id', $leagueIds)->select('id')))
            ->get(['p1_team_id', 'p2_team_id', 'winner_team_id', 'p1_pokemon', 'p2_pokemon', 'p1_knockouts', 'p2_knockouts']);

        foreach ($gameResults as $result) {
            $p1Ids = $result->p1_pokemon ?? [];
            $p2Ids = $result->p2_pokemon ?? [];

            foreach ($p1Ids as $dexId) {
                $dexId = (int) $dexId;
                $bringByDex[$dexId] = ($bringByDex[$dexId] ?? 0) + 1;
                $totalBringUnits++;
            }
            foreach ($p2Ids as $dexId) {
                $dexId = (int) $dexId;
                $bringByDex[$dexId] = ($bringByDex[$dexId] ?? 0) + 1;
                $totalBringUnits++;
            }

            if ($result->winner_team_id !== null) {
                $winnerIds = (int) $result->winner_team_id === (int) $result->p1_team_id ? $p1Ids : $p2Ids;
                $loserIds = (int) $result->winner_team_id === (int) $result->p1_team_id ? $p2Ids : $p1Ids;

                foreach ($winnerIds as $dexId) {
                    $dexId = (int) $dexId;
                    $gameWins[$dexId] = ($gameWins[$dexId] ?? 0) + 1;
                }
                foreach ($loserIds as $dexId) {
                    $dexId = (int) $dexId;
                    $gameLosses[$dexId] = ($gameLosses[$dexId] ?? 0) + 1;
                }
            }

            foreach (array_merge($result->p1_knockouts ?? [], $result->p2_knockouts ?? []) as $dexId) {
                $dexId = (int) $dexId;
                $koByDex[$dexId] = ($koByDex[$dexId] ?? 0) + 1;
            }
        }

        /** @var array<int, int> $gameBringByDex */
        $gameBringByDex = $bringByDex;

        // Fallback: sets/playoffs that have pokepaste data but no game results contribute
        // bring counts from their match pokepastes (6-pokemon team preview level).
        $this->mergeFallbackBringFromSets($setClass, $bringByDex, $totalBringUnits, $leagueIds);
        $this->mergeFallbackBringFromPlayoffs($playoffClass, $bringByDex, $totalBringUnits, $leagueIds);

        $allIds = array_values(array_unique(array_filter(
            array_map('intval', array_merge(
                array_keys($bringByDex),
                array_keys($gameWins),
                array_keys($gameLosses),
                array_keys($koByDex),
                $pickRows->keys()->all(),
                $banRows->keys()->all(),
            )),
            fn (int $id): bool => $id > 0,
        )));

        foreach ($allIds as $pokedexId) {
            $gameBringCount = (int) ($gameBringByDex[$pokedexId] ?? 0);
            $koCount = (int) ($koByDex[$pokedexId] ?? 0);

            PokemonUsageStat::query()->create([
                'pokedex_id' => $pokedexId,
                'regulation' => $regulation,
                'draft_pick_count' => (int) ($pickRows->get($pokedexId)?->c ?? 0),
                'draft_ban_count' => (int) ($banRows->get($pokedexId)?->c ?? 0),
                'match_bring_count' => (int) ($bringByDex[$pokedexId] ?? 0),
                'game_bring_count' => $gameBringCount,
                'game_wins' => (int) ($gameWins[$pokedexId] ?? 0),
                'game_losses' => (int) ($gameLosses[$pokedexId] ?? 0),
                'ko_count' => $koCount,
                'avg_ko_per_game' => $gameBringCount > 0 ? round($koCount / $gameBringCount, 4) : null,
            ]);
        }

        PokemonUsageStatsMeta::query()->updateOrCreate(
            ['regulation' => $regulation],
            [
                'total_picks' => $totalPicks,
                'total_bans' => $totalBans,
                'total_bring_units' => $totalBringUnits,
                'rebuilt_at' => now(),
            ]
        );
    }

    /**
     * For completed sets that have no set_game_results entries, fall back to the
     * match pokepaste (6-pokemon team preview) for bring counts only.
     * These are typically older matches completed before replay parsing was introduced.
     *
     * @param  array<int, int>  $bringByDex
     * @param  list<int>|null  $leagueIds
     */
    private function mergeFallbackBringFromSets(string $setClass, array &$bringByDex, int &$totalBringUnits, ?array $leagueIds): void
    {
        $setsWithGameResults = SetGameResult::query()
            ->pluck('set_id')
            ->unique()
            ->all();

        $rows = DB::select('
            SELECT pokedex_id, COUNT(*) as c FROM (
                SELECT DISTINCT stp.matchable_type, stp.matchable_id, stp.team_id, lp.pokedex_id AS pokedex_id
                FROM sets s
                INNER JOIN set_team_pokepastes stp ON stp.matchable_type = ? AND stp.matchable_id = s.id
                INNER JOIN set_team_pokepaste_slots sl ON sl.set_team_pokepaste_id = stp.id AND sl.league_pokemon_id IS NOT NULL
                INNER JOIN league_pokemon lp ON lp.id = sl.league_pokemon_id
                WHERE s.status = 0 AND s.team1_score IS NOT NULL AND s.team2_score IS NOT NULL
                  AND s.id NOT IN ('.implode(',', count($setsWithGameResults) > 0 ? $setsWithGameResults : [0]).')
                  '.$this->leagueFilterSql('s.league_id', $leagueIds).'
            ) sub
            GROUP BY pokedex_id
        ', [$setClass]);

        foreach ($rows as $row) {
            $pid = (int) $row->pokedex_id;
            $bringByDex[$pid] = ($bringByDex[$pid] ?? 0) + (int) $row->c;
            $totalBringUnits += (int) $row->c;
        }
    }

    /**
     * @param  array<int, int>  $bringByDex
     * @param  list<int>|null  $leagueIds
     */
    private function mergeFallbackBringFromPlayoffs(string $playoffClass, array &$bringByDex, int &$totalBringUnits, ?array $leagueIds): void
    {
        $rows = DB::select('
            SELECT pokedex_id, COUNT(*) as c FROM (
                SELECT DISTINCT stp.matchable_type, stp.matchable_id, stp.team_id, lp.pokedex_id AS pokedex_id
                FROM playoff_matches pm
                INNER JOIN playoffs p ON p.id = pm.playoff_id
                INNER JOIN set_team_pokepastes stp ON stp.matchable_type = ? AND stp.matchable_id = pm.id
                INNER JOIN set_team_pokepaste_slots sl ON sl.set_team_pokepaste_id = stp.id AND sl.league_pokemon_id IS NOT NULL
                INNER JOIN league_pokemon lp ON lp.id = sl.league_pokemon_id
                WHERE pm.winner_team_id IS NOT NULL AND pm.completed_at IS NOT NULL
                  AND pm.team1_score IS NOT NULL AND pm.team2_score IS NOT NULL
                  '.$this->leagueFilterSql('p.league_id', $leagueIds).'
            ) sub
            GROUP BY pokedex_id
        ', [$playoffClass]);

        foreach ($rows as $row) {
            $pid = (int) $row->pokedex_id;
            $bringByDex[$pid] = ($bringByDex[$pid] ?? 0) + (int) $row->c;
            $totalBringUnits += (int) $row->c;
        }
    }

    /**
     * An "AND column IN (...)" clause for raw SQL; ids are cast to int, so the list is safe to inline.
     *
     * @param  list<int>|null  $leagueIds
     */
    private function leagueFilterSql(string $column, ?array $leagueIds): string
    {
        if ($leagueIds === null) {
            return '';
        }

        $ids = array_map('intval', $leagueIds);

        return 'AND '.$column.' IN ('.implode(',', $ids === [] ? [0] : $ids).')';
    }
}
