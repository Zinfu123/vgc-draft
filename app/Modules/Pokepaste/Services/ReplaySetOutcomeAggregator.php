<?php

namespace App\Modules\Pokepaste\Services;

use App\Modules\Matches\Models\MatchConfig;
use App\Modules\Matches\Models\Set;

class ReplaySetOutcomeAggregator
{
    public function __construct(
        private ShowdownReplayLogFetcher $logFetcher,
        private ShowdownReplayWinnerParser $winnerParser,
    ) {}

    /**
     * Counts game wins from each saved replay (in slot order) using |win| vs each coach's Showdown name.
     * Returns final scores once one side reaches the league's wins needed (best of 1 or 3); otherwise null.
     *
     * @return array{team1_score: int, team2_score: int}|null
     */
    public function aggregateScoresFromSetReplays(Set $set): ?array
    {
        $set->loadMissing(['team1.user', 'team2.user']);

        $u1 = ShowdownUsernameNormalizer::normalize($set->team1?->effectiveShowdownUsername());
        $u2 = ShowdownUsernameNormalizer::normalize($set->team2?->effectiveShowdownUsername());
        if ($u1 === null || $u2 === null) {
            return null;
        }

        $winsNeeded = MatchConfig::winsNeededFor(MatchConfig::bestOfForLeague((int) $set->league_id));
        $team1Wins = 0;
        $team2Wins = 0;

        foreach ([$set->replay1, $set->replay2, $set->replay3] as $url) {
            if (! is_string($url) || trim($url) === '') {
                continue;
            }

            try {
                $logUrl = ShowdownReplayLogUrl::resolveLogDownloadUrl($url);
                $logText = $this->logFetcher->fetch($logUrl);
            } catch (\Throwable) {
                return null;
            }

            $parsed = $this->winnerParser->parse($logText);
            if ($parsed['errors'] !== [] || $parsed['is_tie']) {
                return null;
            }

            $w = ShowdownUsernameNormalizer::normalize($parsed['winner']);
            if ($w === null) {
                return null;
            }

            if ($w === $u1) {
                $team1Wins++;
            } elseif ($w === $u2) {
                $team2Wins++;
            } else {
                return null;
            }

            if ($team1Wins >= $winsNeeded) {
                return ['team1_score' => $winsNeeded, 'team2_score' => min($team2Wins, $winsNeeded - 1)];
            }
            if ($team2Wins >= $winsNeeded) {
                return ['team1_score' => min($team1Wins, $winsNeeded - 1), 'team2_score' => $winsNeeded];
            }
        }

        return null;
    }
}
