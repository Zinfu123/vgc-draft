<?php

use App\Models\User;
use App\Modules\Draft\Models\DraftConfig;
use App\Modules\Draft\Models\DraftPick;
use App\Modules\League\Enums\LeagueStatus;
use App\Modules\League\Models\League;
use App\Modules\League\Models\LeaguePokemon;
use App\Modules\Pokedex\Models\Pokedex;
use App\Modules\Teams\Models\Team;
use Illuminate\Support\Facades\Notification;

uses(Illuminate\Foundation\Testing\RefreshDatabase::class);

/**
 * @return array{league: League, owner: User, coach: User, team: Team, pokemon: LeaguePokemon}
 */
function makePickCostLeague(): array
{
    $owner = User::factory()->create();
    $coach = User::factory()->create();
    $league = League::create(['name' => 'Pick Cost League', 'status' => LeagueStatus::Staging->value, 'league_owner' => $owner->id, 'maximum_teams' => 4]);
    DraftConfig::create(['league_id' => $league->id, 'draft_date' => '2026-05-15', 'draft_points' => 30, 'minimum_drafts' => 1, 'ban_enabled' => false]);

    $team = Team::create([
        'league_id' => $league->id, 'user_id' => $coach->id, 'name' => 'Alpha', 'pick_position' => 1, 'draft_points' => 30,
        'admin_flag' => 0, 'set_wins' => 0, 'set_losses' => 0, 'game_wins' => 0, 'game_losses' => 0, 'victory_points' => 0,
    ]);
    Team::create([
        'league_id' => $league->id, 'user_id' => $owner->id, 'name' => 'Beta', 'pick_position' => 2, 'draft_points' => 30,
        'admin_flag' => 0, 'set_wins' => 0, 'set_losses' => 0, 'game_wins' => 0, 'game_losses' => 0, 'victory_points' => 0,
    ]);

    $pokedex = Pokedex::create(['nationaldex_id' => 6, 'name' => 'Charizard', 'type1' => 'Fire', 'type2' => 'Flying', 'sprite_url' => null]);
    $pokemon = LeaguePokemon::create(['league_id' => $league->id, 'pokedex_id' => $pokedex->id, 'name' => 'Charizard', 'cost' => 15, 'banned' => false, 'is_drafted' => false]);

    test()->actingAs($owner)->post(route('draft.create'), ['league_id' => $league->id]);

    return compact('league', 'owner', 'coach', 'team', 'pokemon');
}

it('charges the pool cost even when the request sends a different one', function () {
    Notification::fake();
    ['league' => $league, 'coach' => $coach, 'team' => $team, 'pokemon' => $pokemon] = makePickCostLeague();

    $this->actingAs($coach)->post(route('draft.pick'), [
        'league_id' => $league->id,
        'pokemon_id' => $pokemon->id,
        'pokemon_cost' => 0,
    ]);

    expect(DraftPick::query()->where('team_id', $team->id)->count())->toBe(1)
        ->and($team->fresh()->draft_points)->toBe(15);
});

it('refuses to draft a Pokémon from another league\'s pool', function () {
    Notification::fake();
    ['league' => $league, 'coach' => $coach, 'team' => $team, 'pokemon' => $pokemon] = makePickCostLeague();

    $otherLeague = League::create(['name' => 'Other', 'status' => LeagueStatus::Registration->value, 'league_owner' => $coach->id]);
    $foreign = LeaguePokemon::create(['league_id' => $otherLeague->id, 'pokedex_id' => $pokemon->pokedex_id, 'name' => 'Charizard', 'cost' => 1, 'banned' => false, 'is_drafted' => false]);

    $this->actingAs($coach)->post(route('draft.pick'), [
        'league_id' => $league->id,
        'pokemon_id' => $foreign->id,
        'pokemon_cost' => 1,
    ])->assertSessionHasErrors();

    expect(DraftPick::query()->where('team_id', $team->id)->count())->toBe(0)
        ->and($foreign->fresh()->is_drafted)->toBeFalsy()
        ->and($team->fresh()->draft_points)->toBe(30);
});

it('refuses a pick from a team that is not on the clock', function () {
    Notification::fake();
    ['league' => $league, 'owner' => $owner, 'pokemon' => $pokemon] = makePickCostLeague();
    $ownerTeam = Team::query()->where('league_id', $league->id)->where('user_id', $owner->id)->firstOrFail();

    $this->actingAs($owner)->post(route('draft.pick'), [
        'league_id' => $league->id,
        'pokemon_id' => $pokemon->id,
        'pokemon_cost' => 15,
    ])->assertSessionHasErrors();

    expect(DraftPick::query()->where('league_id', $league->id)->count())->toBe(0)
        ->and($ownerTeam->fresh()->draft_points)->toBe(30)
        ->and($pokemon->fresh()->is_drafted)->toBeFalsy();
});
