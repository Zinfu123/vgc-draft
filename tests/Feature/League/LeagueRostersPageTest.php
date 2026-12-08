<?php

use App\Models\User;
use App\Modules\Draft\Models\DraftConfig;
use App\Modules\League\Enums\LeagueStatus;
use App\Modules\League\Models\League;
use App\Modules\League\Models\LeaguePokemon;
use App\Modules\Pokedex\Models\Pokedex;
use App\Modules\Teams\Models\Team;

uses(\Illuminate\Foundation\Testing\RefreshDatabase::class);

it('shares record, points spent and the draft budget on the rosters page', function () {
    $owner = User::factory()->create();
    $league = League::create([
        'name' => 'Roster League',
        'status' => LeagueStatus::RegularSeason->value,
        'league_owner' => $owner->id,
    ]);

    DraftConfig::create([
        'league_id' => $league->id,
        'draft_date' => now()->addDay(),
        'draft_points' => 110,
        'ban_enabled' => false,
    ]);

    $team = Team::create([
        'name' => 'Alpha',
        'league_id' => $league->id,
        'user_id' => $owner->id,
        'pick_position' => 1,
        'seed' => 1,
        'draft_points' => 110,
        'victory_points' => 7,
        'set_wins' => 3,
        'set_losses' => 1,
        'game_wins' => 0,
        'game_losses' => 0,
        'trades' => 4,
        'admin_flag' => 1,
    ]);

    $bulba = Pokedex::create(['nationaldex_id' => 1, 'name' => 'Bulba', 'type1' => 'Grass', 'type2' => 'Poison']);
    $charm = Pokedex::create(['nationaldex_id' => 4, 'name' => 'Charm', 'type1' => 'Fire']);

    LeaguePokemon::create([
        'league_id' => $league->id,
        'pokedex_id' => $bulba->id,
        'name' => 'Bulba',
        'cost' => 12,
        'drafted_by' => $team->id,
        'is_drafted' => true,
    ]);
    LeaguePokemon::create([
        'league_id' => $league->id,
        'pokedex_id' => $charm->id,
        'name' => 'Charm',
        'cost' => 20,
        'drafted_by' => $team->id,
        'is_drafted' => true,
    ]);

    $this->actingAs($owner)
        ->get(route('leagues.rosters', ['league' => $league->id]))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('league/LeagueDetailTeams')
            ->where('draftPoints', 110)
            ->has('rosterTeams', 1)
            ->where('rosterTeams.0.user_id', $owner->id)
            ->where('rosterTeams.0.set_wins', 3)
            ->where('rosterTeams.0.set_losses', 1)
            ->where('rosterTeams.0.victory_points', 7)
            ->where('rosterTeams.0.points_spent', 32)
            ->where('rosterTeams.0.pokemon.0.name', 'Charm')
            ->where('rosterTeams.0.pokemon.0.cost', 20)
            ->where('rosterTeams.0.pokemon.1.type2', 'Poison')
        );
});
