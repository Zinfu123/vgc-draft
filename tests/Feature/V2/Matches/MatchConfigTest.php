<?php

use App\Models\User;
use App\Modules\League\Enums\LeagueStatus;
use App\Modules\League\Models\League;
use App\Modules\Matches\Models\MatchConfig;
use App\Modules\Teams\Models\Team;

uses(\Illuminate\Foundation\Testing\RefreshDatabase::class);

function makeMatchConfigLeague(User $owner): League
{
    return League::create([
        'name' => 'Match Config League',
        'status' => LeagueStatus::Staging->value,
        'draft_points' => 100,
        'league_owner' => $owner->id,
    ]);
}

function joinMatchConfigLeague(League $league, User $user, int $adminFlag = 0): Team
{
    return Team::create([
        'name' => 'Team '.$user->id,
        'league_id' => $league->id,
        'user_id' => $user->id,
        'admin_flag' => $adminFlag,
        'pick_position' => 1,
        'draft_points' => 100,
        'victory_points' => 0,
        'set_wins' => 0,
        'set_losses' => 0,
        'game_wins' => 0,
        'game_losses' => 0,
    ]);
}

it('creates a match config for the league owner', function () {
    $owner = User::factory()->create();
    $league = makeMatchConfigLeague($owner);

    $this->actingAs($owner)
        ->put(route('leagues.admin.match-config.update', ['league' => $league->id]), [
            'number_of_pools' => 2,
            'frequency_type' => 2,
        ])
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    $matchConfig = MatchConfig::query()->where('league_id', $league->id)->sole();

    expect($matchConfig->number_of_pools)->toBe(2)
        ->and($matchConfig->frequency_type)->toBe(2)
        ->and($matchConfig->frequency_value)->toBe(0);
});

it('updates an existing match config for a team admin and saves the custom frequency value', function () {
    $owner = User::factory()->create();
    $admin = User::factory()->create();
    $league = makeMatchConfigLeague($owner);
    joinMatchConfigLeague($league, $admin, adminFlag: 1);
    MatchConfig::create([
        'league_id' => $league->id,
        'number_of_pools' => 1,
        'frequency_type' => 2,
        'frequency_value' => 1,
        'overdue_grace_days' => 5,
    ]);

    $this->actingAs($admin)
        ->put(route('leagues.admin.match-config.update', ['league' => $league->id]), [
            'number_of_pools' => 3,
            'frequency_type' => 4,
            'frequency_value' => 10,
        ])
        ->assertSessionHasNoErrors();

    $matchConfig = MatchConfig::query()->where('league_id', $league->id)->sole();

    expect($matchConfig->number_of_pools)->toBe(3)
        ->and($matchConfig->frequency_type)->toBe(4)
        ->and($matchConfig->frequency_value)->toBe(10)
        ->and($matchConfig->overdue_grace_days)->toBe(5)
        ->and($matchConfig->require_team_match_pokepaste_before_results)->toBeFalse();
});

it('saves the match reporting rules', function () {
    $owner = User::factory()->create();
    $league = makeMatchConfigLeague($owner);
    MatchConfig::create([
        'league_id' => $league->id,
        'number_of_pools' => 1,
        'frequency_type' => 2,
        'require_team_match_pokepaste_before_results' => true,
    ]);

    $this->actingAs($owner)
        ->put(route('leagues.admin.match-config.update', ['league' => $league->id]), [
            'number_of_pools' => 1,
            'frequency_type' => 2,
            'require_team_match_pokepaste_before_results' => false,
            'require_replays_before_results' => true,
        ])
        ->assertSessionHasNoErrors();

    $matchConfig = MatchConfig::query()->where('league_id', $league->id)->sole();

    expect($matchConfig->require_team_match_pokepaste_before_results)->toBeFalse()
        ->and($matchConfig->require_replays_before_results)->toBeTrue();
});

it('forbids league members who are not admins', function () {
    $owner = User::factory()->create();
    $member = User::factory()->create();
    $league = makeMatchConfigLeague($owner);
    joinMatchConfigLeague($league, $member);

    $this->actingAs($member)
        ->put(route('leagues.admin.match-config.update', ['league' => $league->id]), [
            'number_of_pools' => 2,
            'frequency_type' => 2,
        ])
        ->assertForbidden();

    expect(MatchConfig::query()->where('league_id', $league->id)->exists())->toBeFalse();
});

it('forbids users outside the league', function () {
    $owner = User::factory()->create();
    $stranger = User::factory()->create();
    $league = makeMatchConfigLeague($owner);

    $this->actingAs($stranger)
        ->put(route('leagues.admin.match-config.update', ['league' => $league->id]), [
            'number_of_pools' => 2,
            'frequency_type' => 2,
        ])
        ->assertForbidden();
});

it('validates the match config', function (array $payload, string $errorField) {
    $owner = User::factory()->create();
    $league = makeMatchConfigLeague($owner);

    $this->actingAs($owner)
        ->put(route('leagues.admin.match-config.update', ['league' => $league->id]), $payload)
        ->assertSessionHasErrors($errorField);
})->with([
    'zero pools' => [['number_of_pools' => 0, 'frequency_type' => 2], 'number_of_pools'],
    'unknown frequency' => [['number_of_pools' => 1, 'frequency_type' => 9], 'frequency_type'],
    'custom without value' => [['number_of_pools' => 1, 'frequency_type' => 4], 'frequency_value'],
]);

it('no longer serves the legacy match config routes', function () {
    $owner = User::factory()->create();
    $league = makeMatchConfigLeague($owner);

    $this->actingAs($owner)
        ->post("/leagues/{$league->id}/match-config/create-edit-show", [
            'league_id' => $league->id,
            'command' => 'create',
            'number_of_pools' => 1,
            'frequency_type' => 2,
        ])
        ->assertNotFound();

    expect(MatchConfig::query()->where('league_id', $league->id)->exists())->toBeFalse();
});

it('forbids non-admins from creating pools, assigning teams or generating sets', function (string $method, string $routeName, bool $routeHasLeague) {
    $owner = User::factory()->create();
    $member = User::factory()->create();
    $league = makeMatchConfigLeague($owner);
    joinMatchConfigLeague($league, $member);

    $url = $routeHasLeague ? route($routeName, ['league' => $league->id]) : route($routeName);

    $this->actingAs($member)
        ->{$method}($url, ['league_id' => $league->id])
        ->assertForbidden();

    expect(\App\Modules\Matches\Models\Pool::query()->where('league_id', $league->id)->exists())->toBeFalse()
        ->and(\App\Modules\Matches\Models\Set::query()->where('league_id', $league->id)->exists())->toBeFalse();
})->with([
    'create pools' => ['post', 'pools.create', false],
    'assign teams to pools' => ['post', 'pools.assign-teams-to-pools', false],
    'generate sets' => ['post', 'sets.create', true],
]);

it('lets the league owner create pools', function () {
    $owner = User::factory()->create();
    $league = makeMatchConfigLeague($owner);
    MatchConfig::create([
        'league_id' => $league->id,
        'number_of_pools' => 2,
        'frequency_type' => 2,
        'frequency_value' => 1,
    ]);

    $this->actingAs($owner)
        ->post(route('pools.create'), ['league_id' => $league->id])
        ->assertRedirect(route('leagues.detail', ['league' => $league->id]));

    expect(\App\Modules\Matches\Models\Pool::query()->where('league_id', $league->id)->count())->toBe(2);
});

it('uses the route league when generating sets, ignoring a different league_id in the body', function () {
    $owner = User::factory()->create();
    $ownLeague = makeMatchConfigLeague($owner);
    $otherLeague = makeMatchConfigLeague(User::factory()->create());

    $this->actingAs($owner)
        ->post(route('sets.create', ['league' => $otherLeague->id]), ['league_id' => $ownLeague->id])
        ->assertForbidden();
});
