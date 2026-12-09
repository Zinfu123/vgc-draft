<?php

namespace App\Modules\Stats\Actions;

use App\Modules\League\Enums\LeagueStatus;
use App\Modules\League\Models\League;
use App\Modules\Matches\Models\Set;
use App\Modules\Matches\Models\SetGameResult;
use App\Modules\Teams\Models\Team;
use Illuminate\Support\Collection;

/**
 * Builds career records for coaches across every league they have played in (cancelled
 * leagues excluded): per-season set and game records, titles, replay knockouts and faints,
 * head-to-head records, and the Pokémon they bring most.
 *
 * Records come from decided regular-season sets (sets.winner_id), so they match the
 * standings rather than any cached counters on teams.
 */
class ReadCoachCareerRecordsAction
{
    /**
     * @param  list<int>|null  $userIds  null reads every coach
     * @return array{
     *     teams: Collection<int, Team>,
     *     leagues: Collection<int, League>,
     *     team_records: array<int, array{set_wins: int, set_losses: int, game_wins: int, game_losses: int, kills: int, faints: int}>,
     *     head_to_head: array<int, array<int, array{wins: int, losses: int}>>,
     *     pokemon_usage: array<int, array<int, array{games: int, kills: int, faints: int}>>,
     * }
     */
    public function __invoke(?array $userIds = null): array
    {
        $leagues = League::query()
            ->where('status', '!=', LeagueStatus::Cancelled->value)
            ->get(['id', 'name', 'status', 'winner', 'regulation', 'pokemon_game', 'created_at'])
            ->keyBy('id');

        $teams = Team::query()
            ->whereIn('league_id', $leagues->keys())
            ->whereNotNull('user_id')
            ->when($userIds !== null, fn ($query) => $query->whereIn('user_id', $userIds))
            ->get(['id', 'name', 'logo', 'league_id', 'user_id', 'dropped_at'])
            ->keyBy('id');

        $userByTeam = $teams->mapWithKeys(fn (Team $team): array => [$team->id => (int) $team->user_id])->all();
        $teamIds = array_keys($userByTeam);

        $records = [];
        foreach ($teamIds as $teamId) {
            $records[$teamId] = ['set_wins' => 0, 'set_losses' => 0, 'game_wins' => 0, 'game_losses' => 0, 'kills' => 0, 'faints' => 0];
        }

        /** @var array<int, array<int, array{wins: int, losses: int}>> $headToHead */
        $headToHead = [];

        $sets = Set::query()
            ->whereNotNull('winner_id')
            ->where(fn ($query) => $query->whereIn('team1_id', $teamIds)->orWhereIn('team2_id', $teamIds))
            ->get(['id', 'team1_id', 'team2_id', 'team1_score', 'team2_score', 'winner_id']);

        $opponentTeamIds = $sets->flatMap(fn (Set $set): array => [(int) $set->team1_id, (int) $set->team2_id])
            ->unique()
            ->reject(fn (int $id): bool => isset($userByTeam[$id]))
            ->values()
            ->all();
        $opponentUserByTeam = $opponentTeamIds === []
            ? []
            : Team::query()->whereIn('id', $opponentTeamIds)->whereNotNull('user_id')->pluck('user_id', 'id')->map(fn ($id): int => (int) $id)->all();
        $anyUserByTeam = $userByTeam + $opponentUserByTeam;

        foreach ($sets as $set) {
            foreach ([[(int) $set->team1_id, (int) $set->team2_id, $set->team1_score, $set->team2_score], [(int) $set->team2_id, (int) $set->team1_id, $set->team2_score, $set->team1_score]] as [$teamId, $opponentTeamId, $gamesFor, $gamesAgainst]) {
                if (! isset($records[$teamId])) {
                    continue;
                }

                $won = (int) $set->winner_id === $teamId;
                $records[$teamId][$won ? 'set_wins' : 'set_losses']++;
                $records[$teamId]['game_wins'] += (int) $gamesFor;
                $records[$teamId]['game_losses'] += (int) $gamesAgainst;

                $userId = $userByTeam[$teamId];
                $opponentUserId = $anyUserByTeam[$opponentTeamId] ?? null;
                if ($opponentUserId !== null && $opponentUserId !== $userId) {
                    $headToHead[$userId][$opponentUserId] ??= ['wins' => 0, 'losses' => 0];
                    $headToHead[$userId][$opponentUserId][$won ? 'wins' : 'losses']++;
                }
            }
        }

        /** @var array<int, array<int, array{games: int, kills: int, faints: int}>> $usage */
        $usage = [];

        SetGameResult::query()
            ->where(fn ($query) => $query->whereIn('p1_team_id', $teamIds)->orWhereIn('p2_team_id', $teamIds))
            ->get(['p1_team_id', 'p2_team_id', 'p1_pokemon', 'p2_pokemon', 'p1_knockouts', 'p2_knockouts', 'p1_deaths', 'p2_deaths'])
            ->each(function (SetGameResult $result) use (&$records, &$usage, $userByTeam): void {
                foreach (['p1', 'p2'] as $side) {
                    $teamId = (int) $result->{"{$side}_team_id"};
                    if (! isset($records[$teamId])) {
                        continue;
                    }

                    $knockouts = $result->{"{$side}_knockouts"} ?? [];
                    $deaths = $result->{"{$side}_deaths"} ?? [];
                    $records[$teamId]['kills'] += count($knockouts);
                    $records[$teamId]['faints'] += count($deaths);

                    $userId = $userByTeam[$teamId];
                    foreach ($result->{"{$side}_pokemon"} ?? [] as $dexId) {
                        $usage[$userId][(int) $dexId] ??= ['games' => 0, 'kills' => 0, 'faints' => 0];
                        $usage[$userId][(int) $dexId]['games']++;
                    }
                    foreach ($knockouts as $dexId) {
                        $usage[$userId][(int) $dexId] ??= ['games' => 0, 'kills' => 0, 'faints' => 0];
                        $usage[$userId][(int) $dexId]['kills']++;
                    }
                    foreach ($deaths as $dexId) {
                        $usage[$userId][(int) $dexId] ??= ['games' => 0, 'kills' => 0, 'faints' => 0];
                        $usage[$userId][(int) $dexId]['faints']++;
                    }
                }
            });

        return [
            'teams' => $teams,
            'leagues' => $leagues,
            'team_records' => $records,
            'head_to_head' => $headToHead,
            'pokemon_usage' => $usage,
        ];
    }
}
