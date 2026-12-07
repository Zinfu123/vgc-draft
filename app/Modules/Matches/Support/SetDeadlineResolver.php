<?php

namespace App\Modules\Matches\Support;

use App\Modules\League\Models\League;
use App\Modules\Matches\Models\MatchConfig;
use App\Modules\Matches\Models\Set;
use Carbon\CarbonImmutable;

/**
 * Works out when a regular-season set is due, using the same round calendar as
 * the unplayed-match reminders: a round ends the day before the next round starts.
 */
class SetDeadlineResolver
{
    public const TIMEZONE = 'America/New_York';

    public const DEFAULT_GRACE_DAYS = 2;

    public function deadlineFor(Set $set, League $league, ?MatchConfig $matchConfig, ?int $finalRound = null): ?CarbonImmutable
    {
        if ($set->deadline_at !== null) {
            return CarbonImmutable::instance($set->deadline_at);
        }

        if ($league->set_start_date === null) {
            return null;
        }

        $round = max(1, (int) $set->round);
        $frequencyType = (int) ($matchConfig?->frequency_type ?? 2);
        $isFinalRound = $finalRound !== null && $round >= $finalRound;

        if ($league->set_end_date !== null && ($isFinalRound || $frequencyType === 3)) {
            return CarbonImmutable::parse($league->set_end_date, self::TIMEZONE)->endOfDay();
        }

        if ($frequencyType === 3) {
            return null;
        }

        $start = CarbonImmutable::parse($league->set_start_date, self::TIMEZONE)->startOfDay();

        return $this->roundStart($start, $round + 1, $frequencyType, (int) ($matchConfig?->frequency_value ?? 1))
            ->subDay()
            ->endOfDay();
    }

    public function graceDays(?MatchConfig $matchConfig): int
    {
        return max(0, (int) ($matchConfig?->overdue_grace_days ?? self::DEFAULT_GRACE_DAYS));
    }

    private function roundStart(CarbonImmutable $start, int $round, int $frequencyType, int $frequencyValue): CarbonImmutable
    {
        $offset = $round - 1;

        return match ($frequencyType) {
            1 => $start->addDays($offset),
            4 => $start->addDays($offset * max(1, $frequencyValue)),
            default => $start->addWeeks($offset),
        };
    }
}
