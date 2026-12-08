<?php

use App\Models\User;
use App\Modules\League\Enums\LeagueStatus;
use App\Modules\League\Models\League;
use App\Modules\League\Models\LeaguePokemon;
use App\Modules\Pokedex\Models\Pokedex;
use App\Modules\Teams\Models\Team;

uses(\Illuminate\Foundation\Testing\RefreshDatabase::class);

it('shares the whole pool with status and owning team on the league pokemon page', function () {
    $owner = User::factory()->create();
    $league = League::create([
        'name' => 'Pool League',
        'status' => LeagueStatus::RegularSeason->value,
        'league_owner' => $owner->id,
    ]);

    $team = Team::create([
        'name' => 'Alpha',
        'league_id' => $league->id,
        'user_id' => $owner->id,
        'pick_position' => 1,
        'draft_points' => 110,
        'trades' => 4,
        'admin_flag' => 1,
    ]);

    $bulba = Pokedex::create(['nationaldex_id' => 1, 'name' => 'bulbasaur', 'type1' => 'Grass', 'type2' => 'Poison']);
    $charm = Pokedex::create(['nationaldex_id' => 4, 'name' => 'charmander', 'type1' => 'Fire']);
    $squirt = Pokedex::create(['nationaldex_id' => 7, 'name' => 'squirtle', 'type1' => 'Water']);

    LeaguePokemon::create(['league_id' => $league->id, 'pokedex_id' => $bulba->id, 'name' => 'bulbasaur', 'cost' => 12, 'drafted_by' => $team->id, 'is_drafted' => true]);
    LeaguePokemon::create(['league_id' => $league->id, 'pokedex_id' => $charm->id, 'name' => 'charmander', 'cost' => 15]);
    LeaguePokemon::create(['league_id' => $league->id, 'pokedex_id' => $squirt->id, 'name' => 'squirtle', 'cost' => 9, 'banned' => true]);

    $this->actingAs($owner)
        ->get(route('leagues.pokemon', ['league' => $league->id]))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('league/LeaguePokemonPage')
            ->has('pool', 3)
            ->where('pool.0.name', 'charmander')
            ->where('pool.0.pokedex_id', $charm->id)
            ->where('pool.0.is_drafted', 0)
            ->where('pool.1.name', 'bulbasaur')
            ->where('pool.1.drafted_by_team_name', 'Alpha')
            ->where('pool.2.banned', true)
        );
});
