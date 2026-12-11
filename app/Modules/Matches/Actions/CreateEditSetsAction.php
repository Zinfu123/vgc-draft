<?php

namespace App\Modules\Matches\Actions;

use App\Events\SetUpdatedEvent;
use App\Modules\League\Enums\LeagueStatus;
use App\Modules\League\Models\League;
use App\Modules\Matches\Models\MatchConfig;
use App\Modules\Matches\Models\Pool;
use App\Modules\Matches\Models\Set;
use App\Modules\Matches\Models\SetGameResult;
use App\Modules\Matches\Services\PoolSetStandingsAdjuster;
use App\Modules\Playoffs\Models\PlayoffMatch;
use App\Modules\Playoffs\Services\PlayoffBracketService;
use App\Modules\Pokepaste\Actions\ImportSetTeamsFromShowdownReplayAction;
use App\Modules\Pokepaste\Services\EnforceTeamMatchPokepasteChecker;
use App\Modules\Teams\Models\Team;
use App\Notifications\MatchResultNotification;
use App\Notifications\MatchResultReportedNotification;
use Illuminate\Support\Facades\Auth;

class CreateEditSetsAction
{
    public function __construct(
        private PoolSetStandingsAdjuster $poolSetStandingsAdjuster,
    ) {}

    public function __invoke($data)
    {
        if ($data['command'] == 'create') {
            $league = League::with('matchConfig')->find($data['league_id']);
            $roundCount = $league?->matchConfig?->round_count;
            $pools = Pool::where('league_id', $data['league_id'])->where('status', 1)->get();
            foreach ($pools as $pool) {
                $teams = Team::query()->where('pool_id', $pool->id)->whereNull('dropped_at')->orderBy('seed', 'asc')->get();
                $oddCheck = $teams->count() % 2 !== 0;
                if ($oddCheck === true) {
                    $teams->push(null);
                }
                $schedule = $this->scheduleSets($teams, $roundCount ?? null);
                $schedule = $this->cleanSchedule($schedule);
                foreach ($schedule as $round => $matchups) {
                    foreach ($matchups as $matchup) {
                        $set = Set::create([
                            'league_id' => $data['league_id'],
                            'pool_id' => $pool->id,
                            'round' => $round + 1,
                            'team1_id' => $matchup['team1']->id,
                            'team2_id' => $matchup['team2']->id,
                            'status' => 1,
                        ]);
                        $set->save();
                    }
                }
            }
        } elseif ($data['command'] == 'update') {
            $setid = $data['set_id'];
            $set = Set::where('id', $setid)->first();
            if (! $set) {
                return;
            }
            if ($set->status == 0) {
                return;
            }
            if ($set->team2_id === null) {
                return false;
            } else {
                $setLeague = League::query()->find($set->league_id);
                if ($setLeague !== null && ! in_array($setLeague->status, [LeagueStatus::RegularSeason, LeagueStatus::Playoffs], true)) {
                    return false;
                }
                $leagueForPaste = League::with('matchConfig')->find($set->league_id);
                $user = Auth::user();
                $isLeagueAdmin = $leagueForPaste !== null
                    && $user !== null
                    && $user->can('admin', $leagueForPaste);
                $submitterTeam = $user === null ? null : Team::query()
                    ->where('user_id', $user->id)
                    ->where('league_id', $set->league_id)
                    ->whereIn('id', [$set->team1_id, $set->team2_id])
                    ->first();
                $isSetParticipant = $submitterTeam !== null;
                $canBypassRequirements = $isLeagueAdmin && ! $isSetParticipant;
                if (! $canBypassRequirements && $leagueForPaste?->matchConfig?->require_team_match_pokepaste_before_results === true) {
                    if (! app(EnforceTeamMatchPokepasteChecker::class)->poolSetBothSidesHaveData($set)) {
                        return false;
                    }
                }

                $team1Score = (int) $data['team1_score'];
                $team2Score = (int) $data['team2_score'];
                $this->applyPokepasteUrlsFromSubmitter($data, $set);

                // A coach's hand-entered score waits for the opponent, unless it confirms the opponent's report.
                $isFinal = ($data['final'] ?? false) === true || ! $isSetParticipant;
                $confirmsOpponentReport = $isSetParticipant
                    && $set->hasPendingReport()
                    && (int) $set->reported_by_team_id !== (int) $submitterTeam->id
                    && (int) $set->reported_team1_score === $team1Score
                    && (int) $set->reported_team2_score === $team2Score;

                if (! $isFinal && ! $confirmsOpponentReport) {
                    $this->recordReport($set, $submitterTeam, $team1Score, $team2Score);

                    return true;
                }

                $winner = $this->CalculateWinner($data);
                $this->completeSet($set, $team1Score, $team2Score, (int) $winner);

                return true;
            }
        } elseif ($data['command'] == 'forfeit') {
            $set = Set::query()->find($data['set_id']);
            if (! $set || (int) $set->status === 0 || $set->is_bye || $set->team2_id === null) {
                return false;
            }

            $winnerId = (int) $data['winner_team_id'];
            if (! in_array($winnerId, [(int) $set->team1_id, (int) $set->team2_id], true)) {
                return false;
            }

            $loserId = $winnerId === (int) $set->team1_id ? (int) $set->team2_id : (int) $set->team1_id;
            $sweep = MatchConfig::winsNeededFor(MatchConfig::bestOfForLeague((int) $set->league_id));
            $set->team1_score = $winnerId === (int) $set->team1_id ? $sweep : 0;
            $set->team2_score = $winnerId === (int) $set->team2_id ? $sweep : 0;
            $set->forfeit_team_id = $loserId;
            $this->completeSet($set, (int) $set->team1_score, (int) $set->team2_score, $winnerId);

            return true;
        } elseif ($data['command'] == 'reopen') {
            $set = Set::where('id', $data['set_id'])->first();
            if (! $set) {
                return false;
            }
            if ($set->status !== 0) {
                return false;
            }

            if ($set->isPlayoff()) {
                return $this->reopenPlayoffSet($set);
            }

            if ($set->is_bye) {
                if ($set->team1_id === null) {
                    return false;
                }
                $this->poolSetStandingsAdjuster->revertByeStandings($set);
            } else {
                $team1 = Team::where('id', $set->team1_id)->first();
                $team2 = Team::where('id', $set->team2_id)->first();
                if (! $team1 || ! $team2) {
                    return false;
                }
                $this->poolSetStandingsAdjuster->revertCompletedMatchStandings($set);
            }

            $set->status = 1;
            $set->winner_id = null;
            $set->team1_score = null;
            $set->team2_score = null;
            $set->forfeit_team_id = null;
            $set->is_bye = false;
            $this->clearReport($set);
            $set->save();
            SetUpdatedEvent::dispatch(['set_id' => $set->id, 'status' => $set->status]);

            return true;
        } elseif ($data['command'] == 'updatePokepaste') {
            $set = Set::where('id', $data['set_id'])->first();
            if (! $set) {
                return false;
            }
            $this->applyPokepasteUrlsFromSubmitter($data, $set);
            $set->save();

            return true;
        } elseif ($data['command'] == 'updateReplays') {
            $set = Set::where('id', $data['set_id'])->first();
            if (! $set) {
                return false;
            }

            $set->replay1 = ! empty($data['replay1']) ? $data['replay1'] : null;
            $set->replay2 = ! empty($data['replay2']) ? $data['replay2'] : null;
            $set->replay3 = ! empty($data['replay3']) ? $data['replay3'] : null;
            $set->save();

            $hasReplays = $set->replay1 || $set->replay2 || $set->replay3;

            $warnings = array_values(app(ParseSetGameResultsFromReplaysAction::class)->parseWithWarnings($set));

            $set->refresh();
            if ($hasReplays && (int) $set->status === 1 && $set->team2_id !== null) {
                $importError = $this->importRosterFromReplaysWhenPasteMissing($set);
                if ($importError !== null) {
                    $warnings[] = $importError;
                }

                $this->completeFromReplayResults($set);
            }

            return ['warnings' => $warnings];
        }
    }

    /**
     * Fill the match pastes with species from the first readable replay when either side has no paste yet,
     * so leagues that require pastes don't block a result the replays already prove.
     */
    protected function importRosterFromReplaysWhenPasteMissing(Set $set): ?string
    {
        if (app(EnforceTeamMatchPokepasteChecker::class)->poolSetBothSidesHaveData($set)) {
            return null;
        }

        $firstGame = SetGameResult::query()
            ->where('set_id', $set->id)
            ->orderBy('game_number')
            ->first();

        if ($firstGame === null || $firstGame->p1_team_id === null) {
            return null;
        }

        $errors = app(ImportSetTeamsFromShowdownReplayAction::class)
            ->import($set, (int) $firstGame->game_number, (int) $firstGame->p1_team_id);

        if ($errors === null) {
            return null;
        }

        $pastesRequired = League::with('matchConfig')->find($set->league_id)?->matchConfig?->require_team_match_pokepaste_before_results === true;
        if (! $pastesRequired) {
            return null;
        }

        $message = collect($errors)->flatten()->filter()->implode(' ');

        return 'Team sheets could not be filled from the replay: '.$message;
    }

    /**
     * Complete an open set when its parsed replays show one team reaching the league's wins needed.
     *
     * Returns true when the set was completed.
     */
    public function completeFromReplayResults(Set $set): bool
    {
        $set->refresh();
        if ((int) $set->status !== 1 || $set->team2_id === null) {
            return false;
        }

        $winsNeeded = MatchConfig::winsNeededFor(MatchConfig::bestOfForLeague((int) $set->league_id));
        $team1Wins = 0;
        $team2Wins = 0;
        $games = SetGameResult::query()
            ->where('set_id', $set->id)
            ->orderBy('game_number')
            ->get();

        foreach ($games as $game) {
            if ((int) $game->winner_team_id === (int) $set->team1_id) {
                $team1Wins++;
            } elseif ((int) $game->winner_team_id === (int) $set->team2_id) {
                $team2Wins++;
            }

            if ($team1Wins >= $winsNeeded || $team2Wins >= $winsNeeded) {
                break;
            }
        }

        if ($team1Wins < $winsNeeded && $team2Wins < $winsNeeded) {
            return false;
        }

        return $this->__invoke([
            'command' => 'update',
            'set_id' => $set->id,
            'team1_id' => $set->team1_id,
            'team2_id' => $set->team2_id,
            'team1_score' => min($team1Wins, $winsNeeded),
            'team2_score' => min($team2Wins, $winsNeeded),
            'final' => true,
        ]) === true;
    }

    /**
     * Complete a set with the score one coach reported, once the opponent has had their chance to confirm it.
     */
    public function confirmReportedResult(Set $set): bool
    {
        $set->refresh();
        if ((int) $set->status !== 1 || $set->team2_id === null || ! $set->hasPendingReport()) {
            return false;
        }

        $team1Score = (int) $set->reported_team1_score;
        $team2Score = (int) $set->reported_team2_score;
        $winner = $team1Score > $team2Score ? (int) $set->team1_id : (int) $set->team2_id;
        $this->completeSet($set, $team1Score, $team2Score, $winner);

        return true;
    }

    /**
     * Hold a coach's score until the opponent confirms it, and ping the opponent.
     */
    protected function recordReport(Set $set, Team $reporter, int $team1Score, int $team2Score): void
    {
        $set->reported_by_team_id = $reporter->id;
        $set->reported_team1_score = $team1Score;
        $set->reported_team2_score = $team2Score;
        $set->reported_at = now();
        $set->save();

        SetUpdatedEvent::dispatch(['set_id' => $set->id, 'status' => $set->status]);

        $league = League::find($set->league_id);
        $opponentTeamId = (int) $reporter->id === (int) $set->team1_id ? $set->team2_id : $set->team1_id;
        $opponent = Team::query()->with('user')->find($opponentTeamId);
        if ($league !== null && $opponent !== null) {
            $set->load(['team1', 'team2']);
            $league->notify(new MatchResultReportedNotification($set, $reporter, $opponent));
        }
    }

    /**
     * Playoff sets don't touch regular-season standings: the result moves the winner along the bracket instead.
     */
    protected function advancePlayoffBracket(Set $set, int $team1Score, int $team2Score): void
    {
        SetUpdatedEvent::dispatch(['set_id' => $set->id, 'status' => $set->status]);

        $match = PlayoffMatch::query()->find($set->playoff_match_id);
        if ($match !== null && $match->winner_team_id === null) {
            app(PlayoffBracketService::class)->recordResult($match, $team1Score, $team2Score, enforcePastes: false);
        }

        $league = League::find($set->league_id);
        $set->load(['team1', 'team2']);
        $league?->notify(new MatchResultNotification($set));
    }

    /**
     * Reopening a playoff set rolls the bracket back; the bracket sync then reopens this set.
     */
    protected function reopenPlayoffSet(Set $set): bool
    {
        $match = PlayoffMatch::query()->find($set->playoff_match_id);
        if ($match === null) {
            return false;
        }

        app(PlayoffBracketService::class)->rollbackMatch($match);

        return true;
    }

    protected function clearReport(Set $set): void
    {
        $set->reported_by_team_id = null;
        $set->reported_team1_score = null;
        $set->reported_team2_score = null;
        $set->reported_at = null;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    protected function applyPokepasteUrlsFromSubmitter(array $data, Set $set): void
    {
        $userId = Auth::id();
        if ($userId === null) {
            return;
        }

        $submitter = Team::query()
            ->where('user_id', $userId)
            ->where('league_id', $set->league_id)
            ->first();

        if ($submitter === null) {
            return;
        }

        if ($submitter->id === $set->team1_id && array_key_exists('team1_pokepaste', $data)) {
            $set->team1_pokepaste = ! empty($data['team1_pokepaste']) ? $data['team1_pokepaste'] : null;
        }

        if ($submitter->id === $set->team2_id && array_key_exists('team2_pokepaste', $data)) {
            $set->team2_pokepaste = ! empty($data['team2_pokepaste']) ? $data['team2_pokepaste'] : null;
        }
    }

    /**
     * Save a finished set and apply its result to both teams' standings.
     */
    protected function completeSet(Set $set, int $team1Score, int $team2Score, int $winner): void
    {
        $team1points = $this->calculatePoints($team1Score, $team2Score);
        $team2points = $this->calculatePoints($team2Score, $team1Score);
        $set->team1_score = $team1Score;
        $set->team2_score = $team2Score;
        $set->winner_id = $winner;
        $set->status = 0;
        $this->clearReport($set);
        $set->save();

        if ($set->isPlayoff()) {
            $this->advancePlayoffBracket($set, $team1Score, $team2Score);

            return;
        }

        $team1 = Team::where('id', $set->team1_id)->first();
        $team1->victory_points += $team1points;
        $team2 = Team::where('id', $set->team2_id)->first();
        $team2->victory_points += $team2points;

        if ($winner == $set->team1_id) {
            $team1->set_wins += 1;
            $team2->set_losses += 1;
        } else {
            $team1->set_losses += 1;
            $team2->set_wins += 1;
        }

        $team1->game_wins += $team1Score;
        $team1->game_losses += $team2Score;
        $team2->game_wins += $team2Score;
        $team2->game_losses += $team1Score;

        $team1->save();
        $team2->save();
        SetUpdatedEvent::dispatch(['set_id' => $set->id, 'status' => $set->status]);

        $league = League::find($set->league_id);
        $set->load(['team1', 'team2']);
        $league->notify(new MatchResultNotification($set));
    }

    protected function CalculateWinner($data)
    {
        if ($data['team1_score'] > $data['team2_score']) {
            return $data['team1_id'];
        } else {
            return $data['team2_id'];
        }
    }

    protected function calculatePoints($playerscore, $opponentscore)
    {
        return MatchConfig::victoryPointsFor((int) $playerscore, (int) $opponentscore);
    }

    protected function scheduleSets($teams, $roundCount)
    {
        $teams = collect($teams);
        $teamsCount = $teams->count();
        $rounds = ($roundCount !== null && $roundCount !== 0) ? $roundCount : $teamsCount - 1;
        $matchesPerRound = floor($teamsCount / 2);
        for ($round = 1; $round <= $rounds; $round += 1) {
            $schedule[$round] = collect();
            $teams->each(function ($team, $index) use ($matchesPerRound, $round, $teams, $schedule) {
                if ($index >= $matchesPerRound) {
                    return;
                }
                $team1 = $team;
                $team2 = $teams[$index + $matchesPerRound];
                $matchup = $round % 2 === 0 ? collect(['round' => $round, 'team1' => $team1, 'team2' => $team2]) : collect(['round' => $round, 'team1' => $team2, 'team2' => $team1]);
                $schedule[$round]->push($matchup);
            });
            $teams = $this->rotate($teams);
        }

        return $schedule;
    }

    protected function cleanSchedule($schedule)
    {
        $schedule = collect($schedule)->transform(function ($rounds, $key) {
            return $rounds->filter(function ($round) {
                return ! is_null($round->get('team1')) && ! is_null($round->get('team2'));
            })->values();
        })->values();

        return $schedule;
    }

    protected function rotate($teams)
    {
        $teamsCount = $teams->count();
        if ($teamsCount <= 2) {
            return $teams;
        }
        $lastIndex = $teamsCount - 1;
        $factor = (int) ($teamsCount % 2 === 0 ? $teamsCount / 2 : ceil($teamsCount / 2));
        $topRightIndex = $factor - 1;
        $topRightItem = $teams[$topRightIndex];
        $bottomLeftIndex = $factor;
        $bottomLeftItem = $teams[$bottomLeftIndex];
        for ($i = $topRightIndex; $i > 0; $i -= 1) {
            $teams[$i] = $teams[$i - 1];
        }
        for ($i = $bottomLeftIndex; $i < $lastIndex; $i += 1) {
            $teams[$i] = $teams[$i + 1];
        }
        $teams[1] = $bottomLeftItem;
        $teams[$lastIndex] = $topRightItem;

        return $teams;
    }
}
