<?php

namespace App\Modules\League\Services;

use App\Models\User;
use App\Modules\League\Models\League;
use App\Modules\League\Models\LeaguePokemon;
use App\Modules\Matches\Models\MatchConfig;
use App\Modules\Matches\Models\Set;
use App\Modules\Matches\Services\PoolSetStandingsAdjuster;
use App\Modules\Playoffs\Models\Playoff;
use App\Modules\Playoffs\Models\PlayoffMatch;
use App\Modules\Playoffs\Services\PlayoffBracketService;
use App\Modules\Teams\Models\Team;
use App\Modules\Trade\Models\Trade;
use App\Notifications\TeamWithdrawnNotification;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Withdraws a team from a league mid-season: unplayed sets become forfeit wins for the opponents, played sets either
 * stand or become forfeits (the commissioner's choice), the roster returns to free agency and playoff matches against
 * the team become walkovers. The coach stays linked so their career page still shows the season as dropped.
 */
class DropTeamFromLeagueService
{
    public const PLAYOFF_NONE = 'none';

    public const PLAYOFF_REMOVED_FROM_SEEDS = 'removed_from_seeds';

    public const PLAYOFF_WALKOVER = 'walkover';

    public function __construct(
        private PoolSetStandingsAdjuster $poolSetStandingsAdjuster,
        private PlayoffBracketService $playoffBracketService,
    ) {}

    /**
     * @return array{forfeited_unplayed: int, forfeited_played: int, kept_played: int, pokemon_released: int, trades_cancelled: int, playoff: string}
     */
    public function __invoke(
        Team $team,
        bool $forfeitPlayedSets = false,
        ?int $actorUserId = null,
        ?string $reason = null,
        bool $notifyDiscord = true,
    ): array {
        $summary = [
            'forfeited_unplayed' => 0,
            'forfeited_played' => 0,
            'kept_played' => 0,
            'pokemon_released' => 0,
            'trades_cancelled' => 0,
            'playoff' => self::PLAYOFF_NONE,
        ];

        if ($team->dropped_at !== null) {
            return $summary;
        }

        $originalName = (string) $team->name;
        $coachName = $team->user?->name;

        DB::transaction(function () use ($team, $forfeitPlayedSets, &$summary): void {
            $teamId = (int) $team->id;
            $leagueId = (int) $team->league_id;

            $summary['trades_cancelled'] = Trade::query()
                ->where('league_id', $leagueId)
                ->where('status', 'pending')
                ->where(function ($query) use ($teamId): void {
                    $query->where('requesting_team_id', $teamId)->orWhere('target_team_id', $teamId);
                })
                ->update(['status' => 'cancelled']);

            $sweep = MatchConfig::winsNeededFor(MatchConfig::bestOfForLeague($leagueId));

            foreach ($this->regularSeasonSetsAgainstOpponents($leagueId, $teamId)->get() as $set) {
                $isPlayed = (int) $set->status === 0;

                if ($isPlayed && ! $forfeitPlayedSets) {
                    $summary['kept_played']++;

                    continue;
                }

                if ($isPlayed && $this->isAlreadyForfeitAgainst($set, $teamId, $sweep)) {
                    $summary['kept_played']++;

                    continue;
                }

                if ($isPlayed) {
                    $this->poolSetStandingsAdjuster->revertCompletedMatchStandings($set);
                    $summary['forfeited_played']++;
                } else {
                    $summary['forfeited_unplayed']++;
                }

                $this->recordForfeitAgainst($set, $teamId, $sweep);
            }

            $summary['pokemon_released'] = LeaguePokemon::query()
                ->where('league_id', $leagueId)
                ->where('drafted_by', $teamId)
                ->update(['drafted_by' => null, 'is_drafted' => false]);

            $team->dropped_at = now();
            if (! str_starts_with((string) $team->name, '[Withdrawn]')) {
                $team->name = '[Withdrawn] '.$team->name;
            }
            $team->save();

            $summary['playoff'] = $this->reconcilePlayoffsAfterDrop($team);
        });

        activity()
            ->performedOn($team)
            ->causedBy($actorUserId !== null ? User::query()->find($actorUserId) : null)
            ->withProperties([
                'league_id' => (int) $team->league_id,
                'coach_user_id' => $team->user_id,
                'played_sets' => $forfeitPlayedSets ? 'forfeit' : 'keep',
                'reason' => $reason,
                ...$summary,
            ])
            ->log('Team withdrawn from league');

        $league = League::query()->find($team->league_id);
        if ($notifyDiscord && $league !== null) {
            $league->notify(new TeamWithdrawnNotification(
                leagueName: (string) $league->name,
                teamName: $originalName,
                coachName: $coachName,
                forfeitCount: $summary['forfeited_unplayed'] + $summary['forfeited_played'],
                playedSetsKept: ! $forfeitPlayedSets,
                playoffWalkover: $summary['playoff'] === self::PLAYOFF_WALKOVER,
                url: route('leagues.standings', ['league' => $league->id]),
            ));
        }

        return $summary;
    }

    /**
     * What withdrawing each active team in the league would change, keyed by team id, for the commissioner's confirm step.
     *
     * @return array<int, array{unplayed_sets: int, played_sets: int, pokemon: int, pending_trades: int, in_playoff_bracket: bool}>
     */
    public function previewForLeague(int $leagueId): array
    {
        $teamIds = Team::query()->where('league_id', $leagueId)->notDropped()->pluck('id')->map(fn ($id): int => (int) $id);

        $preview = $teamIds->mapWithKeys(fn (int $id): array => [$id => [
            'unplayed_sets' => 0,
            'played_sets' => 0,
            'pokemon' => 0,
            'pending_trades' => 0,
            'in_playoff_bracket' => false,
        ]])->all();

        Set::query()
            ->regularSeason()
            ->where('league_id', $leagueId)
            ->where('is_bye', false)
            ->whereNotNull('team1_id')
            ->whereNotNull('team2_id')
            ->get(['team1_id', 'team2_id', 'status'])
            ->each(function (Set $set) use (&$preview): void {
                $key = (int) $set->status === 0 ? 'played_sets' : 'unplayed_sets';
                foreach ([(int) $set->team1_id, (int) $set->team2_id] as $id) {
                    if (isset($preview[$id])) {
                        $preview[$id][$key]++;
                    }
                }
            });

        LeaguePokemon::query()
            ->where('league_id', $leagueId)
            ->whereNotNull('drafted_by')
            ->selectRaw('drafted_by, count(*) as total')
            ->groupBy('drafted_by')
            ->get()
            ->each(function ($row) use (&$preview): void {
                $id = (int) $row->drafted_by;
                if (isset($preview[$id])) {
                    $preview[$id]['pokemon'] = (int) $row->total;
                }
            });

        Trade::query()
            ->where('league_id', $leagueId)
            ->where('status', 'pending')
            ->get(['requesting_team_id', 'target_team_id'])
            ->each(function (Trade $trade) use (&$preview): void {
                foreach (array_unique([(int) $trade->requesting_team_id, (int) $trade->target_team_id]) as $id) {
                    if (isset($preview[$id])) {
                        $preview[$id]['pending_trades']++;
                    }
                }
            });

        $playoff = Playoff::query()->where('league_id', $leagueId)->first();
        if ($playoff !== null) {
            PlayoffMatch::query()
                ->where('playoff_id', $playoff->id)
                ->get(['team1_id', 'team2_id'])
                ->each(function (PlayoffMatch $match) use (&$preview): void {
                    foreach ([(int) $match->team1_id, (int) $match->team2_id] as $id) {
                        if (isset($preview[$id])) {
                            $preview[$id]['in_playoff_bracket'] = true;
                        }
                    }
                });
        }

        return $preview;
    }

    /**
     * Regular-season sets between this team and a real opponent (byes are left alone).
     *
     * @return Builder<Set>
     */
    private function regularSeasonSetsAgainstOpponents(int $leagueId, int $teamId): Builder
    {
        return Set::query()
            ->regularSeason()
            ->where('league_id', $leagueId)
            ->where('is_bye', false)
            ->whereNotNull('team1_id')
            ->whereNotNull('team2_id')
            ->where(function ($query) use ($teamId): void {
                $query->where('team1_id', $teamId)->orWhere('team2_id', $teamId);
            });
    }

    private function isAlreadyForfeitAgainst(Set $set, int $droppedTeamId, int $sweep): bool
    {
        $opponentId = (int) $set->team1_id === $droppedTeamId ? (int) $set->team2_id : (int) $set->team1_id;
        $opponentScore = (int) $set->team1_id === $opponentId ? (int) $set->team1_score : (int) $set->team2_score;
        $droppedScore = (int) $set->team1_id === $droppedTeamId ? (int) $set->team1_score : (int) $set->team2_score;

        return (int) $set->winner_id === $opponentId && $opponentScore === $sweep && $droppedScore === 0;
    }

    /**
     * Complete the set as a clean sweep for the opponent and credit their standings. No per-set Discord post: the
     * withdrawal announcement covers all of them.
     */
    private function recordForfeitAgainst(Set $set, int $droppedTeamId, int $sweep): void
    {
        $droppedIsTeam1 = (int) $set->team1_id === $droppedTeamId;

        $set->team1_score = $droppedIsTeam1 ? 0 : $sweep;
        $set->team2_score = $droppedIsTeam1 ? $sweep : 0;
        $set->winner_id = $droppedIsTeam1 ? $set->team2_id : $set->team1_id;
        $set->forfeit_team_id = $droppedTeamId;
        $set->status = 0;
        $set->reported_by_team_id = null;
        $set->reported_team1_score = null;
        $set->reported_team2_score = null;
        $set->reported_at = null;
        $set->save();

        $this->poolSetStandingsAdjuster->applyCompletedMatchStandings($set);
    }

    /**
     * Before a bracket exists, take the team out of the seed list. Once it exists, leave the seeds alone (they decide
     * who plays whom) and hand the team's opponents walkovers instead of resetting the bracket.
     */
    private function reconcilePlayoffsAfterDrop(Team $team): string
    {
        $playoff = Playoff::query()->where('league_id', $team->league_id)->first();
        if ($playoff === null) {
            return self::PLAYOFF_NONE;
        }

        $bracketExists = PlayoffMatch::query()->where('playoff_id', $playoff->id)->exists();

        if (! $bracketExists) {
            $seeds = array_map('intval', $playoff->seed_order ?? []);
            if (! in_array((int) $team->id, $seeds, true)) {
                return self::PLAYOFF_NONE;
            }

            $playoff->seed_order = array_values(array_filter($seeds, fn (int $id): bool => $id !== (int) $team->id));
            $playoff->save();

            return self::PLAYOFF_REMOVED_FROM_SEEDS;
        }

        $inBracket = PlayoffMatch::query()
            ->where('playoff_id', $playoff->id)
            ->where(function ($query) use ($team): void {
                $query->where('team1_id', $team->id)->orWhere('team2_id', $team->id);
            })
            ->exists();

        $this->playoffBracketService->awardWalkoversForWithdrawnTeams($playoff);

        return $inBracket ? self::PLAYOFF_WALKOVER : self::PLAYOFF_NONE;
    }
}
