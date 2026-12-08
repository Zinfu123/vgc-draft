<?php

use App\Models\User;
use App\Modules\League\Enums\LeagueStatus;
use App\Modules\League\Models\League;
use App\Modules\Matches\Models\MatchConfig;
use App\Modules\Matches\Models\Pool;
use App\Modules\Matches\Models\Set;
use App\Modules\Teams\Models\Team;
use App\Notifications\MatchResultNotification;
use App\Notifications\MatchResultReportedNotification;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Notification;

uses(\Illuminate\Foundation\Testing\RefreshDatabase::class);

/**
 * @return array{owner: User, coach1: User, coach2: User, league: League, team1: Team, team2: Team, set: Set}
 */
function makeConfirmationSet(): array
{
    $owner = User::factory()->create();
    $coach1 = User::factory()->create();
    $coach2 = User::factory()->create();

    $league = League::create([
        'name' => 'Confirmation League',
        'status' => LeagueStatus::RegularSeason->value,
        'league_owner' => $owner->id,
        'discord_webhook_url' => 'https://discord.com/api/webhooks/main/token',
    ]);

    $matchConfig = MatchConfig::create(['league_id' => $league->id, 'number_of_pools' => 1]);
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

    $team1 = Team::create($teamAttributes($coach1, 'Team Alpha', 1));
    $team2 = Team::create($teamAttributes($coach2, 'Team Beta', 2));

    $set = Set::create([
        'league_id' => $league->id,
        'pool_id' => $pool->id,
        'round' => 1,
        'team1_id' => $team1->id,
        'team2_id' => $team2->id,
        'status' => 1,
    ]);

    return compact('owner', 'coach1', 'coach2', 'league', 'team1', 'team2', 'set');
}

/**
 * @param  array{set: Set, team1: Team, team2: Team}  $data
 * @return array<string, mixed>
 */
function confirmationScorePayload(array $data, int $team1Score, int $team2Score): array
{
    return [
        'command' => 'update',
        'set_id' => $data['set']->id,
        'team1_id' => $data['team1']->id,
        'team2_id' => $data['team2']->id,
        'team1_score' => $team1Score,
        'team2_score' => $team2Score,
    ];
}

beforeEach(function () {
    Notification::fake();
    Event::fake();
});

it('holds a coach score until the opponent confirms and pings the opponent', function () {
    $data = makeConfirmationSet();

    $this->actingAs($data['coach1'])
        ->put('/match', confirmationScorePayload($data, 2, 1))
        ->assertRedirect(route('sets.show', ['set_id' => $data['set']->id]))
        ->assertSessionHas('success');

    $set = $data['set']->fresh();
    expect($set->status)->toBe(1)
        ->and($set->winner_id)->toBeNull()
        ->and($set->reported_by_team_id)->toBe($data['team1']->id)
        ->and($set->reported_team1_score)->toBe(2)
        ->and($set->reported_team2_score)->toBe(1)
        ->and($set->reported_at)->not->toBeNull()
        ->and($data['team1']->fresh()->victory_points)->toBe(0);

    Notification::assertSentTo($data['league'], MatchResultReportedNotification::class);
    Notification::assertNotSentTo($data['league'], MatchResultNotification::class);
});

it('completes the set when the opponent confirms the same score', function () {
    $data = makeConfirmationSet();

    $this->actingAs($data['coach1'])->put('/match', confirmationScorePayload($data, 2, 1));
    $this->actingAs($data['coach2'])->put('/match', confirmationScorePayload($data, 2, 1));

    $set = $data['set']->fresh();
    expect($set->status)->toBe(0)
        ->and($set->winner_id)->toBe($data['team1']->id)
        ->and($set->reported_by_team_id)->toBeNull()
        ->and($data['team1']->fresh()->victory_points)->toBe(2)
        ->and($data['team2']->fresh()->victory_points)->toBe(1);

    Notification::assertSentTo($data['league'], MatchResultNotification::class);
});

it('sends a corrected score back when the opponent disagrees', function () {
    $data = makeConfirmationSet();

    $this->actingAs($data['coach1'])->put('/match', confirmationScorePayload($data, 2, 1));
    $this->actingAs($data['coach2'])->put('/match', confirmationScorePayload($data, 1, 2));

    $set = $data['set']->fresh();
    expect($set->status)->toBe(1)
        ->and($set->reported_by_team_id)->toBe($data['team2']->id)
        ->and($set->reported_team1_score)->toBe(1)
        ->and($set->reported_team2_score)->toBe(2);
});

it('does not let a coach confirm their own report', function () {
    $data = makeConfirmationSet();

    $this->actingAs($data['coach1'])->put('/match', confirmationScorePayload($data, 2, 0));
    $this->actingAs($data['coach1'])->put('/match', confirmationScorePayload($data, 2, 0));

    expect($data['set']->fresh()->status)->toBe(1);
});

it('records a league admin score straight away when they are not playing in the set', function () {
    $data = makeConfirmationSet();

    $this->actingAs($data['owner'])->put('/match', confirmationScorePayload($data, 0, 2));

    $set = $data['set']->fresh();
    expect($set->status)->toBe(0)
        ->and($set->winner_id)->toBe($data['team2']->id);
});

it('auto-confirms a report after 24 hours but not before', function () {
    $data = makeConfirmationSet();

    $this->actingAs($data['coach1'])->put('/match', confirmationScorePayload($data, 2, 0));

    $this->artisan('matches:confirm-reported-results')->assertSuccessful();
    expect($data['set']->fresh()->status)->toBe(1);

    $this->travel(25)->hours();

    $this->artisan('matches:confirm-reported-results')->assertSuccessful();

    $set = $data['set']->fresh();
    expect($set->status)->toBe(0)
        ->and($set->team1_score)->toBe(2)
        ->and($set->team2_score)->toBe(0)
        ->and($set->winner_id)->toBe($data['team1']->id)
        ->and($data['team1']->fresh()->victory_points)->toBe(3);
});

it('saves replay links in the order the games were played', function () {
    \Illuminate\Support\Facades\Http::fake(['*' => \Illuminate\Support\Facades\Http::response('', 404)]);
    $data = makeConfirmationSet();

    $this->actingAs($data['coach1'])->put(route('sets.update-replays'), [
        'set_id' => $data['set']->id,
        'replay1' => 'https://replay.pokemonshowdown.com/gen9vgc2025regi-2400000300',
        'replay2' => 'https://replay.pokemonshowdown.com/gen9vgc2025regi-2400000100-abc123pw',
        'replay3' => 'https://replay.pokemonshowdown.com/gen9vgc2025regi-2400000200',
    ]);

    $set = $data['set']->fresh();
    expect($set->replay1)->toBe('https://replay.pokemonshowdown.com/gen9vgc2025regi-2400000100-abc123pw')
        ->and($set->replay2)->toBe('https://replay.pokemonshowdown.com/gen9vgc2025regi-2400000200')
        ->and($set->replay3)->toBe('https://replay.pokemonshowdown.com/gen9vgc2025regi-2400000300');
});

it('includes the replay links in the result post', function () {
    $data = makeConfirmationSet();
    $set = $data['set'];
    $set->forceFill([
        'team1_score' => 2,
        'team2_score' => 1,
        'winner_id' => $data['team1']->id,
        'replay1' => 'https://replay.pokemonshowdown.com/gen9-g1',
        'replay2' => 'https://replay.pokemonshowdown.com/gen9-g2',
    ])->save();
    $set->load(['team1', 'team2']);

    $description = (new MatchResultNotification($set))->toDiscord($data['league'])['embeds'][0]['description'];

    expect($description)->toContain('Game 1: https://replay.pokemonshowdown.com/gen9-g1')
        ->and($description)->toContain('Game 2: https://replay.pokemonshowdown.com/gen9-g2');
});
