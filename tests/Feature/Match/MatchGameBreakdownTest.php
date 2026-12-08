<?php

use App\Models\User;
use App\Modules\League\Enums\LeagueStatus;
use App\Modules\League\Models\League;
use App\Modules\Matches\Models\MatchConfig;
use App\Modules\Matches\Models\Pool;
use App\Modules\Matches\Models\Set;
use App\Modules\Matches\Models\SetGameResult;
use App\Modules\Pokedex\Models\Pokedex;
use App\Modules\Teams\Models\Team;

uses(\Illuminate\Foundation\Testing\RefreshDatabase::class);

/**
 * @return array{viewer: User, set: Set, team1: Team, team2: Team, dex: array<string, Pokedex>}
 */
function makeGameBreakdownFixture(): array
{
    $owner = User::factory()->create();
    $coach1 = User::factory()->create();
    $coach2 = User::factory()->create();

    $league = League::create([
        'name' => 'Breakdown League',
        'status' => LeagueStatus::RegularSeason->value,
        'league_owner' => $owner->id,
    ]);
    $matchConfig = MatchConfig::create(['league_id' => $league->id, 'number_of_pools' => 1, 'status' => 1]);
    $pool = Pool::create(['league_id' => $league->id, 'match_config_id' => $matchConfig->id, 'status' => 1]);

    $teamDefaults = [
        'league_id' => $league->id,
        'pool_id' => $pool->id,
        'draft_points' => 80,
        'victory_points' => 0,
        'set_wins' => 0,
        'set_losses' => 0,
        'game_wins' => 0,
        'game_losses' => 0,
    ];
    $team1 = Team::create([...$teamDefaults, 'name' => 'Alpha', 'user_id' => $coach1->id, 'pick_position' => 1, 'seed' => 1]);
    $team2 = Team::create([...$teamDefaults, 'name' => 'Beta', 'user_id' => $coach2->id, 'pick_position' => 2, 'seed' => 2]);

    $set = Set::create([
        'league_id' => $league->id,
        'pool_id' => $pool->id,
        'round' => 1,
        'team1_id' => $team1->id,
        'team2_id' => $team2->id,
        'status' => 0,
    ]);

    $dex = [];
    foreach (['Pikachu' => 'Electric', 'Garchomp' => 'Dragon', 'Amoonguss' => 'Grass', 'Incineroar' => 'Fire'] as $name => $type) {
        $dex[$name] = Pokedex::create(['nationaldex_id' => count($dex) + 1, 'name' => $name, 'type1' => $type]);
    }

    return ['viewer' => $coach1, 'set' => $set, 'team1' => $team1, 'team2' => $team2, 'dex' => $dex];
}

it('sends an empty games list when no replays have been parsed', function () {
    $data = makeGameBreakdownFixture();

    $this->actingAs($data['viewer'])
        ->get(route('sets.show', ['set_id' => $data['set']->id]))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('match/MatchDetail')
            ->where('games', [])
        );
});

it('orients each parsed game to the set teams with knockouts and faints', function () {
    $data = makeGameBreakdownFixture();
    $dex = $data['dex'];

    // Game 1: team2 was Showdown p1 and won.
    SetGameResult::create([
        'set_id' => $data['set']->id,
        'game_number' => 1,
        'p1_team_id' => $data['team2']->id,
        'p2_team_id' => $data['team1']->id,
        'winner_team_id' => $data['team2']->id,
        'p1_pokemon' => [$dex['Amoonguss']->id, $dex['Incineroar']->id],
        'p2_pokemon' => [$dex['Pikachu']->id, $dex['Garchomp']->id],
        'p1_knockouts' => [$dex['Incineroar']->id, $dex['Incineroar']->id],
        'p2_knockouts' => [],
        'p1_deaths' => [],
        'p2_deaths' => [$dex['Pikachu']->id, $dex['Garchomp']->id],
    ]);

    $this->actingAs($data['viewer'])
        ->get(route('sets.show', ['set_id' => $data['set']->id]))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('match/MatchDetail')
            ->has('games', 1)
            ->where('games.0.game_number', 1)
            ->where('games.0.winner_team_id', $data['team2']->id)
            ->where('games.0.team1.0', ['id' => $dex['Pikachu']->id, 'name' => 'Pikachu', 'knockouts' => 0, 'fainted' => true])
            ->where('games.0.team2.1', ['id' => $dex['Incineroar']->id, 'name' => 'Incineroar', 'knockouts' => 2, 'fainted' => false])
        );
});
