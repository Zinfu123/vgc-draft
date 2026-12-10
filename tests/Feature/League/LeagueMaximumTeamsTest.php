<?php

use App\Enums\Playoffs\PlayoffFormat;
use App\Models\User;
use App\Modules\League\Enums\LeagueStatus;
use App\Modules\League\Models\League;
use App\Modules\Teams\Models\Team;

uses(\Illuminate\Foundation\Testing\RefreshDatabase::class);

/**
 * @return array<string, mixed>
 */
function maxCoachesLeaguePayload(array $overrides = []): array
{
    return array_merge([
        'command' => 'create',
        'league_id' => 0,
        'name' => 'Max Coaches League',
        'draft_date' => '2026-04-01',
        'set_start_date' => '2026-04-15',
        'set_frequency' => 3,
        'draft_points' => 80,
        'minimum_drafts' => 10,
        'enforce_round_count' => false,
        'round_count' => 1,
        'ban_enabled' => false,
        'pokemon_generation' => 9,
        'regulation' => 'scarlet-violet',
        'playoff_format' => PlayoffFormat::SingleElimination->value,
        'playoff_bracket_size' => 4,
        'playoffs_enabled' => true,
        'free_trade_window_hours' => 24,
    ], $overrides);
}

function createMaxCoachesLeague(User $owner, array $overrides = []): League
{
    test()->actingAs($owner)->post('/leagues', maxCoachesLeaguePayload($overrides))->assertSessionHasNoErrors()->assertRedirect();

    $league = League::query()->where('name', 'Max Coaches League')->firstOrFail();
    $league->forceFill(['status' => LeagueStatus::Registration->value])->save();

    return $league->fresh();
}

function addCoaches(League $league, int $count): void
{
    for ($i = 0; $i < $count; $i++) {
        Team::query()->create([
            'name' => 'Coach '.$i,
            'league_id' => $league->id,
            'user_id' => User::factory()->create()->id,
            'pick_position' => $i + 2,
            'draft_points' => 80,
        ]);
    }
}

it('defaults max coaches to 10 when creating a league', function () {
    $league = createMaxCoachesLeague(User::factory()->create());

    expect((int) $league->maximum_teams)->toBe(League::DEFAULT_MAXIMUM_TEAMS);
});

it('saves max coaches chosen at league creation', function () {
    $league = createMaxCoachesLeague(User::factory()->create(), ['maximum_teams' => 16]);

    expect((int) $league->maximum_teams)->toBe(16);
});

it('rejects max coaches outside the allowed range at creation', function (int $maximumTeams) {
    $this->actingAs(User::factory()->create())
        ->post('/leagues', maxCoachesLeaguePayload(['maximum_teams' => $maximumTeams]))
        ->assertSessionHasErrors('maximum_teams');
})->with([1, 65]);

it('shows max coaches and team count on the settings page', function () {
    $owner = User::factory()->create();
    $league = createMaxCoachesLeague($owner, ['maximum_teams' => 12]);
    addCoaches($league, 2);

    $this->actingAs($owner)
        ->get(route('leagues.create-edit', ['command' => 'edit', 'league_id' => $league->id]))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('maximum_teams', 12)
            ->where('team_count', 3)
            ->where('can_edit_maximum_teams', true));
});

it('lets the owner raise max coaches and reopens a full league', function () {
    $owner = User::factory()->create();
    $league = createMaxCoachesLeague($owner, ['maximum_teams' => 4]);
    addCoaches($league, 3);
    $league->forceFill(['open' => false])->save();

    $this->actingAs($owner)->post('/leagues', maxCoachesLeaguePayload([
        'command' => 'edit',
        'league_id' => $league->id,
        'maximum_teams' => 6,
    ]))->assertSessionHasNoErrors();

    expect($league->fresh())
        ->maximum_teams->toBe(6)
        ->open->toBeTruthy();
});

it('closes registration when max coaches is lowered to the current count', function () {
    $owner = User::factory()->create();
    $league = createMaxCoachesLeague($owner, ['maximum_teams' => 10]);
    addCoaches($league, 3);

    $this->actingAs($owner)->post('/leagues', maxCoachesLeaguePayload([
        'command' => 'edit',
        'league_id' => $league->id,
        'maximum_teams' => 4,
    ]))->assertSessionHasNoErrors();

    expect($league->fresh())
        ->maximum_teams->toBe(4)
        ->open->toBeFalsy();
});

it('does not allow max coaches below the number of coaches already in', function () {
    $owner = User::factory()->create();
    $league = createMaxCoachesLeague($owner, ['maximum_teams' => 10]);
    addCoaches($league, 4);

    $this->actingAs($owner)->post('/leagues', maxCoachesLeaguePayload([
        'command' => 'edit',
        'league_id' => $league->id,
        'maximum_teams' => 3,
    ]))->assertSessionHasErrors('maximum_teams');

    expect((int) $league->fresh()->maximum_teams)->toBe(10);
});

it('locks max coaches once registration is over', function () {
    $owner = User::factory()->create();
    $league = createMaxCoachesLeague($owner, ['maximum_teams' => 8]);
    $league->forceFill(['status' => LeagueStatus::Staging->value])->save();

    $this->actingAs($owner)
        ->get(route('leagues.create-edit', ['command' => 'edit', 'league_id' => $league->id]))
        ->assertInertia(fn ($page) => $page->where('can_edit_maximum_teams', false));

    $this->actingAs($owner)->post('/leagues', maxCoachesLeaguePayload([
        'command' => 'edit',
        'league_id' => $league->id,
        'maximum_teams' => 12,
    ]))->assertSessionHasErrors('maximum_teams');

    $this->actingAs($owner)->post('/leagues', maxCoachesLeaguePayload([
        'command' => 'edit',
        'league_id' => $league->id,
        'maximum_teams' => 8,
        'name' => 'Max Coaches League',
    ]))->assertSessionHasNoErrors();

    expect((int) $league->fresh()->maximum_teams)->toBe(8);
});
