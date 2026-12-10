<?php

use App\Models\User;
use App\Modules\Draft\Models\Draft;
use App\Modules\Draft\Models\DraftConfig;
use App\Modules\League\Enums\LeagueStagingStatus;
use App\Modules\League\Enums\LeagueStatus;
use App\Modules\League\Models\League;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Carbon;

uses(\Illuminate\Foundation\Testing\RefreshDatabase::class);

/**
 * @return array{0: League, 1: User}
 */
function makeStagingLeagueForSeasonStart(string $setStartDate, ?LeagueStagingStatus $stagingSubStatus = LeagueStagingStatus::FreeTradeWindow): array
{
    $owner = User::factory()->create();

    $league = League::create([
        'name' => 'Season Start League',
        'status' => LeagueStatus::Staging->value,
        'staging_sub_status' => $stagingSubStatus->value,
        'league_owner' => $owner->id,
        'maximum_teams' => 10,
        'set_start_date' => $setStartDate,
        'pokemon_generation' => 9,
        'pokemon_game' => 'scarlet_violet',
    ]);

    DraftConfig::create([
        'league_id' => $league->id,
        'draft_date' => now()->subWeek()->toDateString(),
        'draft_points' => 80,
        'minimum_drafts' => 1,
        'ban_enabled' => false,
    ]);

    Draft::create([
        'league_id' => $league->id,
        'status' => 0,
        'round_number' => 1,
        'pick_number' => 1,
    ]);

    return [$league, $owner];
}

it('is scheduled to run every five minutes', function () {
    $schedule = app(Schedule::class);
    $descriptions = collect($schedule->events())->pluck('description');

    expect($descriptions)->toContain('leagues-start-scheduled-regular-season');
});

it('starts the regular season when set_start_date has arrived and the draft is complete', function () {
    Carbon::setTestNow('2026-05-26 12:00:00');

    [$league] = makeStagingLeagueForSeasonStart('2026-05-25');

    $this->artisan('leagues:start-scheduled-regular-season')->assertSuccessful();

    $league->refresh();

    expect($league->status)->toBe(LeagueStatus::RegularSeason)
        ->and($league->staging_sub_status)->toBeNull();

    Carbon::setTestNow();
});

it('starts the regular season on the season start date itself', function () {
    Carbon::setTestNow('2026-05-25 08:00:00');

    [$league] = makeStagingLeagueForSeasonStart('2026-05-25');

    $this->artisan('leagues:start-scheduled-regular-season')->assertSuccessful();

    expect($league->fresh()->status)->toBe(LeagueStatus::RegularSeason);

    Carbon::setTestNow();
});

it('does not start the regular season when set_start_date is in the future', function () {
    Carbon::setTestNow('2026-05-24 12:00:00');

    [$league] = makeStagingLeagueForSeasonStart('2026-05-25');

    $this->artisan('leagues:start-scheduled-regular-season')->assertSuccessful();

    expect($league->fresh()->status)->toBe(LeagueStatus::Staging);

    Carbon::setTestNow();
});

it('skips leagues whose draft is still in progress', function () {
    Carbon::setTestNow('2026-05-26 12:00:00');

    [$league] = makeStagingLeagueForSeasonStart('2026-05-25', LeagueStagingStatus::DraftInProgress);

    Draft::query()->where('league_id', $league->id)->update(['status' => 1]);

    $this->artisan('leagues:start-scheduled-regular-season')->assertSuccessful();

    expect($league->fresh()->status)->toBe(LeagueStatus::Staging);

    Carbon::setTestNow();
});

it('skips leagues that are not in staging', function () {
    Carbon::setTestNow('2026-05-26 12:00:00');

    [$league] = makeStagingLeagueForSeasonStart('2026-05-25');
    $league->update(['status' => LeagueStatus::RegularSeason->value]);

    $this->artisan('leagues:start-scheduled-regular-season')->assertSuccessful();

    expect($league->fresh()->status)->toBe(LeagueStatus::RegularSeason);

    Carbon::setTestNow();
});

it('reports an error when starting regular season manually before the draft is complete', function () {
    [$league, $owner] = makeStagingLeagueForSeasonStart('2026-05-25', LeagueStagingStatus::DraftInProgress);

    Draft::query()->where('league_id', $league->id)->update(['status' => 1]);

    $this->actingAs($owner)->post(route('leagues.start-regular-season', $league))
        ->assertRedirect()
        ->assertSessionHasErrors(['league']);

    expect($league->fresh()->status)->toBe(LeagueStatus::Staging);
});

it('opens the free trade window for the first day of the regular season', function () {
    Carbon::setTestNow('2026-05-25 08:00:00');

    [$league] = makeStagingLeagueForSeasonStart('2026-05-25');
    $league->update(['free_trade_window_hours' => 24]);
    DraftConfig::query()->where('league_id', $league->id)->update(['draft_ended_at' => now()->subDays(3)]);

    $this->artisan('leagues:start-scheduled-regular-season')->assertSuccessful();

    $league = $league->fresh();

    expect($league->status)->toBe(LeagueStatus::RegularSeason)
        ->and($league->regular_season_started_at->toDateTimeString())->toBe('2026-05-25 08:00:00')
        ->and($league->isFreeTradeWindowActive())->toBeTrue()
        ->and($league->freeTradeWindowEndsAt()->toDateTimeString())->toBe('2026-05-26 08:00:00');

    Carbon::setTestNow('2026-05-26 07:59:00');
    expect($league->isFreeTradeWindowActive())->toBeTrue();

    Carbon::setTestNow('2026-05-26 08:00:00');
    expect($league->isFreeTradeWindowActive())->toBeFalse();

    Carbon::setTestNow();
});

it('has no free trade window in the regular season when the window is set to zero hours', function () {
    Carbon::setTestNow('2026-05-25 08:00:00');

    [$league] = makeStagingLeagueForSeasonStart('2026-05-25');
    $league->update(['free_trade_window_hours' => 0]);

    $this->artisan('leagues:start-scheduled-regular-season')->assertSuccessful();

    $league = $league->fresh();

    expect($league->status)->toBe(LeagueStatus::RegularSeason)
        ->and($league->isFreeTradeWindowActive())->toBeFalse()
        ->and($league->freeTradeWindowEndsAt())->toBeNull();

    Carbon::setTestNow();
});

it('creates the regular season sets when the season starts', function () {
    Carbon::setTestNow('2026-05-25 08:00:00');

    [$league] = makeStagingLeagueForSeasonStart('2026-05-25');

    $matchConfig = \App\Modules\Matches\Models\MatchConfig::create([
        'league_id' => $league->id,
        'number_of_pools' => 1,
        'enforce_round_count' => false,
    ]);
    $pool = \App\Modules\Matches\Models\Pool::create([
        'league_id' => $league->id,
        'match_config_id' => $matchConfig->id,
        'name' => 'Pool 1',
    ]);

    foreach (range(0, 3) as $seed) {
        \App\Modules\Teams\Models\Team::create([
            'league_id' => $league->id,
            'user_id' => User::factory()->create()->id,
            'name' => "Team {$seed}",
            'pick_position' => $seed + 1,
            'draft_points' => 0,
            'seed' => $seed,
        ]);
    }

    // A team that somehow has no pool still gets a schedule.
    \App\Modules\Teams\Models\Team::query()->where('league_id', $league->id)->where('seed', 3)->update(['pool_id' => null]);

    $this->artisan('leagues:start-scheduled-regular-season')->assertSuccessful();

    $sets = \App\Modules\Matches\Models\Set::query()->where('league_id', $league->id)->get();

    // Four teams play a round robin: 3 rounds of 2 sets.
    expect($league->fresh()->status)->toBe(LeagueStatus::RegularSeason)
        ->and($sets)->toHaveCount(6)
        ->and($sets->pluck('round')->unique()->sort()->values()->all())->toBe([1, 2, 3])
        ->and($sets->pluck('pool_id')->unique()->all())->toBe([$pool->id]);

    Carbon::setTestNow();
});

it('does not create sets twice when the league already has them', function () {
    Carbon::setTestNow('2026-05-25 08:00:00');

    [$league] = makeStagingLeagueForSeasonStart('2026-05-25');

    $matchConfig = \App\Modules\Matches\Models\MatchConfig::create([
        'league_id' => $league->id,
        'number_of_pools' => 1,
        'enforce_round_count' => false,
    ]);
    $pool = \App\Modules\Matches\Models\Pool::create([
        'league_id' => $league->id,
        'match_config_id' => $matchConfig->id,
        'name' => 'Pool 1',
    ]);

    $teams = collect(range(0, 1))->map(fn (int $seed) => \App\Modules\Teams\Models\Team::create([
        'league_id' => $league->id,
        'user_id' => User::factory()->create()->id,
        'name' => "Team {$seed}",
        'pick_position' => $seed + 1,
        'draft_points' => 0,
        'seed' => $seed,
    ]));

    \App\Modules\Matches\Models\Set::create([
        'league_id' => $league->id,
        'pool_id' => $pool->id,
        'round' => 1,
        'team1_id' => $teams[0]->id,
        'team2_id' => $teams[1]->id,
        'status' => 1,
    ]);

    $this->artisan('leagues:start-scheduled-regular-season')->assertSuccessful();

    expect(\App\Modules\Matches\Models\Set::query()->where('league_id', $league->id)->count())->toBe(1);

    $owner = User::query()->findOrFail($league->league_owner);

    $this->actingAs($owner)
        ->post(route('sets.create', ['league' => $league->id]), ['league_id' => $league->id])
        ->assertSessionHasErrors('sets');

    expect(\App\Modules\Matches\Models\Set::query()->where('league_id', $league->id)->count())->toBe(1);

    Carbon::setTestNow();
});
