<?php

use App\Models\User;
use App\Modules\Draft\Actions\CreateEditDraftOrderAction;
use App\Modules\Draft\Models\Draft;
use App\Modules\Draft\Models\DraftConfig;
use App\Modules\Draft\Models\DraftOrder;
use App\Modules\Draft\Models\DraftPick;
use App\Modules\League\Enums\LeagueStatus;
use App\Modules\League\Models\League;
use App\Modules\League\Models\LeaguePokemon;
use App\Modules\Matches\Actions\CreateEditSetsAction;
use App\Modules\Matches\Models\MatchConfig;
use App\Modules\Matches\Models\Pool;
use App\Modules\Matches\Models\Set;
use App\Modules\Matches\Models\SetGameResult;
use App\Modules\Pokedex\Models\Pokedex;
use App\Modules\Teams\Models\Team;
use App\Modules\Trade\Services\TradeOperationsService;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Notification;

uses(\Illuminate\Foundation\Testing\RefreshDatabase::class);

beforeEach(function () {
    Event::fake();
    Notification::fake();
});

/**
 * @return array{league: League, team1: Team, team2: Team, coach1: User, coach2: User}
 */
function ruleSettingsLeague(LeagueStatus $status = LeagueStatus::RegularSeason, int $bestOf = 3): array
{
    $owner = User::factory()->create();
    $coach1 = User::factory()->create();
    $coach2 = User::factory()->create();

    $league = League::create(['name' => 'Rules League', 'status' => $status->value, 'league_owner' => $owner->id]);
    $matchConfig = MatchConfig::create(['league_id' => $league->id, 'number_of_pools' => 1, 'best_of' => $bestOf]);
    $pool = Pool::create(['league_id' => $league->id, 'match_config_id' => $matchConfig->id, 'status' => 1]);

    $teamAttributes = fn (User $coach, string $name, int $seed): array => [
        'name' => $name,
        'league_id' => $league->id,
        'user_id' => $coach->id,
        'admin_flag' => 0,
        'pick_position' => $seed,
        'seed' => $seed,
        'pool_id' => $pool->id,
        'draft_points' => 80,
        'victory_points' => 0,
        'set_wins' => 0,
        'set_losses' => 0,
        'game_wins' => 0,
        'game_losses' => 0,
    ];

    return [
        'league' => $league,
        'team1' => Team::create($teamAttributes($coach1, 'Team Alpha', 1)),
        'team2' => Team::create($teamAttributes($coach2, 'Team Beta', 2)),
        'coach1' => $coach1,
        'coach2' => $coach2,
    ];
}

function ruleSettingsSet(array $data): Set
{
    return Set::create([
        'league_id' => $data['league']->id,
        'pool_id' => $data['team1']->pool_id,
        'round' => 1,
        'team1_id' => $data['team1']->id,
        'team2_id' => $data['team2']->id,
        'status' => 1,
    ]);
}

it('works out wins needed and standings points for each best-of length', function () {
    expect(MatchConfig::winsNeededFor(1))->toBe(1)
        ->and(MatchConfig::winsNeededFor(3))->toBe(2)
        ->and(MatchConfig::winsNeededFor(null))->toBe(2)
        ->and(MatchConfig::isValidFinalScore(1, 0, 1))->toBeTrue()
        ->and(MatchConfig::isValidFinalScore(2, 1, 1))->toBeFalse()
        ->and(MatchConfig::isValidFinalScore(2, 1, 3))->toBeTrue()
        ->and(MatchConfig::isValidFinalScore(1, 0, 3))->toBeFalse()
        ->and(MatchConfig::victoryPointsFor(1, 0))->toBe(3)
        ->and(MatchConfig::victoryPointsFor(0, 1))->toBe(0)
        ->and(MatchConfig::victoryPointsFor(2, 1))->toBe(2)
        ->and(MatchConfig::victoryPointsFor(1, 2))->toBe(1);
});

it('accepts a 1-0 score in a best of 1 league and rejects 2-0', function () {
    $data = ruleSettingsLeague(bestOf: 1);
    $set = ruleSettingsSet($data);
    $admin = User::find($data['league']->league_owner);

    $payload = fn (int $a, int $b): array => [
        'command' => 'update',
        'set_id' => $set->id,
        'team1_id' => $data['team1']->id,
        'team2_id' => $data['team2']->id,
        'team1_score' => $a,
        'team2_score' => $b,
    ];

    $this->actingAs($admin)->put('/match', $payload(2, 0))->assertSessionHasErrors('set_result');
    expect($set->fresh()->status)->toBe(1);

    $this->actingAs($admin)->put('/match', $payload(1, 0))->assertSessionHasNoErrors();

    expect($set->fresh()->status)->toBe(0)
        ->and($data['team1']->fresh()->victory_points)->toBe(3)
        ->and($data['team1']->fresh()->game_wins)->toBe(1)
        ->and($data['team2']->fresh()->victory_points)->toBe(0);
});

it('still rejects a 1-0 score in a best of 3 league', function () {
    $data = ruleSettingsLeague();
    $set = ruleSettingsSet($data);

    $this->actingAs(User::find($data['league']->league_owner))->put('/match', [
        'command' => 'update',
        'set_id' => $set->id,
        'team1_id' => $data['team1']->id,
        'team2_id' => $data['team2']->id,
        'team1_score' => 1,
        'team2_score' => 0,
    ])->assertSessionHasErrors('set_result');
});

it('completes a best of 1 set from a single parsed replay', function () {
    $data = ruleSettingsLeague(bestOf: 1);
    $set = ruleSettingsSet($data);

    SetGameResult::create([
        'set_id' => $set->id,
        'game_number' => 1,
        'p1_team_id' => $data['team1']->id,
        'p2_team_id' => $data['team2']->id,
        'winner_team_id' => $data['team2']->id,
    ]);

    expect(app(CreateEditSetsAction::class)->completeFromReplayResults($set))->toBeTrue();

    $set->refresh();
    expect($set->status)->toBe(0)
        ->and($set->team1_score)->toBe(0)
        ->and($set->team2_score)->toBe(1)
        ->and($set->winner_id)->toBe($data['team2']->id);
});

it('stops giving a team picks once it reaches the maximum roster size', function () {
    $data = ruleSettingsLeague(LeagueStatus::Staging);
    $league = $data['league'];

    DraftConfig::create([
        'league_id' => $league->id,
        'draft_points' => 80,
        'minimum_drafts' => 1,
        'maximum_drafts' => 1,
        'ban_enabled' => false,
    ]);
    $draft = Draft::create(['league_id' => $league->id, 'status' => 1, 'round_number' => 2, 'pick_number' => 1]);

    $pokedex = Pokedex::create(['nationaldex_id' => 25, 'name' => 'Pikachu', 'type1' => 'Electric']);
    $pikachu = LeaguePokemon::create(['league_id' => $league->id, 'pokedex_id' => $pokedex->id, 'name' => 'Pikachu', 'cost' => 10, 'drafted_by' => $data['team1']->id, 'is_drafted' => 1]);
    DraftPick::create([
        'draft_id' => $draft->id,
        'team_id' => $data['team1']->id,
        'league_id' => $league->id,
        'league_pokemon_id' => $pikachu->id,
        'round_number' => 1,
        'pick_number' => 1,
    ]);

    (new CreateEditDraftOrderAction)(['league_id' => $league->id]);

    $order = DraftOrder::where('league_id', $league->id)->where('status', 1)->pluck('team_id')->all();
    expect($order)->toBe([$data['team2']->id]);
});

it('finishes the draft when every team has hit the maximum, even with points left', function () {
    $data = ruleSettingsLeague(LeagueStatus::Staging);
    $league = $data['league'];

    DraftConfig::create([
        'league_id' => $league->id,
        'draft_points' => 80,
        'minimum_drafts' => 0,
        'maximum_drafts' => 1,
        'ban_enabled' => false,
    ]);
    $draft = Draft::create(['league_id' => $league->id, 'status' => 1, 'round_number' => 2, 'pick_number' => 1]);

    foreach ([[$data['team1'], 25, 'Pikachu'], [$data['team2'], 6, 'Charizard']] as [$team, $dex, $name]) {
        $pokedex = Pokedex::create(['nationaldex_id' => $dex, 'name' => $name, 'type1' => 'Normal']);
        $pokemon = LeaguePokemon::create(['league_id' => $league->id, 'pokedex_id' => $pokedex->id, 'name' => $name, 'cost' => 10, 'drafted_by' => $team->id, 'is_drafted' => 1]);
        DraftPick::create(['draft_id' => $draft->id, 'team_id' => $team->id, 'league_id' => $league->id, 'league_pokemon_id' => $pokemon->id, 'round_number' => 1, 'pick_number' => 1]);
    }

    (new CreateEditDraftOrderAction)(['league_id' => $league->id]);

    expect($draft->fresh()->status)->toBe(0)
        ->and($league->fresh()->status)->toBe(LeagueStatus::Staging);
});

it('gives new teams the league trade limit and keeps it in step with the admin trade setter', function () {
    $data = ruleSettingsLeague();
    $league = $data['league'];
    $league->update(['trades_per_team' => 6]);

    app(TradeOperationsService::class)->setTeamTrades($league->id, 2);

    expect($league->fresh()->trades_per_team)->toBe(2)
        ->and($data['team1']->fresh()->trades)->toBe(2);
});
