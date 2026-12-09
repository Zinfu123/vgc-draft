<?php

use App\Models\User;
use App\Modules\Draft\Models\DraftConfig;
use App\Modules\Draft\Models\DraftPlan;
use App\Modules\Draft\Models\DraftWishlistItem;
use App\Modules\League\Enums\LeagueStatus;
use App\Modules\League\Models\League;
use App\Modules\League\Models\LeaguePokemon;
use App\Modules\Pokedex\Models\Pokedex;
use App\Modules\Pokedex\Models\VersionGroup;
use App\Modules\Teams\Models\Team;

uses(\Illuminate\Foundation\Testing\RefreshDatabase::class);

/**
 * @return array{league: League, coach: User, team: Team, rivalTeam: Team, free: LeaguePokemon, cheap: LeaguePokemon, taken: LeaguePokemon, mine: LeaguePokemon}
 */
function createDraftPlannerScenario(): array
{
    $owner = User::factory()->create();
    $coach = User::factory()->create();
    $rival = User::factory()->create();

    $league = League::create([
        'name' => 'Planner League',
        'status' => LeagueStatus::Staging->value,
        'league_owner' => $owner->id,
    ]);

    DraftConfig::create([
        'league_id' => $league->id,
        'draft_date' => now()->addDay(),
        'draft_points' => 60,
        'ban_enabled' => false,
        'minimum_drafts' => 6,
    ]);

    $makeTeam = fn (User $user, string $name, int $position): Team => Team::create([
        'name' => $name,
        'league_id' => $league->id,
        'user_id' => $user->id,
        'admin_flag' => 0,
        'pick_position' => $position,
        'seed' => $position,
        'draft_points' => 60,
        'victory_points' => 0,
        'set_wins' => 0,
        'set_losses' => 0,
        'game_wins' => 0,
        'game_losses' => 0,
        'trades' => 3,
    ]);

    $team = $makeTeam($coach, 'Planners', 1);
    $rivalTeam = $makeTeam($rival, 'Rivals', 2);

    $dexOffset = Pokedex::query()->count();
    $makeMon = function (string $name, int $cost, ?int $draftedBy, int $dex) use ($league, $dexOffset): LeaguePokemon {
        $pokedex = Pokedex::create(['nationaldex_id' => $dex + $dexOffset, 'name' => $name, 'type1' => 'Water']);

        return LeaguePokemon::create([
            'league_id' => $league->id,
            'pokedex_id' => $pokedex->id,
            'name' => $name,
            'cost' => $cost,
            'drafted_by' => $draftedBy,
            'is_drafted' => $draftedBy !== null,
        ]);
    };

    return [
        'league' => $league,
        'coach' => $coach,
        'team' => $team,
        'rivalTeam' => $rivalTeam,
        'free' => $makeMon('PlanFree', 20, null, 9101),
        'cheap' => $makeMon('PlanCheap', 5, null, 9102),
        'taken' => $makeMon('PlanTaken', 15, $rivalTeam->id, 9103),
        'mine' => $makeMon('PlanMine', 10, $team->id, 9104),
    ];
}

it('shows the planner with pool status, budget and battle data', function () {
    $s = createDraftPlannerScenario();
    $versionGroup = VersionGroup::query()->where('slug', 'scarlet-violet')->firstOrFail();
    seedShowdownVersionData($s['free']->pokedex_id, $versionGroup->id, ['spe' => 95], [], ['tailwind']);

    $this->actingAs($s['coach'])
        ->get(route('leagues.draft-planner', ['league' => $s['league']->id]))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('league/LeagueDraftPlanner')
            ->where('budget.points', 60)
            ->where('budget.minimum_picks', 6)
            ->where('speed_stat_system', 'ev')
            ->has('pool', 4)
            ->where('pool.0.league_pokemon_id', $s['free']->id)
            ->where('pool.0.status', 'available')
            ->where('pool.0.base_speed', 95)
            ->where('pool.0.support', ['tailwind'])
            ->where('pool.1.status', 'taken')
            ->where('pool.2.status', 'mine')
            ->has('plans', 0)
            ->has('leagueShell'));
});

it('forbids the planner for users without a team in the league', function () {
    $s = createDraftPlannerScenario();

    $this->actingAs(User::factory()->create())
        ->get(route('leagues.draft-planner', ['league' => $s['league']->id]))
        ->assertForbidden();
});

it('creates, updates and deletes a plan', function () {
    $s = createDraftPlannerScenario();
    $this->actingAs($s['coach']);

    $this->post(route('leagues.draft-planner.store', ['league' => $s['league']->id]), [
        'name' => 'Rain',
        'league_pokemon_ids' => [$s['free']->id, $s['mine']->id],
        'notes' => 'Lead with the free one',
    ])->assertRedirect();

    $plan = DraftPlan::query()->where('team_id', $s['team']->id)->sole();
    expect($plan->name)->toBe('Rain')
        ->and($plan->league_pokemon_ids)->toBe([$s['free']->id, $s['mine']->id]);

    $this->put(route('leagues.draft-planner.update', ['league' => $s['league']->id, 'plan' => $plan->id]), [
        'name' => 'Rain v2',
        'league_pokemon_ids' => [$s['cheap']->id],
        'notes' => null,
    ])->assertRedirect(route('leagues.draft-planner', ['league' => $s['league']->id, 'plan' => $plan->id]));

    expect($plan->fresh()->name)->toBe('Rain v2')
        ->and($plan->fresh()->league_pokemon_ids)->toBe([$s['cheap']->id]);

    $this->delete(route('leagues.draft-planner.destroy', ['league' => $s['league']->id, 'plan' => $plan->id]))->assertRedirect();
    expect(DraftPlan::query()->count())->toBe(0);
});

it('rejects plans with pokemon from another league', function () {
    $s = createDraftPlannerScenario();
    $other = createDraftPlannerScenario();

    $this->actingAs($s['coach'])
        ->post(route('leagues.draft-planner.store', ['league' => $s['league']->id]), [
            'name' => 'Sneaky',
            'league_pokemon_ids' => [$other['free']->id],
        ])
        ->assertSessionHasErrors('league_pokemon_ids');

    expect(DraftPlan::query()->count())->toBe(0);
});

it('does not let another coach edit or delete a plan', function () {
    $s = createDraftPlannerScenario();
    $plan = DraftPlan::query()->create(['team_id' => $s['team']->id, 'name' => 'Mine', 'league_pokemon_ids' => []]);

    $this->actingAs(User::query()->findOrFail($s['rivalTeam']->user_id))
        ->delete(route('leagues.draft-planner.destroy', ['league' => $s['league']->id, 'plan' => $plan->id]))
        ->assertNotFound();

    expect($plan->fresh())->not->toBeNull();
});

it('copies a plan’s available pokemon to the end of the wishlist', function () {
    $s = createDraftPlannerScenario();
    DraftWishlistItem::query()->create(['team_id' => $s['team']->id, 'league_pokemon_id' => $s['cheap']->id, 'sort_order' => 0]);
    $plan = DraftPlan::query()->create([
        'team_id' => $s['team']->id,
        'name' => 'Copy me',
        'league_pokemon_ids' => [$s['cheap']->id, $s['taken']->id, $s['free']->id],
    ]);

    $this->actingAs($s['coach'])
        ->post(route('leagues.draft-planner.wishlist', ['league' => $s['league']->id, 'plan' => $plan->id]))
        ->assertRedirect()
        ->assertSessionHas('success', 'Added 1 Pokémon to your wishlist.');

    expect(DraftWishlistItem::query()->where('team_id', $s['team']->id)->orderBy('sort_order')->pluck('league_pokemon_id')->all())
        ->toBe([$s['cheap']->id, $s['free']->id]);
});
