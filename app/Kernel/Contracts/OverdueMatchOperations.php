<?php

namespace App\Kernel\Contracts;

interface OverdueMatchOperations
{
    /**
     * Flag unplayed regular-season sets that are past their deadline plus the
     * league's grace period, and send each league one Discord digest.
     *
     * @return array<int, int> newly flagged set count keyed by league id
     */
    public function flagOverdueSets(): array;

    /**
     * @return array<string, mixed>
     */
    public function adminPageProps(int $leagueId, int $userId): array;

    /** @return array{errors?: array<string, string>} */
    public function awardForfeit(int $leagueId, int $setId, int $winnerTeamId): array;

    /** @return array{errors?: array<string, string>} */
    public function extendDeadline(int $leagueId, int $setId, int $days): array;

    /** @return array{errors?: array<string, string>} */
    public function updateGraceDays(int $leagueId, int $graceDays): array;
}
