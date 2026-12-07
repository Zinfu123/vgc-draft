<?php

namespace App\Kernel\Contracts;

interface CalendarOperations
{
    /**
     * Draft days, match week starts and scheduled matches for the user's leagues.
     *
     * @return array{draft_days: array<int, mixed>, match_week_starts: array<int, mixed>, scheduled_matches: array<int, mixed>}
     */
    public function eventsForUser(int $userId): array;
}
