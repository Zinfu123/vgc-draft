<?php

namespace App\Modules\Playoffs\Services;

use App\Events\SetUpdatedEvent;
use App\Modules\Matches\Models\Pool;
use App\Modules\Matches\Models\Set;
use App\Modules\Playoffs\Models\Playoff;
use App\Modules\Playoffs\Models\PlayoffMatch;

/**
 * Keeps one set per playoff match so coaches can report playoff matches on the normal match page.
 *
 * The bracket (playoff_matches) stays the source of truth for who plays whom and who advanced;
 * the linked set mirrors it and carries replays, chat, scheduling and the reported score.
 */
class PlayoffMatchSetSync
{
    public function syncPlayoff(Playoff $playoff): void
    {
        $matches = PlayoffMatch::query()->where('playoff_id', $playoff->id)->get();

        foreach ($matches as $match) {
            $this->syncMatch($match, $playoff);
        }
    }

    public function syncMatch(PlayoffMatch $match, ?Playoff $playoff = null): void
    {
        $playoff ??= $match->playoff;
        if ($playoff === null) {
            return;
        }

        $set = Set::query()->where('playoff_match_id', $match->id)->first();

        if ($match->team1_id === null || $match->team2_id === null) {
            if ($set !== null && (int) $set->status === 1) {
                $set->delete();
            }

            return;
        }

        if ($set === null) {
            $poolId = Pool::query()->where('league_id', $playoff->league_id)->orderBy('id')->value('id');
            if ($poolId === null) {
                return;
            }

            $set = new Set([
                'league_id' => $playoff->league_id,
                'pool_id' => $poolId,
                'playoff_match_id' => $match->id,
                'status' => 1,
            ]);
        }

        $teamsChanged = (int) $set->team1_id !== (int) $match->team1_id || (int) $set->team2_id !== (int) $match->team2_id;
        $set->round = (int) $match->round_index + 1;
        $set->team1_id = $match->team1_id;
        $set->team2_id = $match->team2_id;

        if ($teamsChanged) {
            $this->clearReport($set);
        }

        if ($match->winner_team_id !== null) {
            $set->team1_score = $match->team1_score;
            $set->team2_score = $match->team2_score;
            $set->winner_id = $match->winner_team_id;
            $set->status = 0;
            $this->clearReport($set);
        } elseif ((int) $set->status === 0) {
            $set->team1_score = null;
            $set->team2_score = null;
            $set->winner_id = null;
            $set->status = 1;
        }

        $statusChanged = $set->exists && $set->isDirty('status');
        $set->save();

        if ($statusChanged) {
            SetUpdatedEvent::dispatch(['set_id' => $set->id, 'status' => $set->status]);
        }
    }

    /**
     * Name of the playoff stage, e.g. "Finals" or "Playoffs round 1".
     */
    public function stageLabel(PlayoffMatch $match): string
    {
        if ($match->is_bronze) {
            return 'Bronze match';
        }

        $finalRound = (int) PlayoffMatch::query()
            ->where('playoff_id', $match->playoff_id)
            ->where('is_bronze', false)
            ->max('round_index');

        return match ($finalRound - (int) $match->round_index) {
            0 => 'Finals',
            1 => 'Semifinals',
            2 => 'Quarterfinals',
            default => 'Playoffs round '.((int) $match->round_index + 1),
        };
    }

    private function clearReport(Set $set): void
    {
        $set->reported_by_team_id = null;
        $set->reported_team1_score = null;
        $set->reported_team2_score = null;
        $set->reported_at = null;
    }
}
