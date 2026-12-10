<?php

namespace App\Modules\League\Services;

use App\Kernel\Contracts\LeagueRulesOperations;
use App\Models\User;
use App\Modules\League\Actions\LeagueDetailLayoutDataAction;
use App\Modules\League\Models\League;
use App\Modules\League\Models\LeaguePokemon;
use App\Modules\League\Models\LeagueRuleSection;
use App\Modules\League\Models\LeagueRuleVersion;
use App\Modules\Matches\Models\MatchConfig;
use App\Modules\Pokedex\Services\RegulationRegistry;
use App\Notifications\LeagueRulesUpdatedNotification;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Builds a league's rules summary: sections generated from league settings, the commissioner's own
 * sections, and the published versions that record what changed between updates.
 */
class LeagueRulesService implements LeagueRulesOperations
{
    public const DISPLAY_TIMEZONE = 'America/New_York';

    /** @var array<string, string> */
    public const AUTO_SECTION_TITLES = [
        'draft' => 'Draft',
        'battle' => 'Battle format',
        'trading' => 'Trading',
        'timeline' => 'Timeline',
    ];

    public function __construct(
        private LeagueDetailLayoutDataAction $leagueDetailLayoutDataAction,
        private RegulationRegistry $regulations = new RegulationRegistry,
    ) {}

    public function rulesPageProps(int $leagueId): array
    {
        $league = League::query()->findOrFail($leagueId);
        $latest = $this->latestVersion($league);

        return [
            ...($this->leagueDetailLayoutDataAction)(League::query()->findOrFail($leagueId)),
            'section' => 'rules',
            'glance' => $this->glance($league),
            'ruleSections' => $this->sections($league),
            'history' => $this->history($league, 5),
            'rulesVersion' => $latest?->version,
            'rulesUpdatedAt' => $latest?->created_at?->toIso8601String(),
            'openSpots' => max(0, (int) $league->maximum_teams - $league->teams()->count()),
        ];
    }

    public function adminPageProps(int $leagueId, int $userId): array
    {
        $league = $this->leagueForAdmin($leagueId, $userId);
        $latest = $this->latestVersion($league);

        return [
            ...($this->leagueDetailLayoutDataAction)(League::query()->findOrFail($leagueId)),
            'section' => 'commissioner',
            'ruleSections' => $this->sections($league),
            'customSections' => $this->customSections($league)->map(fn (LeagueRuleSection $section): array => [
                'id' => $section->id,
                'title' => $section->title,
                'body' => $section->body,
                'attached_to' => $section->attached_to,
            ])->values()->all(),
            'autoSectionTitles' => self::AUTO_SECTION_TITLES,
            'pendingChanges' => $latest === null ? null : $this->pendingChanges($league),
            'history' => $this->history($league),
            'rulesVersion' => $latest?->version,
            'hasDiscordWebhook' => (bool) $league->discord_webhook_url,
            'acknowledgedCount' => $latest === null ? 0 : $league->teams()->whereNull('dropped_at')->where('rules_version_accepted', '>=', $latest->version)->count(),
            'teamCount' => $league->teams()->whereNull('dropped_at')->count(),
        ];
    }

    public function saveSection(int $leagueId, ?int $sectionId, array $data): void
    {
        $attachedTo = $data['attached_to'] ?? null;
        $attributes = [
            'attached_to' => $attachedTo,
            'title' => $attachedTo === null ? trim((string) ($data['title'] ?? '')) : null,
            'body' => trim($data['body']),
        ];

        if ($sectionId === null) {
            $position = (int) LeagueRuleSection::query()->where('league_id', $leagueId)->max('position') + 1;
            LeagueRuleSection::query()->create([...$attributes, 'league_id' => $leagueId, 'position' => $position]);

            return;
        }

        LeagueRuleSection::query()->where('league_id', $leagueId)->findOrFail($sectionId)->update($attributes);
    }

    public function deleteSection(int $leagueId, int $sectionId): void
    {
        LeagueRuleSection::query()->where('league_id', $leagueId)->findOrFail($sectionId)->delete();
    }

    public function moveSection(int $leagueId, int $sectionId, string $direction): void
    {
        DB::transaction(function () use ($leagueId, $sectionId, $direction): void {
            $ordered = LeagueRuleSection::query()
                ->where('league_id', $leagueId)
                ->orderBy('position')
                ->orderBy('id')
                ->lockForUpdate()
                ->get()
                ->values();

            $index = $ordered->search(fn (LeagueRuleSection $section): bool => $section->id === $sectionId);
            if ($index === false) {
                abort(404);
            }

            $swapWith = $direction === 'up' ? $index - 1 : $index + 1;
            if ($swapWith < 0 || $swapWith >= $ordered->count()) {
                return;
            }

            $items = $ordered->all();
            [$items[$index], $items[$swapWith]] = [$items[$swapWith], $items[$index]];

            foreach (array_values($items) as $position => $section) {
                if ($section->position !== $position) {
                    $section->position = $position;
                    $section->save();
                }
            }
        });
    }

    public function latestVersionNumber(int $leagueId): ?int
    {
        $version = LeagueRuleVersion::query()->where('league_id', $leagueId)->max('version');

        return $version === null ? null : (int) $version;
    }

    private function leagueForAdmin(int $leagueId, int $userId): League
    {
        $league = League::query()->findOrFail($leagueId);
        $user = User::query()->findOrFail($userId);
        abort_unless($user->can('admin', $league), 403);

        return $league;
    }

    /**
     * Every rule the app knows from league settings, keyed for comparing versions.
     *
     * @return array<string, array{section: string, label: string, value: string}>
     */
    public function facts(League $league): array
    {
        $league->loadMissing(['draftConfig', 'matchConfig', 'playoff']);
        $draftConfig = $league->draftConfig;
        $matchConfig = $league->matchConfig;
        $facts = [];

        $add = function (string $key, string $section, string $label, ?string $value) use (&$facts): void {
            if ($value !== null && $value !== '') {
                $facts[$key] = ['section' => $section, 'label' => $label, 'value' => $value];
            }
        };

        // Draft
        $add('draft.format', 'draft', 'Format', 'Snake draft: the order reverses every round');
        $add('draft.date', 'draft', 'Draft starts', $this->formatDateTime($draftConfig?->draft_start_at) ?? $this->formatDate($draftConfig?->draft_date));
        if ($draftConfig !== null) {
            $add('draft.points', 'draft', 'Budget', "{$draftConfig->draft_points} points per coach");
            $add('draft.picks', 'draft', 'Roster size', $this->rosterSize((int) $draftConfig->minimum_drafts, $draftConfig->maximum_drafts));
            $add('draft.bans', 'draft', 'Bans', $draftConfig->ban_enabled
                ? $this->plural((int) $draftConfig->bans_per_user, 'ban').' per coach before picks'
                    .((int) $draftConfig->minimum_cost_to_ban > 0 ? " (Pokémon costing {$draftConfig->minimum_cost_to_ban}+ only)" : '')
                : 'No bans');
            $add('draft.timer', 'draft', 'Pick timer', $draftConfig->pick_timer_enabled && $draftConfig->pick_timer_seconds
                ? $this->formatDuration((int) $draftConfig->pick_timer_seconds).' per pick'
                    .($draftConfig->quiet_hours_enabled && $draftConfig->quiet_hours_start && $draftConfig->quiet_hours_end
                        ? ", paused {$draftConfig->quiet_hours_start} to {$draftConfig->quiet_hours_end} ({$draftConfig->quiet_hours_timezone})"
                        : '')
                : null);
        }
        $add('draft.pool', 'draft', 'Pokémon pool', $this->poolSummary($league));

        // Battle format
        $add('battle.regulation', 'battle', 'Legal Pokémon', 'Only Pokémon legal in '.$this->regulations->label($league->regulationSlug()));
        $bestOf = (int) ($matchConfig?->best_of ?? MatchConfig::DEFAULT_BEST_OF);
        $add('battle.best_of', 'battle', 'Sets', $bestOf === 1 ? 'Best of 1' : "Best of {$bestOf}, first to ".MatchConfig::winsNeededFor($bestOf).' wins');
        $add('battle.replays', 'battle', 'Replays', $matchConfig?->require_replays_before_results ? 'A Showdown replay must be saved before a result is reported' : null);
        $add('battle.pastes', 'battle', 'Team sheets', $matchConfig?->require_team_match_pokepaste_before_results ? 'Both coaches submit the team they brought before a result is reported' : null);
        $add('battle.showdown', 'battle', 'Showdown account', $league->require_showdown_username ? 'Every coach needs a Pokémon Showdown username' : null);
        $add('battle.overdue', 'battle', 'Unplayed sets', $matchConfig?->overdue_grace_days !== null
            ? 'Sets still unplayed '.$this->plural((int) $matchConfig->overdue_grace_days, 'day').' after their deadline can be ruled a forfeit'
            : null);

        // Trading
        $add('trading.free_window', 'trading', 'Free trade window', (int) $league->free_trade_window_hours > 0
            ? 'The first '.$this->plural((int) $league->free_trade_window_hours, 'hour').' of the regular season, plus the time between the draft and the season start; these trades don\'t count toward the limit'
            : 'None');
        $add('trading.limit', 'trading', 'Trade limit', $this->plural((int) $league->trades_per_team, 'trade').' per coach; each Pokémon received uses one');
        $add('trading.deadline', 'trading', 'Trade deadline', $this->formatDateTime($league->trade_deadline_at) ?? 'None set');

        // Timeline
        $add('timeline.coaches', 'timeline', 'Coaches', 'Up to '.(int) $league->maximum_teams);
        $add('timeline.season_start', 'timeline', 'Regular season starts', $this->formatDate($league->set_start_date));
        $add('timeline.frequency', 'timeline', 'Match pace', match ((int) $league->set_frequency) {
            1 => 'One set a day',
            2 => 'Two sets a week',
            3 => 'One set a week',
            default => 'Set by the commissioner',
        });
        $add('timeline.rounds', 'timeline', 'Regular season length', $matchConfig?->enforce_round_count && $matchConfig->round_count
            ? $this->plural((int) $matchConfig->round_count, 'round')
            : null);
        $add('timeline.playoffs', 'timeline', 'Playoffs', $league->playoffs_enabled
            ? 'Top '.(int) ($league->playoff?->bracket_size ?? 4).', '.($league->playoff?->format?->value === 'double_elimination' ? 'double elimination' : 'single elimination')
            : 'No playoffs; the regular season decides the winner');

        return $facts;
    }

    /**
     * The summary as it renders: auto sections with any commissioner notes, then the commissioner's own sections.
     *
     * @return list<array{key: string, title: string, auto: bool, items: list<array{label: string, value: string}>, notes: list<array{id: int, body_html: string}>, body_html: string|null, id: int|null}>
     */
    public function sections(League $league): array
    {
        $facts = collect($this->facts($league));
        $custom = $this->customSections($league);
        $notes = $custom->whereNotNull('attached_to')->groupBy('attached_to');

        $sections = [];
        foreach (self::AUTO_SECTION_TITLES as $key => $title) {
            $sections[] = [
                'key' => $key,
                'title' => $title,
                'auto' => true,
                'items' => $facts->where('section', $key)->map(fn (array $fact): array => [
                    'label' => $fact['label'],
                    'value' => $fact['value'],
                ])->values()->all(),
                'notes' => ($notes->get($key) ?? collect())->map(fn (LeagueRuleSection $note): array => [
                    'id' => $note->id,
                    'body_html' => $this->renderMarkdown($note->body),
                ])->values()->all(),
                'body_html' => null,
                'id' => null,
            ];
        }

        foreach ($custom->whereNull('attached_to') as $section) {
            $sections[] = [
                'key' => 'custom-'.$section->id,
                'title' => (string) $section->title,
                'auto' => false,
                'items' => [],
                'notes' => [],
                'body_html' => $this->renderMarkdown($section->body),
                'id' => $section->id,
            ];
        }

        return $sections;
    }

    /**
     * @return Collection<int, LeagueRuleSection>
     */
    public function customSections(League $league): Collection
    {
        return LeagueRuleSection::query()
            ->where('league_id', $league->id)
            ->orderBy('position')
            ->orderBy('id')
            ->get();
    }

    /**
     * Headline numbers for someone deciding whether to join.
     *
     * @return list<array{label: string, value: string}>
     */
    public function glance(League $league): array
    {
        $facts = $this->facts($league);
        $value = fn (string $key): ?string => $facts[$key]['value'] ?? null;

        return array_values(array_filter([
            ['label' => 'Format', 'value' => Str::after((string) $value('battle.regulation'), 'Only Pokémon legal in ')],
            ['label' => 'Sets', 'value' => (string) $value('battle.best_of')],
            ['label' => 'Draft budget', 'value' => (string) $value('draft.points')],
            ['label' => 'Roster size', 'value' => (string) $value('draft.picks')],
            ['label' => 'Trades', 'value' => Str::before((string) $value('trading.limit'), ';')],
            ['label' => 'Match pace', 'value' => (string) $value('timeline.frequency')],
        ], fn (array $tile): bool => $tile['value'] !== ''));
    }

    /**
     * Everything a version records, so the next update can say what changed.
     *
     * @return array<string, array{label: string, value: string}>
     */
    public function snapshot(League $league): array
    {
        $snapshot = collect($this->facts($league))
            ->map(fn (array $fact): array => ['label' => $fact['label'], 'value' => $fact['value']])
            ->all();

        foreach ($this->customSections($league) as $section) {
            $snapshot['section.'.$section->id] = [
                'label' => $section->attached_to !== null
                    ? 'Note on '.(self::AUTO_SECTION_TITLES[$section->attached_to] ?? $section->attached_to)
                    : (string) $section->title,
                'value' => $section->body,
            ];
        }

        return $snapshot;
    }

    public function latestVersion(League $league): ?LeagueRuleVersion
    {
        return LeagueRuleVersion::query()->where('league_id', $league->id)->orderByDesc('version')->first();
    }

    /**
     * What differs between the last published version and the rules right now.
     *
     * @return list<string>
     */
    public function pendingChanges(League $league): array
    {
        $latest = $this->latestVersion($league);
        if ($latest === null) {
            return [];
        }

        return $this->diff($latest->snapshot, $this->snapshot($league));
    }

    /**
     * @param  array<string, array{label: string, value: string}>  $before
     * @param  array<string, array{label: string, value: string}>  $after
     * @return list<string>
     */
    public function diff(array $before, array $after): array
    {
        $changes = [];

        foreach ($after as $key => $entry) {
            $isSection = str_starts_with($key, 'section.');
            $old = $before[$key] ?? null;

            if ($old === null) {
                $changes[] = $isSection ? "Added {$entry['label']}" : "{$entry['label']}: {$entry['value']}";

                continue;
            }

            if ($old['value'] !== $entry['value'] || $old['label'] !== $entry['label']) {
                $changes[] = $isSection
                    ? ($old['label'] !== $entry['label'] ? "{$old['label']} renamed to {$entry['label']}" : "{$entry['label']} edited")
                    : "{$entry['label']}: {$old['value']} → {$entry['value']}";
            }
        }

        foreach ($before as $key => $entry) {
            if (! array_key_exists($key, $after)) {
                $changes[] = str_starts_with($key, 'section.') ? "Removed {$entry['label']}" : "{$entry['label']} removed";
            }
        }

        return $changes;
    }

    public function publish(int $leagueId, int $userId, ?string $note, bool $postToDiscord): int
    {
        $league = $this->leagueForAdmin($leagueId, $userId);

        return $this->publishVersion($league, User::query()->findOrFail($userId), $note, $postToDiscord)->version;
    }

    /**
     * Record the current rules as a new version and optionally post the changes to Discord.
     */
    public function publishVersion(League $league, User $publisher, ?string $note, bool $postToDiscord): LeagueRuleVersion
    {
        $version = DB::transaction(function () use ($league, $publisher, $note): LeagueRuleVersion {
            $latest = LeagueRuleVersion::query()
                ->where('league_id', $league->id)
                ->orderByDesc('version')
                ->lockForUpdate()
                ->first();

            $snapshot = $this->snapshot($league);
            $changes = $latest === null ? ['Rules published'] : $this->diff($latest->snapshot, $snapshot);

            return LeagueRuleVersion::query()->create([
                'league_id' => $league->id,
                'version' => ($latest?->version ?? 0) + 1,
                'snapshot' => $snapshot,
                'changes' => $changes,
                'note' => $note !== null && trim($note) !== '' ? trim($note) : null,
                'published_by' => $publisher->id,
            ]);
        });

        if ($postToDiscord && $league->discord_webhook_url) {
            $league->notify(new LeagueRulesUpdatedNotification($league, $version));
        }

        return $version;
    }

    /**
     * @return list<array{version: int, changes: list<string>, note: string|null, published_at: string|null}>
     */
    public function history(League $league, int $limit = 10): array
    {
        return LeagueRuleVersion::query()
            ->where('league_id', $league->id)
            ->orderByDesc('version')
            ->limit($limit)
            ->get()
            ->map(fn (LeagueRuleVersion $version): array => [
                'version' => $version->version,
                'changes' => array_values($version->changes ?? []),
                'note' => $version->note,
                'published_at' => $version->created_at?->toIso8601String(),
            ])
            ->all();
    }

    public function renderMarkdown(string $markdown): string
    {
        return Str::markdown($markdown, [
            'html_input' => 'escape',
            'allow_unsafe_links' => false,
            'max_nesting_level' => 10,
        ]);
    }

    private function rosterSize(int $minimum, ?int $maximum): string
    {
        if ($maximum !== null && $maximum === $minimum) {
            return "Exactly {$minimum} Pokémon";
        }

        if ($maximum !== null) {
            return "{$minimum} to {$maximum} Pokémon";
        }

        return $minimum > 0 ? "At least {$minimum} Pokémon" : 'No minimum';
    }

    private function poolSummary(League $league): ?string
    {
        $pool = LeaguePokemon::query()
            ->where('league_id', $league->id)
            ->selectRaw('count(*) as total, min(cost) as cheapest, max(cost) as priciest')
            ->first();

        $total = (int) ($pool?->total ?? 0);
        if ($total === 0) {
            return null;
        }

        return "{$total} Pokémon, costing {$pool->cheapest} to {$pool->priciest} points";
    }

    private function plural(int $count, string $word): string
    {
        return $count.' '.Str::plural($word, $count);
    }

    private function formatDuration(int $seconds): string
    {
        if ($seconds % 3600 === 0) {
            return $this->plural(intdiv($seconds, 3600), 'hour');
        }

        return $this->plural(intdiv($seconds, 60), 'minute');
    }

    private function formatDate(mixed $value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }

        $date = $value instanceof CarbonInterface ? $value : Carbon::parse((string) $value);

        return $date->format('D M j, Y');
    }

    private function formatDateTime(mixed $value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }

        $date = $value instanceof CarbonInterface ? $value->copy() : Carbon::parse((string) $value);

        return $date->setTimezone(self::DISPLAY_TIMEZONE)->format('D M j, Y g:i A').' ET';
    }
}
