<?php

namespace App\Modules\League\Actions;

use App\Enums\Playoffs\PlayoffFormat;
use App\Enums\Playoffs\PlayoffStatus;
use App\Jobs\EnforceTradeDeadlineJob;
use App\Models\User;
use App\Modules\Draft\Models\DraftConfig;
use App\Modules\League\Enums\LeagueStatus;
use App\Modules\League\Models\League;
use App\Modules\Matches\Models\MatchConfig;
use App\Modules\Matches\Models\Pool;
use App\Modules\Playoffs\Models\Playoff;
use App\Modules\Playoffs\Services\PlayoffBracketService;
use App\Modules\Pokedex\Services\RegulationRegistry;
use App\Modules\Teams\Models\Team;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class CreateEditLeagueAction
{
    public function __construct(private RegulationRegistry $regulations = new RegulationRegistry) {}

    private function normalizeOptionalWebhookUrl(mixed $value): ?string
    {
        if (! is_string($value)) {
            return null;
        }

        $trimmed = trim($value);

        return $trimmed === '' ? null : $trimmed;
    }

    public function __invoke($data)
    {
        if ($data['command'] == 'create') {
            return $this->create($data);
        } elseif ($data['command'] == 'edit') {
            return $this->edit($data);
        }
    }

    public function create(Request $request)
    {
        $request->mergeIfMissing([
            'pokemon_generation' => (int) config('pokemon.default_league_generation'),
            'regulation' => (string) config('pokemon.default_league_regulation'),
        ]);

        $request->merge([
            'discord_webhook_url' => $this->normalizeOptionalWebhookUrl($request->input('discord_webhook_url')),
            'discord_replay_webhook_url' => $this->normalizeOptionalWebhookUrl($request->input('discord_replay_webhook_url')),
        ]);

        $request->validate([
            'name' => 'required|string|max:255',
            'draft_date' => 'required|date',
            'draft_start_at' => 'nullable|date',
            'set_start_date' => 'required|date',
            'set_frequency' => 'required|integer',
            'logo' => 'nullable|image|mimes:jpeg,png,jpg,gif,svg|max:2048',
            'draft_points' => 'required|integer',
            'minimum_drafts' => ['required', 'integer', 'min:0'],
            'maximum_drafts' => ['nullable', 'integer', 'min:1', 'gte:minimum_drafts'],
            'trades_per_team' => ['nullable', 'integer', 'min:0', 'max:99'],
            'best_of' => ['nullable', 'integer', Rule::in(MatchConfig::BEST_OF_OPTIONS)],
            'enforce_round_count' => 'required|boolean',
            'round_count' => 'required|integer',
            'ban_enabled' => 'boolean',
            'bans_per_user' => 'nullable|integer|min:1',
            'minimum_cost_to_ban' => 'nullable|integer|min:0',
            'pokemon_generation' => ['required', 'integer', 'min:1', 'max:99'],
            'regulation' => ['required', 'string', 'max:64'],
            'discord_webhook_url' => ['nullable', 'string', 'url', 'max:500'],
            'discord_replay_webhook_url' => ['nullable', 'string', 'url', 'max:500'],
            'playoff_format' => ['required', Rule::enum(PlayoffFormat::class)],
            'playoff_bracket_size' => ['required', 'integer', Rule::in(PlayoffBracketService::allowedBracketSizes())],
            'playoffs_enabled' => 'boolean',
            'free_trade_window_hours' => ['required', 'integer', 'min:0'],
            'trade_deadline_at' => ['nullable', 'date'],
            'require_showdown_username' => 'boolean',
            'owner_plays' => 'boolean',
            'maximum_teams' => ['nullable', 'integer', 'min:'.League::MIN_MAXIMUM_TEAMS, 'max:'.League::MAX_MAXIMUM_TEAMS],
        ]);

        $this->assertRegulationMatchesGeneration($request);
        if ($request->hasFile('logo')) {
            $logo = (new LeagueLogoUploadAction)->upload($request);
        } else {
            $logo = null;
        }
        $league = League::create([
            'name' => $request->name,
            'set_start_date' => $request->set_start_date,
            'set_frequency' => $request->set_frequency,
            'logo' => $logo,
            'discord_webhook_url' => $request->input('discord_webhook_url'),
            'discord_replay_webhook_url' => $request->input('discord_replay_webhook_url'),
            'league_owner' => Auth::user()->id,
            'pokemon_generation' => $request->integer('pokemon_generation'),
            'pokemon_game' => $this->regulations->gameFor($request->string('regulation')->toString()),
            'regulation' => $request->string('regulation')->toString(),
            'require_showdown_username' => $request->boolean('require_showdown_username'),
            'playoffs_enabled' => $request->boolean('playoffs_enabled', true),
            'free_trade_window_hours' => $request->integer('free_trade_window_hours', 24),
            'trades_per_team' => $request->filled('trades_per_team') ? $request->integer('trades_per_team') : 4,
            'trade_deadline_at' => $request->input('trade_deadline_at') ? Carbon::parse($request->input('trade_deadline_at')) : null,
            'maximum_teams' => $request->filled('maximum_teams') ? $request->integer('maximum_teams') : League::DEFAULT_MAXIMUM_TEAMS,
        ]);

        $this->scheduleTradeDeadlineJob($league);

        DraftConfig::create([
            'league_id' => $league->id,
            'draft_date' => $request->draft_date,
            'draft_start_at' => $request->input('draft_start_at') ?: null,
            'draft_points' => $request->draft_points,
            'minimum_drafts' => $request->integer('minimum_drafts'),
            'maximum_drafts' => $request->filled('maximum_drafts') ? $request->integer('maximum_drafts') : null,
            'ban_enabled' => $request->boolean('ban_enabled'),
            'bans_per_user' => $request->ban_enabled ? $request->bans_per_user : null,
            'minimum_cost_to_ban' => $request->ban_enabled ? $request->minimum_cost_to_ban : null,
        ]);

        $matchConfig = MatchConfig::updateOrCreate(
            ['league_id' => $league->id],
            [
                'enforce_round_count' => $request->boolean('enforce_round_count'),
                'round_count' => $request->enforce_round_count ? $request->round_count : null,
                'best_of' => $request->filled('best_of') ? $request->integer('best_of') : MatchConfig::DEFAULT_BEST_OF,
            ]
        );

        Pool::create([
            'match_config_id' => $matchConfig->id,
            'league_id' => $league->id,
            'name' => 'Pool 1',
        ]);

        Playoff::query()->create([
            'league_id' => $league->id,
            'format' => PlayoffFormat::from($request->string('playoff_format')->toString()),
            'bracket_size' => $request->integer('playoff_bracket_size'),
            'status' => PlayoffStatus::Draft,
            'seed_order' => null,
        ]);

        if (! $request->boolean('owner_plays', true)) {
            return $league;
        }

        $owner = Auth::user();
        $pool = Pool::query()->where('league_id', $league->id)->orderBy('id')->first();

        Team::query()->create([
            'name' => $this->defaultLeagueOwnerTeamName($owner),
            'league_id' => $league->id,
            'user_id' => $owner->id,
            'pick_position' => 1,
            'draft_points' => $request->integer('draft_points'),
            'trades' => $league->trades_per_team,
            'admin_flag' => 1,
            'pool_id' => $pool?->id,
        ]);

        return $league;
    }

    public function edit(Request $request)
    {
        $request->merge([
            'discord_webhook_url' => $this->normalizeOptionalWebhookUrl($request->input('discord_webhook_url')),
            'discord_replay_webhook_url' => $this->normalizeOptionalWebhookUrl($request->input('discord_replay_webhook_url')),
        ]);

        $request->validate([
            'name' => 'required|string|max:255',
            'draft_date' => 'required|date',
            'draft_start_at' => 'nullable|date',
            'set_start_date' => 'required|date',
            'set_frequency' => 'required|integer',
            'enforce_round_count' => 'required|boolean',
            'round_count' => 'required|integer',
            'draft_points' => 'required|integer',
            'minimum_drafts' => 'required|integer',
            'maximum_drafts' => ['nullable', 'integer', 'min:1', 'gte:minimum_drafts'],
            'trades_per_team' => ['nullable', 'integer', 'min:0', 'max:99'],
            'best_of' => ['nullable', 'integer', Rule::in(MatchConfig::BEST_OF_OPTIONS)],
            'logo' => 'nullable|image|mimes:jpeg,png,jpg,gif,svg|max:2048',
            'ban_enabled' => 'boolean',
            'bans_per_user' => 'nullable|integer|min:1',
            'minimum_cost_to_ban' => 'nullable|integer|min:0',
            'pokemon_generation' => ['required', 'integer', 'min:1', 'max:99'],
            'regulation' => ['required', 'string', 'max:64'],
            'discord_webhook_url' => ['nullable', 'string', 'url', 'max:500'],
            'discord_replay_webhook_url' => ['nullable', 'string', 'url', 'max:500'],
            'playoff_format' => ['required', Rule::enum(PlayoffFormat::class)],
            'playoff_bracket_size' => ['required', 'integer', Rule::in(PlayoffBracketService::allowedBracketSizes())],
            'playoffs_enabled' => 'boolean',
            'free_trade_window_hours' => ['required', 'integer', 'min:0'],
            'trade_deadline_at' => ['nullable', 'date'],
            'require_showdown_username' => 'boolean',
            'maximum_teams' => ['nullable', 'integer', 'min:'.League::MIN_MAXIMUM_TEAMS, 'max:'.League::MAX_MAXIMUM_TEAMS],
        ]);

        $this->assertRegulationMatchesGeneration($request);
        $league = League::query()->where('id', $request->integer('league_id'))->firstOrFail();
        $this->applyMaximumTeams($league, $request);
        if ($request->hasFile('logo')) {
            $oldlogo = $league->logo;
            if ($oldlogo !== null) {
                Storage::disk('s3-league-logos')->delete($oldlogo);
            }
            $logo = (new LeagueLogoUploadAction)->upload($request);
        }
        $league->name = $request->name;
        $league->set_start_date = $request->set_start_date;
        $league->set_frequency = $request->set_frequency;
        $league->logo = $logo ?? $league->logo;
        $league->pokemon_generation = $request->integer('pokemon_generation');
        $league->pokemon_game = $this->regulations->gameFor($request->string('regulation')->toString());
        $league->regulation = $request->string('regulation')->toString();
        $league->discord_webhook_url = $request->input('discord_webhook_url');
        $league->discord_replay_webhook_url = $request->input('discord_replay_webhook_url');
        $league->require_showdown_username = $request->boolean('require_showdown_username');
        $league->playoffs_enabled = $request->boolean('playoffs_enabled', true);
        $league->free_trade_window_hours = $request->integer('free_trade_window_hours', 24);
        $tradesPerTeamChange = 0;
        if ($request->filled('trades_per_team')) {
            $tradesPerTeamChange = $request->integer('trades_per_team') - (int) $league->trades_per_team;
            $league->trades_per_team = $request->integer('trades_per_team');
        }
        $league->trade_deadline_at = $request->input('trade_deadline_at') ? Carbon::parse($request->input('trade_deadline_at')) : null;
        $league->save();

        if ($tradesPerTeamChange !== 0) {
            $this->shiftRemainingTrades($league, $tradesPerTeamChange);
        }

        $this->scheduleTradeDeadlineJob($league);

        $league->draftConfig()->updateOrCreate(
            ['league_id' => $league->id],
            [
                'draft_date' => $request->draft_date,
                'draft_start_at' => $request->input('draft_start_at') ?: null,
                'draft_points' => $request->draft_points,
                'minimum_drafts' => $request->minimum_drafts,
                'maximum_drafts' => $request->filled('maximum_drafts') ? $request->integer('maximum_drafts') : null,
                'ban_enabled' => $request->boolean('ban_enabled'),
                'bans_per_user' => $request->ban_enabled ? $request->bans_per_user : null,
                'minimum_cost_to_ban' => $request->ban_enabled ? $request->minimum_cost_to_ban : null,
            ]
        );

        $league->matchConfig()->updateOrCreate(
            ['league_id' => $league->id],
            [
                'enforce_round_count' => $request->boolean('enforce_round_count'),
                'round_count' => $request->enforce_round_count ? $request->round_count : null,
                'best_of' => $request->filled('best_of') ? $request->integer('best_of') : ($league->matchConfig?->best_of ?? MatchConfig::DEFAULT_BEST_OF),
            ]
        );

        $playoff = Playoff::query()->where('league_id', $league->id)->first();
        $format = PlayoffFormat::from($request->string('playoff_format')->toString());
        $bracketSize = $request->integer('playoff_bracket_size');

        if ($playoff === null) {
            Playoff::query()->create([
                'league_id' => $league->id,
                'format' => $format,
                'bracket_size' => $bracketSize,
                'status' => PlayoffStatus::Draft,
                'seed_order' => null,
            ]);
        } elseif ($playoff->status === PlayoffStatus::Draft) {
            $playoff->format = $format;
            $playoff->bracket_size = $bracketSize;
            $playoff->save();
        }

        return $league;
    }

    /**
     * Max coaches can only change during Registration and never below the number of coaches already in.
     * Registration opens or closes to match the new cap.
     */
    private function applyMaximumTeams(League $league, Request $request): void
    {
        if (! $request->filled('maximum_teams')) {
            return;
        }

        $maximumTeams = $request->integer('maximum_teams');
        if ($maximumTeams === (int) $league->maximum_teams) {
            return;
        }

        if ($league->status !== LeagueStatus::Registration) {
            throw ValidationException::withMessages([
                'maximum_teams' => 'Max coaches can only be changed while the league is in registration.',
            ]);
        }

        $teamCount = Team::query()->where('league_id', $league->id)->count();
        if ($maximumTeams < $teamCount) {
            throw ValidationException::withMessages([
                'maximum_teams' => "{$teamCount} coaches have already joined, so max coaches can't be lower than {$teamCount}.",
            ]);
        }

        $league->maximum_teams = $maximumTeams;
        $league->open = $teamCount < $maximumTeams;
    }

    /**
     * Raising or lowering the league's trade limit moves every team's remaining trades by the same amount.
     */
    private function shiftRemainingTrades(League $league, int $change): void
    {
        Team::query()->where('league_id', $league->id)->each(function (Team $team) use ($change): void {
            $team->trades = max(0, (int) $team->trades + $change);
            $team->save();
        });
    }

    /**
     * Dispatch a delayed job to cancel pending trades at the deadline. The job
     * checks that the stored deadline still matches at runtime, so if the
     * deadline is updated a new job is dispatched and the old one self-skips.
     */
    private function scheduleTradeDeadlineJob(League $league): void
    {
        if ($league->trade_deadline_at === null || $league->trade_deadline_at->isPast()) {
            return;
        }

        EnforceTradeDeadlineJob::dispatch($league->id, $league->trade_deadline_at)
            ->delay($league->trade_deadline_at);
    }

    private function defaultLeagueOwnerTeamName(User $user): string
    {
        $label = trim($user->name);
        if ($label === '') {
            $label = 'Commissioner';
        }

        $suffix = '\'s Team';
        $maxBaseLength = max(0, 255 - Str::length($suffix));
        $base = Str::limit($label, $maxBaseLength, '');

        return $base.$suffix;
    }

    private function assertRegulationMatchesGeneration(Request $request): void
    {
        $slug = $request->string('regulation')->toString();
        if (! $this->regulations->isSelectable($slug)) {
            throw ValidationException::withMessages([
                'regulation' => ['This regulation is not available for league creation.'],
            ]);
        }

        if (! $this->regulations->isSelectable($slug, $request->integer('pokemon_generation'))) {
            throw ValidationException::withMessages([
                'regulation' => ['The selected regulation must match the generation.'],
            ]);
        }
    }
}
