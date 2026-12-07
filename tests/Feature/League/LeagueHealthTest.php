<?php

use App\Enums\Playoffs\PlayoffFormat;
use App\Enums\Playoffs\PlayoffStatus;
use App\Kernel\Contracts\LeagueHealthOperations;
use App\Models\User;
use App\Modules\Draft\Models\Draft;
use App\Modules\Draft\Models\DraftConfig;
use App\Modules\League\Enums\LeagueStatus;
use App\Modules\League\Models\League;
use App\Modules\Matches\Models\MatchConfig;
use App\Modules\Matches\Models\MatchScheduleRequest;
use App\Modules\Matches\Models\Pool;
use App\Modules\Matches\Models\Set;
use App\Modules\Playoffs\Models\Playoff;
use App\Modules\Playoffs\Models\PlayoffMatch;
use App\Modules\Teams\Models\Team;
use App\Modules\Trade\Models\Trade;
use Illuminate\Support\Carbon;
use Inertia\Testing\AssertableInertia;

uses(\Illuminate\Foundation\Testing\RefreshDatabase::class);

afterEach(function (): void {
    Carbon::setTestNow();
});

/**
 * @return array{owner: User, league: League, pool: Pool, team1: Team, team2: Team}
 */
function makeHealthLeague(LeagueStatus $status = LeagueStatus::RegularSeason, array $overrides = []): array
{
    $owner = User::factory()->create();

    $league = League::create(array_merge([
        'name' => 'Health League',
        'status' => $status->value,
        'league_owner' => $owner->id,
        'discord_webhook_url' => 'https://discord.com/api/webhooks/test/token',
        'set_start_date' => '2026-06-01',
    ], $overrides));

    $matchConfig = MatchConfig::create([
        'league_id' => $league->id,
        'number_of_pools' => 1,
        'frequency_type' => 2,
        'frequency_value' => 1,
        'status' => 1,
    ]);

    $pool = Pool::create(['league_id' => $league->id, 'match_config_id' => $matchConfig->id, 'status' => 1]);

    $makeTeam = fn (string $name, int $position, int $userId) => Team::create([
        'name' => $name,
        'league_id' => $league->id,
        'user_id' => $userId,
        'pool_id' => $pool->id,
        'pick_position' => $position,
        'draft_points' => 100,
        'victory_points' => 0,
        'set_wins' => 0,
        'set_losses' => 0,
        'game_wins' => 0,
        'game_losses' => 0,
    ]);

    $team1 = $makeTeam('Team Alpha', 1, $owner->id);
    $team2 = $makeTeam('Team Beta', 2, User::factory()->create()->id);

    return compact('owner', 'league', 'pool', 'team1', 'team2');
}

/**
 * @return list<string>
 */
function healthKeys(League $league): array
{
    return array_column(app(LeagueHealthOperations::class)->attentionItems($league->id), 'key');
}

it('reports nothing for a healthy league', function () {
    ['league' => $league] = makeHealthLeague();

    expect(healthKeys($league))->toBe([]);
});

it('reports nothing for completed leagues', function () {
    ['league' => $league] = makeHealthLeague(LeagueStatus::Completed, ['discord_webhook_url' => null]);

    expect(healthKeys($league))->toBe([]);
});

it('flags a missing discord webhook as info', function () {
    ['league' => $league] = makeHealthLeague(overrides: ['discord_webhook_url' => null]);

    $items = app(LeagueHealthOperations::class)->attentionItems($league->id);

    expect($items)->toHaveCount(1)
        ->and($items[0]['key'])->toBe('missing_discord_webhook')
        ->and($items[0]['severity'])->toBe('info');
});

it('flags overdue matches with a link to the overdue page', function () {
    ['league' => $league, 'pool' => $pool, 'team1' => $team1, 'team2' => $team2] = makeHealthLeague();
    Set::create([
        'league_id' => $league->id, 'pool_id' => $pool->id, 'round' => 1,
        'team1_id' => $team1->id, 'team2_id' => $team2->id, 'status' => 1, 'overdue_at' => now(),
    ]);

    $items = app(LeagueHealthOperations::class)->attentionItems($league->id);

    expect($items[0]['key'])->toBe('overdue_matches')
        ->and($items[0]['count'])->toBe(1)
        ->and($items[0]['action']['href'])->toBe(route('leagues.admin.overdue-matches', ['league' => $league->id]));
});

it('flags playoffs that are ready to close', function () {
    ['league' => $league, 'team1' => $team1, 'team2' => $team2] = makeHealthLeague(LeagueStatus::Playoffs);
    $playoff = Playoff::create([
        'league_id' => $league->id,
        'format' => PlayoffFormat::SingleElimination,
        'bracket_size' => 2,
        'status' => PlayoffStatus::Active,
    ]);
    PlayoffMatch::create([
        'playoff_id' => $playoff->id, 'slot' => 'r0-0', 'round_index' => 0, 'sort_order' => 0,
        'team1_id' => $team1->id, 'team2_id' => $team2->id, 'team1_score' => 2, 'team2_score' => 0, 'winner_team_id' => $team1->id,
        'is_bronze' => false, 'completed_at' => now(),
    ]);

    expect(healthKeys($league))->toContain('playoffs_ready_to_close');
});

it('flags a staging league whose start date passed but cannot start', function () {
    Carbon::setTestNow('2026-06-05 12:00:00');
    ['league' => $league] = makeHealthLeague(LeagueStatus::Staging);

    expect(healthKeys($league))->toContain('season_start_blocked');
});

it('flags a finished draft with no season start date', function () {
    ['league' => $league] = makeHealthLeague(LeagueStatus::Staging, ['set_start_date' => null]);
    Draft::create(['league_id' => $league->id, 'round_number' => 1, 'status' => 0]);

    expect(healthKeys($league))->toContain('missing_season_start');
});

it('flags a missing match config before the season', function () {
    ['league' => $league] = makeHealthLeague(LeagueStatus::Staging, ['set_start_date' => '2099-01-01']);
    Team::query()->where('league_id', $league->id)->update(['pool_id' => null]);
    Pool::query()->where('league_id', $league->id)->delete();
    MatchConfig::query()->where('league_id', $league->id)->delete();

    expect(healthKeys($league))->toContain('missing_match_config');
});

it('flags a long-paused draft', function () {
    ['league' => $league] = makeHealthLeague(LeagueStatus::Staging, ['set_start_date' => '2099-01-01']);
    Draft::create(['league_id' => $league->id, 'round_number' => 1, 'status' => 1, 'paused_at' => now()->subHours(20)]);

    expect(healthKeys($league))->toContain('draft_paused')->not->toContain('draft_stalled');
});

it('flags a stalled draft only when the pick timer is off', function (bool $timerEnabled, bool $expectStalled) {
    ['league' => $league] = makeHealthLeague(LeagueStatus::Staging, ['set_start_date' => '2099-01-01']);
    DraftConfig::create(['league_id' => $league->id, 'draft_points' => 80, 'minimum_drafts' => 0, 'pick_timer_enabled' => $timerEnabled]);
    $draft = Draft::create(['league_id' => $league->id, 'round_number' => 1, 'status' => 1]);
    $draft->forceFill(['created_at' => now()->subHours(30)])->save();

    expect(in_array('draft_stalled', healthKeys($league), true))->toBe($expectStalled);
})->with([
    'timer off' => [false, true],
    'timer on' => [true, false],
]);

it('flags stale schedule requests and pending trades', function () {
    ['league' => $league, 'pool' => $pool, 'team1' => $team1, 'team2' => $team2, 'owner' => $owner] = makeHealthLeague();
    $set = Set::create([
        'league_id' => $league->id, 'pool_id' => $pool->id, 'round' => 1,
        'team1_id' => $team1->id, 'team2_id' => $team2->id, 'status' => 1,
    ]);
    $request = MatchScheduleRequest::create(['set_id' => $set->id, 'proposed_by_user_id' => $owner->id, 'proposed_at' => now()->addDay(), 'status' => 'pending']);
    $request->forceFill(['created_at' => now()->subHours(60)])->save();
    $trade = Trade::create(['league_id' => $league->id, 'requesting_team_id' => $team1->id, 'target_team_id' => $team2->id, 'status' => 'pending']);
    $trade->forceFill(['created_at' => now()->subHours(60)])->save();

    expect(healthKeys($league))->toContain('stale_schedule_requests', 'stale_trades');
});

it('flags an upcoming trade deadline', function () {
    ['league' => $league] = makeHealthLeague(overrides: ['trade_deadline_at' => now()->addDay()]);

    expect(healthKeys($league))->toBe(['trade_deadline_soon']);
});

it('lists warnings before info items', function () {
    ['league' => $league, 'pool' => $pool, 'team1' => $team1, 'team2' => $team2] = makeHealthLeague(overrides: ['discord_webhook_url' => null]);
    Set::create([
        'league_id' => $league->id, 'pool_id' => $pool->id, 'round' => 1,
        'team1_id' => $team1->id, 'team2_id' => $team2->id, 'status' => 1, 'overdue_at' => now(),
    ]);

    expect(healthKeys($league))->toBe(['overdue_matches', 'missing_discord_webhook']);
});

it('shows attention items on the admin overview as a deferred prop', function () {
    ['owner' => $owner, 'league' => $league] = makeHealthLeague(overrides: ['discord_webhook_url' => null]);

    $this->actingAs($owner)
        ->get(route('leagues.admin.league-admins', $league))
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->component('league/admin/LeagueAdmins')
            ->missing('attentionItems')
            ->loadDeferredProps(fn (AssertableInertia $reload) => $reload
                ->has('attentionItems', 1)
                ->where('attentionItems.0.key', 'missing_discord_webhook')));
});

it('prints a table from the league:health command', function () {
    ['league' => $league] = makeHealthLeague(overrides: ['discord_webhook_url' => null]);

    $this->artisan('league:health')
        ->expectsOutputToContain('missing_discord_webhook')
        ->expectsOutputToContain('0 warning(s), 1 info item(s).')
        ->assertSuccessful();

    $this->artisan('league:health', ['league' => $league->id, '--strict' => true])->assertSuccessful();
});

it('fails in strict mode when a warning exists', function () {
    ['league' => $league] = makeHealthLeague(LeagueStatus::Staging, ['set_start_date' => null]);
    Draft::create(['league_id' => $league->id, 'round_number' => 1, 'status' => 0]);

    $this->artisan('league:health', ['league' => $league->id, '--strict' => true])->assertFailed();
});

it('reports all clear when nothing needs attention', function () {
    makeHealthLeague();

    $this->artisan('league:health')->expectsOutput('All clear: nothing needs admin attention.')->assertSuccessful();
});
