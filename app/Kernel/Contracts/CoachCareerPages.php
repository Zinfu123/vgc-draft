<?php

namespace App\Kernel\Contracts;

interface CoachCareerPages
{
    /**
     * Career leaderboard rows for every coach who has played in a league.
     *
     * @return array<string, mixed>
     */
    public function indexPageProps(): array;

    /**
     * One coach's career page; null when the user has never coached a team.
     *
     * @return array<string, mixed>|null
     */
    public function showPageProps(int $userId): ?array;
}
