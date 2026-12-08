<?php

use App\Models\User;
use App\Modules\League\Enums\LeagueStatus;
use App\Modules\League\Models\League;
use App\Modules\Matches\Models\MatchConfig;
use App\Modules\Matches\Models\Pool;
use App\Modules\Matches\Models\Set;
use App\Modules\Teams\Models\Team;

uses(\Illuminate\Foundation\Testing\RefreshDatabase::class);

it('groups played and upcoming regular-season sets by round on the schedule page', function () {
    $owner = User::factory()->create();
    $opponentUser = User::factory()->create();

    $league = League::create([
        'name' => 'Schedule League',
        'league_owner' => $owner->id,
        'status' => LeagueStatus::RegularSeason->value,
        'set_frequency' => 3,
    ]);

    $matchConfig = MatchConfig::create(['league_id' => $league->id, 'number_of_pools' => 1, 'status' => 1]);
    $pool = Pool::create(['league_id' => $league->id, 'match_config_id' => $matchConfig->id, 'status' => 1]);

    $teamA = Team::create(['name' => 'Team A', 'league_id' => $league->id, 'user_id' => $owner->id, 'pick_position' => 1]);
    $teamB = Team::create(['name' => 'Team B', 'league_id' => $league->id, 'user_id' => $opponentUser->id, 'pick_position' => 2]);

    $playedRoundOne = Set::create(['league_id' => $league->id, 'pool_id' => $pool->id, 'round' => 1, 'team1_id' => $teamA->id, 'team2_id' => $teamB->id, 'status' => 0]);
    $upcomingRoundTwo = Set::create(['league_id' => $league->id, 'pool_id' => $pool->id, 'round' => 2, 'team1_id' => $teamB->id, 'team2_id' => $teamA->id, 'status' => 1]);
    $upcomingRoundThree = Set::create(['league_id' => $league->id, 'pool_id' => $pool->id, 'round' => 3, 'team1_id' => $teamA->id, 'team2_id' => $teamB->id, 'status' => 1]);

    $this->actingAs($owner)
        ->get(route('leagues.schedule', ['league' => $league->id]))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('league/LeagueDetailSchedule')
            ->has('played_sets', 1)
            ->where('played_sets.1.0.id', $playedRoundOne->id)
            ->where('played_sets.1.0.team1.name', 'Team A')
            ->has('upcoming_sets', 2)
            ->where('upcoming_sets.2.0.id', $upcomingRoundTwo->id)
            ->where('upcoming_sets.2.0.team2.name', 'Team A')
            ->where('upcoming_sets.3.0.id', $upcomingRoundThree->id)
            ->where('team_next.id', $upcomingRoundTwo->id)
            ->where('canAdjustPlayoff', true)
        );
});

it('sends empty played and upcoming lists when a league has no sets', function () {
    $owner = User::factory()->create();

    $league = League::create([
        'name' => 'Empty League',
        'league_owner' => $owner->id,
        'status' => LeagueStatus::RegularSeason->value,
        'set_frequency' => 3,
    ]);

    $this->actingAs($owner)
        ->get(route('leagues.schedule', ['league' => $league->id]))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('played_sets', [])
            ->where('upcoming_sets', [])
        );
});

it('does not let a regular coach adjust playoffs', function () {
    $owner = User::factory()->create();
    $coach = User::factory()->create();

    $league = League::create([
        'name' => 'Coach League',
        'league_owner' => $owner->id,
        'status' => LeagueStatus::RegularSeason->value,
        'set_frequency' => 3,
    ]);

    Team::create(['name' => 'Coach Team', 'league_id' => $league->id, 'user_id' => $coach->id, 'pick_position' => 1]);

    $this->actingAs($coach)
        ->get(route('leagues.schedule', ['league' => $league->id]))
        ->assertOk()
        ->assertInertia(fn ($page) => $page->where('canAdjustPlayoff', false));
});
