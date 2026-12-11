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
use Illuminate\Support\Facades\Cache;

uses(\Illuminate\Foundation\Testing\RefreshDatabase::class);

/**
 * @return array{league: League, pool: Pool}
 */
function careerLeague(string $name, User $owner, LeagueStatus $status, ?User $winner = null): array
{
    $league = League::create([
        'name' => $name,
        'status' => $status->value,
        'league_owner' => $owner->id,
        'winner' => $winner?->id,
    ]);
    $matchConfig = MatchConfig::create(['league_id' => $league->id, 'number_of_pools' => 1, 'status' => 1]);
    $pool = Pool::create(['league_id' => $league->id, 'match_config_id' => $matchConfig->id, 'status' => 1]);

    return ['league' => $league, 'pool' => $pool];
}

function careerTeam(array $league, User $user, string $name): Team
{
    return Team::create([
        'name' => $name,
        'league_id' => $league['league']->id,
        'user_id' => $user->id,
        'pick_position' => 1,
        'seed' => 1,
        'pool_id' => $league['pool']->id,
        'draft_points' => 100,
    ]);
}

function careerSet(array $league, Team $team1, Team $team2, int $score1, int $score2, int $round = 1): Set
{
    return Set::create([
        'league_id' => $league['league']->id,
        'pool_id' => $league['pool']->id,
        'round' => $round,
        'team1_id' => $team1->id,
        'team2_id' => $team2->id,
        'status' => 0,
        'team1_score' => $score1,
        'team2_score' => $score2,
        'winner_id' => $score1 > $score2 ? $team1->id : $team2->id,
    ]);
}

/**
 * @return array{ash: User, gary: User, dex: Pokedex}
 */
function careerScenario(): array
{
    Cache::flush();
    $owner = User::factory()->create();
    $ash = User::factory()->create(['name' => 'Ash']);
    $gary = User::factory()->create(['name' => 'Gary']);
    $dex = Pokedex::create(['nationaldex_id' => 25, 'name' => 'Pikachu', 'type1' => 'Electric']);

    $season1 = careerLeague('Season 1', $owner, LeagueStatus::Completed, $ash);
    $ash1 = careerTeam($season1, $ash, 'Pallet Town');
    $gary1 = careerTeam($season1, $gary, 'Rivals');
    $set = careerSet($season1, $ash1, $gary1, 2, 1);
    careerSet($season1, $gary1, $ash1, 2, 0, 2);
    SetGameResult::create([
        'set_id' => $set->id,
        'game_number' => 1,
        'p1_team_id' => $ash1->id,
        'p2_team_id' => $gary1->id,
        'winner_team_id' => $ash1->id,
        'p1_pokemon' => [$dex->id],
        'p2_pokemon' => [],
        'p1_knockouts' => [$dex->id, $dex->id],
        'p2_knockouts' => [],
        'p1_deaths' => [$dex->id],
        'p2_deaths' => [],
    ]);

    $season2 = careerLeague('Season 2', $owner, LeagueStatus::RegularSeason);
    $ash2 = careerTeam($season2, $ash, 'Pallet Again');
    $gary2 = careerTeam($season2, $gary, 'Rivals Again');
    careerSet($season2, $ash2, $gary2, 2, 0);

    $cancelled = careerLeague('Cancelled', $owner, LeagueStatus::Cancelled);
    $ash3 = careerTeam($cancelled, $ash, 'Ghost');
    $gary3 = careerTeam($cancelled, $gary, 'Ghost Rival');
    careerSet($cancelled, $gary3, $ash3, 2, 0);

    return ['ash' => $ash, 'gary' => $gary, 'dex' => $dex];
}

it('totals coach career records across leagues, skipping cancelled leagues', function () {
    $s = careerScenario();

    $this->actingAs($s['gary'])
        ->get(route('coaches.index'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('coaches/Index')
            ->has('coaches', 2)
            ->where('coaches.0.user_id', $s['ash']->id)
            ->where('coaches.0.seasons', 2)
            ->where('coaches.0.titles', 1)
            ->where('coaches.0.set_wins', 2)
            ->where('coaches.0.set_losses', 1)
            ->where('coaches.0.game_wins', 4)
            ->where('coaches.0.game_losses', 3)
            ->where('coaches.0.kills', 2)
            ->where('coaches.0.faints', 1)
            ->where('coaches.1.user_id', $s['gary']->id)
            ->where('coaches.1.set_wins', 1)
            ->where('coaches.1.set_losses', 2));
});

it('ranks coaches by titles before set wins', function () {
    Cache::flush();
    $owner = User::factory()->create();
    $champ = User::factory()->create(['name' => 'Champ']);
    $grinder = User::factory()->create(['name' => 'Grinder']);

    $season1 = careerLeague('Season 1', $owner, LeagueStatus::Completed, $champ);
    $champ1 = careerTeam($season1, $champ, 'Champs');
    $grinder1 = careerTeam($season1, $grinder, 'Grinders');
    careerSet($season1, $grinder1, $champ1, 2, 0);
    careerSet($season1, $grinder1, $champ1, 2, 1, 2);

    $this->actingAs($owner)
        ->get(route('coaches.index'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('coaches.0.user_id', $champ->id)
            ->where('coaches.0.titles', 1)
            ->where('coaches.1.user_id', $grinder->id)
            ->where('coaches.1.set_wins', 2));
});

it('shows a coach career with seasons, head to head and top pokemon', function () {
    $s = careerScenario();

    $this->actingAs($s['gary'])
        ->get(route('coaches.show', $s['ash']->id))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('coaches/Show')
            ->where('coach.name', 'Ash')
            ->where('totals.titles', 1)
            ->where('totals.seasons', 2)
            ->where('totals.set_win_rate', 66.7)
            ->has('seasons', 2)
            ->where('head_to_head.0.user_id', $s['gary']->id)
            ->where('head_to_head.0.wins', 2)
            ->where('head_to_head.0.losses', 1)
            ->where('top_pokemon.0.pokedex_id', $s['dex']->id)
            ->where('top_pokemon.0.games', 1)
            ->where('top_pokemon.0.kills', 2)
            ->where('top_pokemon.0.faints', 1));
});

it('returns 404 for a user who has never coached', function () {
    $user = User::factory()->create();

    $this->actingAs($user)->get(route('coaches.show', $user->id))->assertNotFound();
});
