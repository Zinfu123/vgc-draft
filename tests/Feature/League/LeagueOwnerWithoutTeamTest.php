<?php

use App\Enums\Playoffs\PlayoffFormat;
use App\Models\User;
use App\Modules\League\Enums\LeagueStatus;
use App\Modules\League\Models\League;
use App\Modules\Teams\Models\Team;

uses(\Illuminate\Foundation\Testing\RefreshDatabase::class);

/**
 * @param  array<string, mixed>  $overrides
 */
function createLeagueAsOwner(User $owner, array $overrides = []): League
{
    test()->actingAs($owner)->post('/leagues', array_merge([
        'command' => 'create',
        'league_id' => 0,
        'name' => 'Commissioner League',
        'draft_date' => '2026-04-01',
        'set_start_date' => '2026-04-15',
        'set_frequency' => 7,
        'draft_points' => 80,
        'minimum_drafts' => 10,
        'enforce_round_count' => false,
        'round_count' => 1,
        'ban_enabled' => false,
        'playoff_format' => PlayoffFormat::SingleElimination->value,
        'playoff_bracket_size' => 4,
        'playoffs_enabled' => true,
        'free_trade_window_hours' => 24,
    ], $overrides))->assertRedirect();

    return League::query()->where('name', 'Commissioner League')->firstOrFail();
}

function createCoachTeam(League $league, User $coach, int $pickPosition, int $adminFlag = 0): Team
{
    return Team::query()->create([
        'name' => 'Team '.$pickPosition,
        'league_id' => $league->id,
        'user_id' => $coach->id,
        'pick_position' => $pickPosition,
        'draft_points' => 80,
        'admin_flag' => $adminFlag,
    ]);
}

it('creates a league without a team for the owner when they only run it', function () {
    $owner = User::factory()->create();

    $league = createLeagueAsOwner($owner, ['owner_plays' => false]);

    expect((int) $league->league_owner)->toBe($owner->id);
    expect(Team::query()->where('league_id', $league->id)->count())->toBe(0);
    expect($owner->can('admin', $league))->toBeTrue();
});

it('still creates the owner team by default', function () {
    $owner = User::factory()->create();

    $league = createLeagueAsOwner($owner);

    expect(Team::query()->where('league_id', $league->id)->where('user_id', $owner->id)->exists())->toBeTrue();
});

it('lets a teamless owner open the commissioner and draft admin pages', function () {
    $owner = User::factory()->create();
    $league = createLeagueAsOwner($owner, ['owner_plays' => false]);

    $this->actingAs($owner)
        ->get(route('leagues.admin.league-admins', ['league' => $league->id]))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('league/admin/LeagueAdmins')
            ->where('isLeagueOwner', true)
            ->where('isLeagueAdmin', true)
            ->where('adminFlag', 1));

    $this->actingAs($owner)
        ->get(route('leagues.admin.draft', ['league' => $league->id]))
        ->assertOk();
});

it('gives a teamless owner admin rights on the pokemon pool page', function () {
    $owner = User::factory()->create();
    $league = createLeagueAsOwner($owner, ['owner_plays' => false]);

    $this->actingAs($owner)
        ->get(route('leagues.pokemon', ['league' => $league->id]))
        ->assertOk()
        ->assertInertia(fn ($page) => $page->where('adminFlag', 1));
});

it('lets the owner remove their own team during registration and renumbers the pick order', function () {
    $owner = User::factory()->create();
    $league = createLeagueAsOwner($owner);

    $coachA = createCoachTeam($league, User::factory()->create(), 2);
    $coachB = createCoachTeam($league, User::factory()->create(), 3);

    $this->actingAs($owner)
        ->post(route('leagues.admin.remove-owner-team', ['league' => $league->id]))
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    expect(Team::query()->where('league_id', $league->id)->where('user_id', $owner->id)->exists())->toBeFalse();
    expect($coachA->fresh()->pick_position)->toBe(1);
    expect($coachB->fresh()->pick_position)->toBe(2);
    expect($owner->can('admin', $league->fresh()))->toBeTrue();
});

it('refuses to remove the owner team once registration has closed', function () {
    $owner = User::factory()->create();
    $league = createLeagueAsOwner($owner);
    $league->update(['status' => LeagueStatus::Staging->value]);

    $this->actingAs($owner)
        ->post(route('leagues.admin.remove-owner-team', ['league' => $league->id]))
        ->assertSessionHasErrors('team');

    expect(Team::query()->where('league_id', $league->id)->where('user_id', $owner->id)->exists())->toBeTrue();
});

it('forbids co-admins and coaches from removing the owner team', function () {
    $owner = User::factory()->create();
    $league = createLeagueAsOwner($owner);
    $coAdmin = User::factory()->create();
    createCoachTeam($league, $coAdmin, 2, 1);

    $this->actingAs($coAdmin)
        ->post(route('leagues.admin.remove-owner-team', ['league' => $league->id]))
        ->assertForbidden();

    expect(Team::query()->where('league_id', $league->id)->where('user_id', $owner->id)->exists())->toBeTrue();
});
