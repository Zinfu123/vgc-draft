<?php

namespace App\Actions;

use App\Models\User;
use App\Modules\Matches\Enums\ScheduleRequestStatus;
use App\Modules\Matches\Models\Set;
use App\Modules\Teams\Models\Team;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;

/**
 * Builds the notification bell data shared on every page.
 *
 * This runs on every request, so each notification type is one query: a window count
 * gives the total alongside the latest rows, and joins replace eager loads.
 */
class GetNotificationDataAction
{
    private const ITEMS_PER_TYPE = 10;

    private const MAX_ITEMS = 15;

    /**
     * @return array{
     *     unread_messages: int,
     *     pending_trades: int,
     *     pending_schedules: int,
     *     items: array<int, array{id: int, type: string, title: string, body: string, href: string, created_at: string}>
     * }
     */
    public function __invoke(User $user): array
    {
        $userTeamIds = Team::query()
            ->where('user_id', $user->id)
            ->pluck('id');

        if ($userTeamIds->isEmpty()) {
            return [
                'unread_messages' => 0,
                'pending_trades' => 0,
                'pending_schedules' => 0,
                'items' => [],
            ];
        }

        $messages = $this->unreadMessages($user->id, $userTeamIds);
        $trades = $this->pendingTrades($userTeamIds);
        $schedules = $this->pendingSchedules($user->id, $userTeamIds);

        return [
            'unread_messages' => $this->totalCount($messages),
            'pending_trades' => $this->totalCount($trades),
            'pending_schedules' => $this->totalCount($schedules),
            'items' => $messages->map(fn (object $row): array => [
                'id' => (int) $row->id,
                'type' => 'message',
                'title' => $row->author_name ?? 'Unknown',
                'body' => (string) $row->body,
                'href' => route('sets.show', ['set_id' => $row->set_id]),
                'created_at' => $this->isoDate($row->created_at),
            ])
                ->merge($trades->map(fn (object $row): array => [
                    'id' => (int) $row->id,
                    'type' => 'trade',
                    'title' => 'Trade offer from '.($row->requesting_team_name ?? 'Unknown'),
                    'body' => 'Pending trade offer — click to review.',
                    'href' => route('leagues.team', ['league' => $row->league_id]),
                    'created_at' => $this->isoDate($row->created_at),
                ]))
                ->merge($schedules->map(fn (object $row): array => [
                    'id' => (int) $row->id,
                    'type' => 'schedule',
                    'title' => ($row->proposer_name ?? 'Someone').' proposed a match time',
                    'body' => $row->proposed_at !== null
                        ? Date::parse($row->proposed_at)->toDayDateTimeString()
                        : 'See match for details.',
                    'href' => route('sets.show', ['set_id' => $row->set_id]),
                    'created_at' => $this->isoDate($row->created_at),
                ]))
                ->sortByDesc('created_at')
                ->take(self::MAX_ITEMS)
                ->values()
                ->all(),
        ];
    }

    /**
     * @param  Collection<int, int>  $userTeamIds
     * @return Collection<int, object>
     */
    private function unreadMessages(int $userId, Collection $userTeamIds): Collection
    {
        return DB::table('match_messages')
            ->leftJoin('users', 'users.id', '=', 'match_messages.user_id')
            ->where('match_messages.is_read', false)
            ->where('match_messages.user_id', '!=', $userId)
            ->whereIn('match_messages.set_id', $this->setIdsForTeams($userTeamIds))
            ->orderByDesc('match_messages.created_at')
            ->orderByDesc('match_messages.id')
            ->limit(self::ITEMS_PER_TYPE)
            ->get([
                'match_messages.id',
                'match_messages.set_id',
                'match_messages.body',
                'match_messages.created_at',
                'users.name as author_name',
                DB::raw('count(*) over () as total_count'),
            ]);
    }

    /**
     * @param  Collection<int, int>  $userTeamIds
     * @return Collection<int, object>
     */
    private function pendingTrades(Collection $userTeamIds): Collection
    {
        return DB::table('trades')
            ->leftJoin('teams as requesting_teams', 'requesting_teams.id', '=', 'trades.requesting_team_id')
            ->where('trades.status', 'pending')
            ->whereIn('trades.target_team_id', $userTeamIds)
            ->orderByDesc('trades.created_at')
            ->orderByDesc('trades.id')
            ->limit(self::ITEMS_PER_TYPE)
            ->get([
                'trades.id',
                'trades.league_id',
                'trades.created_at',
                'requesting_teams.name as requesting_team_name',
                DB::raw('count(*) over () as total_count'),
            ]);
    }

    /**
     * @param  Collection<int, int>  $userTeamIds
     * @return Collection<int, object>
     */
    private function pendingSchedules(int $userId, Collection $userTeamIds): Collection
    {
        return DB::table('match_schedule_requests')
            ->leftJoin('users', 'users.id', '=', 'match_schedule_requests.proposed_by_user_id')
            ->where('match_schedule_requests.status', ScheduleRequestStatus::Pending->value)
            ->where('match_schedule_requests.proposed_by_user_id', '!=', $userId)
            ->whereIn('match_schedule_requests.set_id', $this->setIdsForTeams($userTeamIds))
            ->orderByDesc('match_schedule_requests.created_at')
            ->orderByDesc('match_schedule_requests.id')
            ->limit(self::ITEMS_PER_TYPE)
            ->get([
                'match_schedule_requests.id',
                'match_schedule_requests.set_id',
                'match_schedule_requests.proposed_at',
                'match_schedule_requests.created_at',
                'users.name as proposer_name',
                DB::raw('count(*) over () as total_count'),
            ]);
    }

    /**
     * @param  Collection<int, int>  $userTeamIds
     * @return Builder<Set>
     */
    private function setIdsForTeams(Collection $userTeamIds): Builder
    {
        return Set::query()
            ->select('id')
            ->where(function (Builder $query) use ($userTeamIds): void {
                $query->whereIn('team1_id', $userTeamIds)
                    ->orWhereIn('team2_id', $userTeamIds);
            });
    }

    /**
     * @param  Collection<int, object>  $rows
     */
    private function totalCount(Collection $rows): int
    {
        return (int) ($rows->first()->total_count ?? 0);
    }

    private function isoDate(mixed $value): string
    {
        return $value !== null ? Date::parse($value)->toISOString() : '';
    }
}
