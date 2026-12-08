<?php

namespace App\Modules\Matches\Services;

use App\Kernel\Contracts\OverdueMatchOperations;
use App\Models\User;
use App\Modules\League\Actions\LeagueDetailLayoutDataAction;
use App\Modules\League\Enums\LeagueStatus;
use App\Modules\League\Models\League;
use App\Modules\Matches\Actions\CreateEditSetsAction;
use App\Modules\Matches\Models\MatchConfig;
use App\Modules\Matches\Models\Set;
use App\Modules\Matches\Support\SetDeadlineResolver;
use App\Notifications\OverdueMatchesDigestNotification;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

class OverdueMatchService implements OverdueMatchOperations
{
    public function __construct(
        private SetDeadlineResolver $deadlineResolver,
        private CreateEditSetsAction $createEditSetsAction,
        private LeagueDetailLayoutDataAction $leagueDetailLayoutDataAction,
    ) {}

    public function flagOverdueSets(): array
    {
        $now = CarbonImmutable::now(SetDeadlineResolver::TIMEZONE);
        $flaggedByLeague = [];

        $leagues = League::query()
            ->where('status', LeagueStatus::RegularSeason->value)
            ->with('matchConfig')
            ->get();

        foreach ($leagues as $league) {
            $graceDays = $this->deadlineResolver->graceDays($league->matchConfig);

            $newlyOverdue = $this->unplayedSetsWithDeadlines($league)
                ->filter(fn (array $row): bool => $row['set']->overdue_at === null
                    && $row['deadline'] !== null
                    && $row['deadline']->addDays($graceDays)->lt($now))
                ->values();

            if ($newlyOverdue->isEmpty()) {
                continue;
            }

            Set::query()
                ->whereIn('id', $newlyOverdue->map(fn (array $row): int => $row['set']->id)->all())
                ->update(['overdue_at' => $now->utc()]);

            $league->notify(new OverdueMatchesDigestNotification(
                $newlyOverdue,
                $this->adminDiscordIds($league),
                route('leagues.admin.overdue-matches', ['league' => $league->id]),
            ));

            $flaggedByLeague[$league->id] = $newlyOverdue->count();
        }

        return $flaggedByLeague;
    }

    public function adminPageProps(int $leagueId, int $userId): array
    {
        $league = $this->leagueForAdmin($leagueId, $userId);
        $league->loadMissing('matchConfig');
        $now = CarbonImmutable::now(SetDeadlineResolver::TIMEZONE);
        $graceDays = $this->deadlineResolver->graceDays($league->matchConfig);

        $lateSets = $this->unplayedSetsWithDeadlines($league)
            ->filter(fn (array $row): bool => $row['set']->overdue_at !== null
                || ($row['deadline'] !== null && $row['deadline']->lt($now)))
            ->map(function (array $row) use ($graceDays): array {
                /** @var Set $set */
                $set = $row['set'];

                return [
                    'id' => $set->id,
                    'round' => (int) $set->round,
                    'deadline_at' => $row['deadline']?->toIso8601String(),
                    'forfeit_eligible_at' => $row['deadline']?->addDays($graceDays)->toIso8601String(),
                    'overdue_at' => $set->overdue_at?->toIso8601String(),
                    'has_extension' => $set->deadline_at !== null,
                    'team1' => ['id' => $set->team1_id, 'name' => $set->team1?->name, 'coach' => $set->team1?->user?->name],
                    'team2' => ['id' => $set->team2_id, 'name' => $set->team2?->name, 'coach' => $set->team2?->user?->name],
                ];
            })
            ->values()
            ->all();

        return [
            ...($this->leagueDetailLayoutDataAction)($league),
            'lateSets' => $lateSets,
            'graceDays' => $graceDays,
            'automationActive' => $league->status === LeagueStatus::RegularSeason,
        ];
    }

    public function awardForfeit(int $leagueId, int $setId, int $winnerTeamId): array
    {
        $set = $this->unplayedSetInLeague($leagueId, $setId);
        if ($set === null) {
            return ['errors' => ['set_id' => 'That match is not an unplayed match in this league.']];
        }

        $recorded = ($this->createEditSetsAction)([
            'command' => 'forfeit',
            'set_id' => $set->id,
            'winner_team_id' => $winnerTeamId,
        ]);

        if ($recorded !== true) {
            return ['errors' => ['winner_team_id' => 'The winner must be one of the two teams in this match.']];
        }

        return [];
    }

    public function extendDeadline(int $leagueId, int $setId, int $days): array
    {
        $set = $this->unplayedSetInLeague($leagueId, $setId);
        if ($set === null) {
            return ['errors' => ['set_id' => 'That match is not an unplayed match in this league.']];
        }

        $league = League::query()->with('matchConfig')->findOrFail($leagueId);
        $currentDeadline = $this->deadlineResolver->deadlineFor($set, $league, $league->matchConfig, $this->finalRound($league));
        $now = CarbonImmutable::now(SetDeadlineResolver::TIMEZONE);
        $base = $currentDeadline !== null && $currentDeadline->gt($now) ? $currentDeadline : $now;

        $set->deadline_at = $base->addDays($days)->endOfDay();
        $set->overdue_at = null;
        $set->save();

        return [];
    }

    public function updateGraceDays(int $leagueId, int $graceDays): array
    {
        $matchConfig = MatchConfig::query()->where('league_id', $leagueId)->first();
        if ($matchConfig === null) {
            return ['errors' => ['grace_days' => 'Set up the match config for this league first.']];
        }

        $matchConfig->overdue_grace_days = $graceDays;
        $matchConfig->save();

        return [];
    }

    /**
     * @return Collection<int, array{set: Set, deadline: CarbonImmutable|null}>
     */
    private function unplayedSetsWithDeadlines(League $league): Collection
    {
        $finalRound = $this->finalRound($league);

        return Set::query()
            ->regularSeason()
            ->where('league_id', $league->id)
            ->where('status', 1)
            ->where('is_bye', false)
            ->whereNotNull('team2_id')
            ->whereNull('reported_at')
            ->with(['team1', 'team2'])
            ->orderBy('round')
            ->orderBy('id')
            ->get()
            ->map(fn (Set $set): array => [
                'set' => $set,
                'deadline' => $this->deadlineResolver->deadlineFor($set, $league, $league->matchConfig, $finalRound),
            ]);
    }

    private function finalRound(League $league): ?int
    {
        $max = Set::query()->where('league_id', $league->id)->max('round');

        return $max === null ? null : (int) $max;
    }

    private function unplayedSetInLeague(int $leagueId, int $setId): ?Set
    {
        return Set::query()
            ->regularSeason()
            ->where('league_id', $leagueId)
            ->where('id', $setId)
            ->where('status', 1)
            ->where('is_bye', false)
            ->first();
    }

    /**
     * @return list<string>
     */
    private function adminDiscordIds(League $league): array
    {
        $adminUserIds = $league->teams()
            ->whereNull('dropped_at')
            ->where('admin_flag', 1)
            ->pluck('user_id')
            ->push($league->league_owner)
            ->filter()
            ->unique();

        return User::query()
            ->whereIn('id', $adminUserIds)
            ->whereNotNull('discord_id')
            ->pluck('discord_id')
            ->map(fn ($id): string => (string) $id)
            ->values()
            ->all();
    }

    private function leagueForAdmin(int $leagueId, int $userId): League
    {
        $league = League::query()->findOrFail($leagueId);
        $user = User::query()->findOrFail($userId);
        abort_unless($user->can('admin', $league), 403);

        return $league;
    }
}
