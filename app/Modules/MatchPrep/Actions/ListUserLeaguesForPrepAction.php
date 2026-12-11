<?php

namespace App\Modules\MatchPrep\Actions;

use App\Modules\League\Enums\LeagueStatus;
use App\Modules\Teams\Models\Team;
use Illuminate\Support\Collection as SupportCollection;

class ListUserLeaguesForPrepAction
{
    /**
     * League statuses where match prep is most useful: drafting, regular season and playoffs.
     *
     * @var list<LeagueStatus>
     */
    public const ACTIVE_PREP_STATUSES = [
        LeagueStatus::Staging,
        LeagueStatus::RegularSeason,
        LeagueStatus::Playoffs,
    ];

    /**
     * Lists the user's non-cancelled leagues (non-dropped teams only), active leagues first, then the rest by name.
     *
     * @return list<array{id: int, name: string, status: int, team_id: int, is_active: bool}>
     */
    public function __invoke(int $userId): array
    {
        /** @var SupportCollection<int, Team> $teams */
        $teams = Team::query()
            ->where('user_id', $userId)
            ->notDropped()
            ->whereHas('league', fn ($q) => $q->where('status', '!=', LeagueStatus::Cancelled->value))
            ->with('league')
            ->get();

        return $teams
            ->filter(fn (Team $team) => $team->league !== null)
            ->unique('league_id')
            ->map(fn (Team $team) => [
                'id' => (int) $team->league_id,
                'name' => (string) $team->league->name,
                'status' => $team->league->status->value,
                'team_id' => (int) $team->id,
                'is_active' => in_array($team->league->status, self::ACTIVE_PREP_STATUSES, true),
            ])
            ->sortBy([
                fn (array $a, array $b) => $b['is_active'] <=> $a['is_active'],
                fn (array $a, array $b) => mb_strtolower($a['name']) <=> mb_strtolower($b['name']),
            ])
            ->values()
            ->all();
    }
}
