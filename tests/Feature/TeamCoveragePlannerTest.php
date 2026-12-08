<?php

use App\Models\User;
use App\Modules\Draft\Models\DraftConfig;
use App\Modules\League\Models\League;
use App\Modules\League\Models\LeaguePokemon;
use App\Modules\Matches\Models\MatchConfig;
use App\Modules\Matches\Models\Pool;
use App\Modules\Pokedex\Models\Pokedex;
use App\Modules\Teams\Models\Team;

uses(\Illuminate\Foundation\Testing\RefreshDatabase::class);

it('redirects guests from the planner page', function () {
    $this->get(route('team-coverage.index'))->assertRedirect(route('login'));
});

it('shows the planner for authenticated users', function () {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->get(route('team-coverage.index'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('tools/TeamCoveragePlanner')
            ->has('versionGroups')
            ->has('defaultVersionSlug')
            ->has('typeOrder')
            ->has('myTeams')
        );
});

it('returns pokedex search json for authenticated users', function () {
    Pokedex::query()->create([
        'nationaldex_id' => 99901,
        'name' => 'CoverageSearchMon',
        'type1' => 'Fire',
    ]);

    $user = User::factory()->create();
    $response = $this->actingAs($user)->getJson(route('team-coverage.pokedex-search', ['search' => 'Coverage']));
    $response->assertOk()->assertJsonStructure(['data', 'current_page']);
});

it('returns learnset json for authenticated users', function () {
    $dex = Pokedex::query()->create([
        'nationaldex_id' => 99902,
        'name' => 'CoverageLearnMon',
        'type1' => 'Water',
    ]);

    $user = User::factory()->create();
    $response = $this->actingAs($user)->getJson(route('team-coverage.learnset', ['pokedex' => $dex->id]));
    $response->assertOk()->assertJsonStructure(['pokemon', 'game', 'abilities', 'learnset']);
});

function createTeamCoverageLeagueWithCoachTeam(): array
{
    $owner = User::factory()->create();
    $coach = User::factory()->create();

    $league = League::query()->create([
        'name' => 'Coverage League',
        'status' => 1,
        'league_owner' => $owner->id,
    ]);

    DraftConfig::query()->create([
        'league_id' => $league->id,
        'draft_date' => now()->addDay(),
        'draft_points' => 80,
        'ban_enabled' => false,
        'minimum_drafts' => 2,
    ]);

    $matchConfig = MatchConfig::query()->create([
        'league_id' => $league->id,
        'number_of_pools' => 1,
        'status' => 1,
    ]);

    $pool = Pool::query()->create([
        'league_id' => $league->id,
        'match_config_id' => $matchConfig->id,
        'status' => 1,
    ]);

    $team = Team::query()->create([
        'name' => 'Coverage Squad',
        'league_id' => $league->id,
        'user_id' => $coach->id,
        'admin_flag' => 0,
        'pick_position' => 1,
        'seed' => 1,
        'pool_id' => $pool->id,
        'draft_points' => 80,
        'victory_points' => 0,
        'set_wins' => 0,
        'set_losses' => 0,
        'game_wins' => 0,
        'game_losses' => 0,
        'trades' => 3,
    ]);

    return [$coach, $team];
}

it('returns roster json for the owning user', function () {
    [$coach, $team] = createTeamCoverageLeagueWithCoachTeam();

    $dex = Pokedex::query()->create([
        'nationaldex_id' => 99903,
        'name' => 'RosterMon',
        'type1' => 'Grass',
    ]);

    LeaguePokemon::query()->create([
        'league_id' => $team->league_id,
        'pokedex_id' => $dex->id,
        'name' => $dex->name,
        'cost' => 10,
        'is_drafted' => true,
        'drafted_by' => $team->id,
        'banned' => false,
    ]);

    $response = $this->actingAs($coach)->getJson(route('team-coverage.roster', ['team' => $team->id]));
    $response->assertOk()
        ->assertJsonPath('team_id', $team->id)
        ->assertJsonStructure(['version_group_slug', 'slots']);
});

it('forbids roster fetch for another users team', function () {
    [$coach, $team] = createTeamCoverageLeagueWithCoachTeam();
    $intruder = User::factory()->create();

    $this->actingAs($intruder)->getJson(route('team-coverage.roster', ['team' => $team->id]))->assertForbidden();
});

function addTeamCoverageTeam(int $leagueId, int $poolId, string $name): array
{
    $user = User::factory()->create();

    $team = Team::query()->create([
        'name' => $name,
        'league_id' => $leagueId,
        'user_id' => $user->id,
        'admin_flag' => 0,
        'pick_position' => 2,
        'seed' => 2,
        'pool_id' => $poolId,
        'draft_points' => 80,
        'victory_points' => 0,
        'set_wins' => 0,
        'set_losses' => 0,
        'game_wins' => 0,
        'game_losses' => 0,
        'trades' => 3,
    ]);

    return [$user, $team];
}

it('lets a coach load another roster in the same league', function () {
    [$coach, $team] = createTeamCoverageLeagueWithCoachTeam();
    [, $opponent] = addTeamCoverageTeam($team->league_id, (int) $team->pool_id, 'Rival Squad');

    $dex = Pokedex::query()->create([
        'nationaldex_id' => 99904,
        'name' => 'rivalmon',
        'type1' => 'Fire',
    ]);

    LeaguePokemon::query()->create([
        'league_id' => $team->league_id,
        'pokedex_id' => $dex->id,
        'name' => 'Rivalmon',
        'cost' => 12,
        'is_drafted' => true,
        'drafted_by' => $opponent->id,
        'banned' => false,
    ]);

    $this->actingAs($coach)
        ->getJson(route('team-coverage.roster', ['team' => $opponent->id]))
        ->assertOk()
        ->assertJsonPath('team_name', 'Rival Squad')
        ->assertJsonPath('slots.0.name', 'Rivalmon')
        ->assertJsonPath('slots.0.cost', 12);
});

it('lists league opponents for each of my teams', function () {
    [$coach, $team] = createTeamCoverageLeagueWithCoachTeam();
    [, $opponent] = addTeamCoverageTeam($team->league_id, (int) $team->pool_id, 'Rival Squad');

    $this->actingAs($coach)
        ->get(route('team-coverage.index'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('myTeams.0.id', $team->id)
            ->where('myTeams.0.opponents', [['id' => $opponent->id, 'name' => 'Rival Squad']])
        );
});

it('runs team coverage module audit command', function () {
    $this->artisan('module:audit', ['module' => 'TeamCoverage'])
        ->expectsOutput('Module audit: TeamCoverage')
        ->assertSuccessful();
});
