<?php

namespace App\Modules\League\Services;

use App\Enums\Playoffs\PlayoffStatus;
use App\Kernel\Contracts\LeagueHealthOperations;
use App\Modules\Draft\Models\Draft;
use App\Modules\Draft\Models\DraftConfig;
use App\Modules\Draft\Models\DraftPick;
use App\Modules\League\Enums\LeagueStagingStatus;
use App\Modules\League\Enums\LeagueStatus;
use App\Modules\League\Models\League;
use App\Modules\Matches\Enums\ScheduleRequestStatus;
use App\Modules\Matches\Models\MatchConfig;
use App\Modules\Matches\Models\MatchScheduleRequest;
use App\Modules\Matches\Models\Set;
use App\Modules\Playoffs\Services\PlayoffBracketService;
use App\Modules\Trade\Models\Trade;
use Illuminate\Support\Carbon;

class LeagueHealthService implements LeagueHealthOperations
{
    public const STALE_REQUEST_HOURS = 48;

    public const STALLED_DRAFT_HOURS = 24;

    public const PAUSED_DRAFT_HOURS = 12;

    public const TRADE_DEADLINE_WARNING_DAYS = 3;

    private const ACTIVE_STATUSES = [
        LeagueStatus::Registration,
        LeagueStatus::Staging,
        LeagueStatus::RegularSeason,
        LeagueStatus::Playoffs,
    ];

    public function __construct(
        private PlayoffBracketService $playoffBracketService,
    ) {}

    public function activeLeagueIds(): array
    {
        return League::query()
            ->whereIn('status', array_map(fn (LeagueStatus $status): int => $status->value, self::ACTIVE_STATUSES))
            ->orderBy('id')
            ->pluck('id')
            ->map(fn ($id): int => (int) $id)
            ->all();
    }

    public function attentionItems(int $leagueId): array
    {
        $league = League::query()->findOrFail($leagueId);

        if (! in_array($league->status, self::ACTIVE_STATUSES, true)) {
            return [];
        }

        $items = array_values(array_filter([
            $this->playoffsReadyToClose($league),
            $this->overdueMatches($league),
            $this->seasonStartBlocked($league),
            $this->missingSeasonStartDate($league),
            $this->missingMatchConfig($league),
            $this->pausedDraft($league),
            $this->stalledDraft($league),
            $this->missingDiscordWebhook($league),
            $this->staleScheduleRequests($league),
            $this->stalePendingTrades($league),
            $this->tradeDeadlineSoon($league),
        ]));

        usort($items, fn (array $a, array $b): int => ($a['severity'] === 'warning' ? 0 : 1) <=> ($b['severity'] === 'warning' ? 0 : 1));

        return $items;
    }

    /**
     * @return array{key: string, severity: 'warning'|'info', message: string, count: int, action: array{label: string, href: string}|null}
     */
    private function item(string $key, string $severity, string $message, int $count = 1, ?string $actionLabel = null, ?string $actionHref = null): array
    {
        return [
            'key' => $key,
            'severity' => $severity,
            'message' => $message,
            'count' => $count,
            'action' => $actionLabel !== null && $actionHref !== null ? ['label' => $actionLabel, 'href' => $actionHref] : null,
        ];
    }

    private function playoffsReadyToClose(League $league): ?array
    {
        if ($league->status !== LeagueStatus::Playoffs) {
            return null;
        }

        $playoff = $league->playoff;
        if ($playoff === null || $playoff->status !== PlayoffStatus::Active || ! $this->playoffBracketService->canClosePlayoffs($playoff)) {
            return null;
        }

        return $this->item('playoffs_ready_to_close', 'warning', 'Every playoff match is reported. Close the playoffs to crown the champion.', 1, 'Open playoffs', route('leagues.admin.playoffs', ['league' => $league->id]));
    }

    private function overdueMatches(League $league): ?array
    {
        if ($league->status !== LeagueStatus::RegularSeason) {
            return null;
        }

        $count = Set::query()
            ->where('league_id', $league->id)
            ->where('status', 1)
            ->where('is_bye', false)
            ->whereNotNull('overdue_at')
            ->count();

        if ($count === 0) {
            return null;
        }

        return $this->item('overdue_matches', 'warning', "{$count} ".($count === 1 ? 'match is' : 'matches are').' overdue. Award a forfeit or extend the deadline.', $count, 'Review overdue matches', route('leagues.admin.overdue-matches', ['league' => $league->id]));
    }

    private function seasonStartBlocked(League $league): ?array
    {
        if ($league->status !== LeagueStatus::Staging || $league->set_start_date === null) {
            return null;
        }

        if (Carbon::parse($league->set_start_date)->startOfDay()->isFuture()) {
            return null;
        }

        return $this->item('season_start_blocked', 'warning', 'The season start date has passed, but the regular season can\'t start until the draft is complete.', 1, 'Open draft settings', route('leagues.admin.draft', ['league' => $league->id]));
    }

    private function missingSeasonStartDate(League $league): ?array
    {
        if ($league->status !== LeagueStatus::Staging || $league->set_start_date !== null || ! $this->draftIsComplete($league)) {
            return null;
        }

        return $this->item('missing_season_start', 'warning', 'The draft is done but there is no season start date, so the regular season won\'t start on its own.', 1, 'Open match config', route('leagues.admin.match-config', ['league' => $league->id]));
    }

    private function missingMatchConfig(League $league): ?array
    {
        if (! in_array($league->status, [LeagueStatus::Staging, LeagueStatus::RegularSeason], true)) {
            return null;
        }

        if (MatchConfig::query()->where('league_id', $league->id)->exists()) {
            return null;
        }

        return $this->item('missing_match_config', 'warning', 'No match config yet. Set the pools and match frequency before the season starts.', 1, 'Open match config', route('leagues.admin.match-config', ['league' => $league->id]));
    }

    private function pausedDraft(League $league): ?array
    {
        $draft = $this->activeDraft($league);
        if ($draft === null || $draft->paused_at === null || $draft->paused_at->gt(now()->subHours(self::PAUSED_DRAFT_HOURS))) {
            return null;
        }

        $hours = (int) $draft->paused_at->diffInHours(now());

        return $this->item('draft_paused', 'warning', "The draft has been paused for {$hours} hours.", 1, 'Open draft', route('leagues.admin.draft', ['league' => $league->id]));
    }

    private function stalledDraft(League $league): ?array
    {
        $draft = $this->activeDraft($league);
        if ($draft === null || $draft->paused_at !== null) {
            return null;
        }

        $timerEnabled = (bool) DraftConfig::query()->where('league_id', $league->id)->value('pick_timer_enabled');
        if ($timerEnabled) {
            return null;
        }

        $lastActivity = DraftPick::query()->where('draft_id', $draft->id)->max('created_at') ?? $draft->created_at;
        if ($lastActivity === null || Carbon::parse($lastActivity)->gt(now()->subHours(self::STALLED_DRAFT_HOURS))) {
            return null;
        }

        $hours = (int) Carbon::parse($lastActivity)->diffInHours(now());

        return $this->item('draft_stalled', 'warning', "No draft pick in {$hours} hours and the pick timer is off. Remind or skip the current picker.", 1, 'Open draft', route('leagues.draft', ['league' => $league->id]));
    }

    private function missingDiscordWebhook(League $league): ?array
    {
        if (filled($league->discord_webhook_url)) {
            return null;
        }

        return $this->item('missing_discord_webhook', 'info', 'No Discord webhook, so reminders, results and overdue digests are not posted anywhere.', 1, 'Add webhook', route('leagues.admin.discord', ['league' => $league->id]));
    }

    private function staleScheduleRequests(League $league): ?array
    {
        $count = MatchScheduleRequest::query()
            ->where('status', ScheduleRequestStatus::Pending->value)
            ->where('created_at', '<', now()->subHours(self::STALE_REQUEST_HOURS))
            ->whereHas('set', fn ($query) => $query->where('league_id', $league->id)->where('status', 1))
            ->count();

        if ($count === 0) {
            return null;
        }

        return $this->item('stale_schedule_requests', 'info', "{$count} match schedule ".($count === 1 ? 'request has' : 'requests have').' gone unanswered for over '.self::STALE_REQUEST_HOURS.' hours.', $count, 'View matches', route('leagues.matches', ['league' => $league->id]));
    }

    private function stalePendingTrades(League $league): ?array
    {
        $count = Trade::query()
            ->where('league_id', $league->id)
            ->where('status', 'pending')
            ->where('created_at', '<', now()->subHours(self::STALE_REQUEST_HOURS))
            ->count();

        if ($count === 0) {
            return null;
        }

        return $this->item('stale_trades', 'info', "{$count} ".($count === 1 ? 'trade has' : 'trades have').' been pending for over '.self::STALE_REQUEST_HOURS.' hours.', $count, 'View trades', route('leagues.trades', ['league' => $league->id]));
    }

    private function tradeDeadlineSoon(League $league): ?array
    {
        if ($league->trade_deadline_at === null) {
            return null;
        }

        $deadline = Carbon::parse($league->trade_deadline_at);
        if ($deadline->isPast() || $deadline->gt(now()->addDays(self::TRADE_DEADLINE_WARNING_DAYS))) {
            return null;
        }

        return $this->item('trade_deadline_soon', 'info', 'The trade deadline is '.$deadline->diffForHumans().'.', 1);
    }

    private function activeDraft(League $league): ?Draft
    {
        if ($league->status !== LeagueStatus::Staging) {
            return null;
        }

        return Draft::query()
            ->where('league_id', $league->id)
            ->whereIn('status', [1, 2])
            ->latest('id')
            ->first();
    }

    private function draftIsComplete(League $league): bool
    {
        if ($league->staging_sub_status === LeagueStagingStatus::FreeTradeWindow) {
            return true;
        }

        return Draft::query()->where('league_id', $league->id)->where('status', 0)->exists();
    }
}
