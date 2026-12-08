<?php

use App\Models\User;
use App\Modules\Draft\Models\DraftConfig;
use App\Modules\League\Enums\LeagueStatus;
use App\Modules\League\Models\League;
use App\Modules\Matches\Models\MatchConfig;
use App\Modules\Matches\Models\Pool;
use App\Modules\Matches\Models\Set;
use App\Modules\Playoffs\Models\Playoff;
use App\Modules\Playoffs\Models\PlayoffMatch;
use App\Modules\Teams\Models\Team;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Notification;

uses(\Illuminate\Foundation\Testing\RefreshDatabase::class);

/**
 * A four-team league in the playoffs with a generated bracket (two semis, finals, bronze).
 *
 * @return array{league: League, owner: User, playoff: Playoff}
 */
function makeLeagueWithLivePlayoffBracket(): array
{
    $owner = User::factory()->create();

    $league = League::create([
        'name' => 'Playoff Match Page League',
        'status' => LeagueStatus::Playoffs->value,
        'draft_points' => 80,
        'league_owner' => $owner->id,
        'maximum_teams' => 10,
    ]);

    DraftConfig::create([
        'league_id' => $league->id,
        'draft_date' => '2026-04-01',
        'draft_points' => 80,
        'ban_enabled' => false,
    ]);

    $matchConfig = MatchConfig::create(['league_id' => $league->id, 'number_of_pools' => 1, 'enforce_round_count' => false]);
    $pool = Pool::create(['league_id' => $league->id, 'match_config_id' => $matchConfig->id]);

    foreach (User::factory()->count(4)->create() as $i => $user) {
        Team::create([
            'league_id' => $league->id,
            'user_id' => $user->id,
            'name' => 'Team '.($i + 1),
            'pick_position' => $i + 1,
            'draft_points' => 80,
            'seed' => $i,
            'admin_flag' => 0,
            'pool_id' => $pool->id,
            'victory_points' => 0,
            'set_wins' => 0,
            'set_losses' => 0,
            'game_wins' => 0,
            'game_losses' => 0,
        ]);
    }

    test()->actingAs($owner)->get(route('leagues.admin.playoffs', $league));
    test()->actingAs($owner)->post(route('leagues.admin.playoffs.generate', $league))->assertSessionHasNoErrors();

    $playoff = Playoff::query()->where('league_id', $league->id)->firstOrFail();

    return ['league' => $league, 'owner' => $owner, 'playoff' => $playoff];
}

function playoffMatchInSlot(Playoff $playoff, string $slot): PlayoffMatch
{
    return PlayoffMatch::query()->where('playoff_id', $playoff->id)->where('slot', $slot)->firstOrFail();
}

/**
 * @return array<string, mixed>
 */
function playoffSetScorePayload(Set $set, int $team1Score, int $team2Score): array
{
    return [
        'command' => 'update',
        'set_id' => $set->id,
        'team1_id' => $set->team1_id,
        'team2_id' => $set->team2_id,
        'team1_score' => $team1Score,
        'team2_score' => $team2Score,
    ];
}

beforeEach(function () {
    Notification::fake();
    Event::fake();
});

it('gives each playoff match with both teams a match page, kept out of the regular-season schedule', function () {
    ['playoff' => $playoff, 'league' => $league] = makeLeagueWithLivePlayoffBracket();

    $semi = playoffMatchInSlot($playoff, 'r0-0');
    $set = Set::query()->where('playoff_match_id', $semi->id)->firstOrFail();

    expect((int) $set->team1_id)->toBe((int) $semi->team1_id)
        ->and((int) $set->team2_id)->toBe((int) $semi->team2_id)
        ->and($set->status)->toBe(1)
        ->and(Set::query()->where('playoff_match_id', playoffMatchInSlot($playoff, 'r1-0')->id)->exists())->toBeFalse()
        ->and(Set::query()->regularSeason()->where('league_id', $league->id)->count())->toBe(0);
});

it('advances the bracket when coaches report and confirm a playoff match, without touching standings', function () {
    ['playoff' => $playoff] = makeLeagueWithLivePlayoffBracket();

    $semi = playoffMatchInSlot($playoff, 'r0-0');
    $set = Set::query()->where('playoff_match_id', $semi->id)->firstOrFail();
    $coach1 = Team::query()->findOrFail($set->team1_id)->user;
    $coach2 = Team::query()->findOrFail($set->team2_id)->user;

    $this->actingAs($coach1)->put('/match', playoffSetScorePayload($set, 2, 1));
    expect($semi->fresh()->winner_team_id)->toBeNull();

    $this->actingAs($coach2)->put('/match', playoffSetScorePayload($set, 2, 1));

    $semi->refresh();
    expect((int) $semi->winner_team_id)->toBe((int) $set->team1_id)
        ->and($semi->team1_score)->toBe(2)
        ->and($set->fresh()->status)->toBe(0)
        ->and(Team::query()->findOrFail($set->team1_id)->victory_points)->toBe(0)
        ->and(Team::query()->findOrFail($set->team1_id)->set_wins)->toBe(0);

    $finals = playoffMatchInSlot($playoff, 'r1-0');
    expect(in_array((int) $set->team1_id, [(int) $finals->team1_id, (int) $finals->team2_id], true))->toBeTrue();
});

it('marks the match page complete when an admin records the result on the playoffs page', function () {
    ['playoff' => $playoff, 'league' => $league, 'owner' => $owner] = makeLeagueWithLivePlayoffBracket();

    $semi = playoffMatchInSlot($playoff, 'r0-1');

    $this->actingAs($owner)->post(route('leagues.admin.playoffs.record', $league), [
        'playoff_match_id' => $semi->id,
        'team1_score' => 0,
        'team2_score' => 2,
    ])->assertSessionHasNoErrors();

    $set = Set::query()->where('playoff_match_id', $semi->id)->firstOrFail();
    expect($set->status)->toBe(0)
        ->and((int) $set->winner_id)->toBe((int) $semi->team2_id);
});

it('rolls the bracket back when an admin reopens a playoff match page', function () {
    ['playoff' => $playoff, 'owner' => $owner] = makeLeagueWithLivePlayoffBracket();

    $semi = playoffMatchInSlot($playoff, 'r0-0');
    $set = Set::query()->where('playoff_match_id', $semi->id)->firstOrFail();

    $this->actingAs($owner)->put('/match', playoffSetScorePayload($set, 2, 0));
    expect($semi->fresh()->winner_team_id)->not->toBeNull();

    $this->actingAs($owner)->put('/match', ['command' => 'reopen', 'set_id' => $set->id]);

    expect($semi->fresh()->winner_team_id)->toBeNull()
        ->and($set->fresh()->status)->toBe(1);
});

it('labels the match page with the playoff stage', function () {
    ['playoff' => $playoff, 'owner' => $owner] = makeLeagueWithLivePlayoffBracket();

    $set = Set::query()->where('playoff_match_id', playoffMatchInSlot($playoff, 'r0-0')->id)->firstOrFail();

    $this->actingAs($owner)
        ->get(route('sets.show', ['set_id' => $set->id]))
        ->assertOk()
        ->assertInertia(fn ($page) => $page->where('playoffStage', 'Semifinals'));
});
