<?php

use App\Enums\Playoffs\PlayoffFormat;
use App\Enums\Playoffs\PlayoffStatus;
use App\Models\User;
use App\Modules\League\Enums\LeagueStatus;
use App\Modules\League\Models\League;
use App\Modules\Matches\Models\MatchConfig;
use App\Modules\Matches\Models\Pool;
use App\Modules\Matches\Models\Set;
use App\Modules\Playoffs\Models\Playoff;
use App\Modules\Teams\Models\Team;
use App\Notifications\SeasonWrappedUpNotification;
use Illuminate\Support\Facades\Notification;

uses(\Illuminate\Foundation\Testing\RefreshDatabase::class);

beforeEach(function (): void {
    Notification::fake();
});

/**
 * Teams are created strongest first: team 0 has the most victory points.
 *
 * @return array{league: League, pool: Pool, teams: list<Team>}
 */
function makeWrapUpLeague(int $teamCount = 4, bool $playoffsEnabled = false): array
{
    $owner = User::factory()->create();

    $league = League::create([
        'name' => 'Wrap Up League',
        'status' => LeagueStatus::RegularSeason->value,
        'league_owner' => $owner->id,
        'playoffs_enabled' => $playoffsEnabled,
        'set_start_date' => '2026-06-01',
        'discord_webhook_url' => 'https://discord.com/api/webhooks/test/token',
    ]);

    $matchConfig = MatchConfig::create([
        'league_id' => $league->id,
        'number_of_pools' => 1,
        'frequency_type' => 2,
        'frequency_value' => 1,
        'status' => 1,
    ]);

    $pool = Pool::create(['league_id' => $league->id, 'match_config_id' => $matchConfig->id, 'status' => 1]);

    $teams = [];
    for ($i = 0; $i < $teamCount; $i++) {
        $teams[] = Team::create([
            'name' => 'Team '.($i + 1),
            'league_id' => $league->id,
            'user_id' => User::factory()->create()->id,
            'pool_id' => $pool->id,
            'pick_position' => $i + 1,
            'draft_points' => 100,
            'victory_points' => ($teamCount - $i) * 3,
            'set_wins' => $teamCount - $i,
            'set_losses' => $i,
            'game_wins' => 0,
            'game_losses' => 0,
        ]);
    }

    Set::create([
        'league_id' => $league->id,
        'pool_id' => $pool->id,
        'round' => 1,
        'team1_id' => $teams[0]->id,
        'team2_id' => $teams[1]->id,
        'winner_id' => $teams[0]->id,
        'team1_score' => 2,
        'team2_score' => 0,
        'status' => 0,
    ]);

    return ['league' => $league, 'pool' => $pool, 'teams' => $teams];
}

it('leaves leagues with unplayed sets alone', function () {
    ['league' => $league, 'pool' => $pool, 'teams' => $teams] = makeWrapUpLeague();
    Set::create([
        'league_id' => $league->id,
        'pool_id' => $pool->id,
        'round' => 2,
        'team1_id' => $teams[2]->id,
        'team2_id' => $teams[3]->id,
        'status' => 1,
    ]);

    $this->artisan('leagues:wrap-up-seasons')
        ->expectsOutput('No leagues have finished their regular season.')
        ->assertSuccessful();

    expect($league->fresh()->status)->toBe(LeagueStatus::RegularSeason);
    Notification::assertNothingSent();
});

it('leaves leagues without any sets alone', function () {
    ['league' => $league] = makeWrapUpLeague();
    Set::query()->where('league_id', $league->id)->delete();

    $this->artisan('leagues:wrap-up-seasons')->assertSuccessful();

    expect($league->fresh()->status)->toBe(LeagueStatus::RegularSeason);
});

it('does not wait on unplayed bye sets', function () {
    ['league' => $league, 'pool' => $pool, 'teams' => $teams] = makeWrapUpLeague();
    Set::create([
        'league_id' => $league->id,
        'pool_id' => $pool->id,
        'round' => 2,
        'team1_id' => $teams[2]->id,
        'team2_id' => null,
        'is_bye' => true,
        'status' => 1,
    ]);

    $this->artisan('leagues:wrap-up-seasons')->assertSuccessful();

    expect($league->fresh()->status)->toBe(LeagueStatus::Completed);
});

it('finalizes a league without playoffs and announces the champion', function () {
    ['league' => $league, 'teams' => $teams] = makeWrapUpLeague();

    $this->artisan('leagues:wrap-up-seasons')
        ->expectsOutput("League {$league->id}: finalized: Team 1 is champion")
        ->assertSuccessful();

    $league->refresh();
    expect($league->status)->toBe(LeagueStatus::Completed)
        ->and((int) $league->winner)->toBe($teams[0]->user_id);

    Notification::assertSentTo($league, SeasonWrappedUpNotification::class, fn (SeasonWrappedUpNotification $n): bool => $n->championTeamName === 'Team 1');
});

it('breaks victory point ties by set record', function () {
    ['league' => $league, 'teams' => $teams] = makeWrapUpLeague();
    $teams[1]->update(['victory_points' => $teams[0]->victory_points, 'set_wins' => $teams[0]->set_wins + 1]);

    $this->artisan('leagues:wrap-up-seasons')->assertSuccessful();

    expect((int) $league->fresh()->winner)->toBe($teams[1]->user_id);
});

it('seeds and generates the playoff bracket, then moves the league to playoffs', function () {
    ['league' => $league, 'teams' => $teams] = makeWrapUpLeague(teamCount: 5, playoffsEnabled: true);

    $this->artisan('leagues:wrap-up-seasons')
        ->expectsOutput("League {$league->id}: playoffs started with a 4-team bracket")
        ->assertSuccessful();

    expect($league->fresh()->status)->toBe(LeagueStatus::Playoffs);

    $playoff = Playoff::query()->where('league_id', $league->id)->firstOrFail();
    expect($playoff->status)->toBe(PlayoffStatus::Active)
        ->and($playoff->bracket_size)->toBe(4)
        ->and(array_slice($playoff->seed_order, 0, 4))->toBe(collect($teams)->take(4)->pluck('id')->all())
        ->and($playoff->matches()->count())->toBeGreaterThan(0);

    Notification::assertSentTo($league, SeasonWrappedUpNotification::class, fn (SeasonWrappedUpNotification $n): bool => $n->championTeamName === null
        && $n->seededTeamNames === ['Team 1', 'Team 2', 'Team 3', 'Team 4']);
});

it('keeps a configured bracket size when enough teams qualify', function () {
    ['league' => $league] = makeWrapUpLeague(teamCount: 8, playoffsEnabled: true);
    Playoff::create([
        'league_id' => $league->id,
        'format' => PlayoffFormat::SingleElimination,
        'bracket_size' => 8,
        'status' => PlayoffStatus::Draft,
    ]);

    $this->artisan('leagues:wrap-up-seasons')->assertSuccessful();

    expect(Playoff::query()->where('league_id', $league->id)->value('bracket_size'))->toBe(8);
});

it('shrinks the bracket when fewer teams than configured are active', function () {
    ['league' => $league, 'teams' => $teams] = makeWrapUpLeague(teamCount: 6, playoffsEnabled: true);
    Playoff::create([
        'league_id' => $league->id,
        'format' => PlayoffFormat::SingleElimination,
        'bracket_size' => 8,
        'status' => PlayoffStatus::Draft,
    ]);
    $teams[5]->update(['dropped_at' => now()]);

    $this->artisan('leagues:wrap-up-seasons')->assertSuccessful();

    $playoff = Playoff::query()->where('league_id', $league->id)->firstOrFail();
    expect($playoff->bracket_size)->toBe(4)
        ->and($playoff->seed_order)->not->toContain($teams[5]->id);
});

it('does not touch a league whose playoff bracket is already active', function () {
    ['league' => $league] = makeWrapUpLeague(playoffsEnabled: true);
    Playoff::create([
        'league_id' => $league->id,
        'format' => PlayoffFormat::SingleElimination,
        'bracket_size' => 4,
        'status' => PlayoffStatus::Active,
    ]);

    $this->artisan('leagues:wrap-up-seasons')
        ->expectsOutput("League {$league->id}: skipped: playoff bracket already exists")
        ->assertSuccessful();

    expect($league->fresh()->status)->toBe(LeagueStatus::RegularSeason);
    Notification::assertNothingSent();
});

it('skips playoffs when there are not enough teams', function () {
    ['league' => $league, 'teams' => $teams] = makeWrapUpLeague(teamCount: 2, playoffsEnabled: true);
    $teams[1]->update(['dropped_at' => now()]);

    $this->artisan('leagues:wrap-up-seasons')
        ->expectsOutput("League {$league->id}: skipped: not enough teams for a playoff bracket")
        ->assertSuccessful();

    expect($league->fresh()->status)->toBe(LeagueStatus::RegularSeason);
});

it('schedules the wrap-up sweep', function () {
    $this->artisan('schedule:list')
        ->expectsOutputToContain('leagues:wrap-up-seasons')
        ->assertSuccessful();
});
