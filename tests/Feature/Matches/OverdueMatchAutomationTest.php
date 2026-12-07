<?php

use App\Models\User;
use App\Modules\League\Enums\LeagueStatus;
use App\Modules\League\Models\League;
use App\Modules\Matches\Models\MatchConfig;
use App\Modules\Matches\Models\Pool;
use App\Modules\Matches\Models\Set;
use App\Modules\Teams\Models\Team;
use App\Notifications\OverdueMatchesDigestNotification;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia;

uses(\Illuminate\Foundation\Testing\RefreshDatabase::class);

/**
 * Weekly league starting Mon 2026-06-01: round 1 is due Sun 2026-06-07 23:59 ET.
 *
 * @return array{owner: User, league: League, matchConfig: MatchConfig, pool: Pool, team1: Team, team2: Team, set: Set}
 */
function makeOverdueLeague(array $leagueOverrides = []): array
{
    $owner = User::factory()->create(['discord_id' => '111']);

    $league = League::create(array_merge([
        'name' => 'Overdue League',
        'status' => LeagueStatus::RegularSeason->value,
        'league_owner' => $owner->id,
        'set_start_date' => '2026-06-01',
        'discord_webhook_url' => 'https://discord.com/api/webhooks/test/token',
    ], $leagueOverrides));

    $matchConfig = MatchConfig::create([
        'league_id' => $league->id,
        'number_of_pools' => 1,
        'frequency_type' => 2,
        'frequency_value' => 1,
        'status' => 1,
    ]);

    $pool = Pool::create(['league_id' => $league->id, 'match_config_id' => $matchConfig->id, 'status' => 1]);

    $makeTeam = fn (string $name, int $position) => Team::create([
        'name' => $name,
        'league_id' => $league->id,
        'user_id' => User::factory()->create()->id,
        'pool_id' => $pool->id,
        'pick_position' => $position,
        'draft_points' => 100,
        'victory_points' => 0,
        'set_wins' => 0,
        'set_losses' => 0,
        'game_wins' => 0,
        'game_losses' => 0,
    ]);

    $team1 = $makeTeam('Team Alpha', 1);
    $team2 = $makeTeam('Team Beta', 2);

    $set = Set::create([
        'league_id' => $league->id,
        'pool_id' => $pool->id,
        'round' => 1,
        'team1_id' => $team1->id,
        'team2_id' => $team2->id,
        'status' => 1,
    ]);

    Set::create([
        'league_id' => $league->id,
        'pool_id' => $pool->id,
        'round' => 2,
        'team1_id' => $team2->id,
        'team2_id' => $team1->id,
        'status' => 1,
    ]);

    return compact('owner', 'league', 'matchConfig', 'pool', 'team1', 'team2', 'set');
}

afterEach(function (): void {
    Carbon::setTestNow();
});

it('defaults the grace period to two days', function () {
    ['matchConfig' => $matchConfig] = makeOverdueLeague();

    expect($matchConfig->fresh()->overdue_grace_days)->toBe(2);
});

it('does not flag a set that is still inside its grace period', function () {
    Notification::fake();
    Carbon::setTestNow(Carbon::parse('2026-06-09 12:00:00', 'America/New_York'));
    ['set' => $set] = makeOverdueLeague();

    $this->artisan('matches:flag-overdue')->assertSuccessful();

    expect($set->fresh()->overdue_at)->toBeNull();
    Notification::assertNothingSent();
});

it('flags sets past deadline plus grace and sends one admin digest', function () {
    Notification::fake();
    Carbon::setTestNow(Carbon::parse('2026-06-10 00:30:00', 'America/New_York'));
    ['league' => $league, 'set' => $set] = makeOverdueLeague();

    $this->artisan('matches:flag-overdue')
        ->expectsOutputToContain("League {$league->id}: flagged 1 overdue match.")
        ->assertSuccessful();

    expect($set->fresh()->overdue_at)->not->toBeNull();

    Notification::assertSentTo($league, OverdueMatchesDigestNotification::class, function (OverdueMatchesDigestNotification $notification) use ($league, $set): bool {
        $message = $notification->toDiscord($league);

        return $notification->overdueSets->count() === 1
            && $notification->overdueSets->first()['set']->is($set)
            && $notification->adminDiscordIds === ['111']
            && $message['content'] === '<@111>'
            && str_contains($message['embeds'][0]['description'], '/admin/overdue-matches');
    });
});

it('does not send a second digest for sets already flagged', function () {
    Notification::fake();
    Carbon::setTestNow(Carbon::parse('2026-06-10 00:30:00', 'America/New_York'));
    ['league' => $league] = makeOverdueLeague();

    $this->artisan('matches:flag-overdue')->assertSuccessful();
    $this->artisan('matches:flag-overdue')->expectsOutput('No newly overdue matches.')->assertSuccessful();

    Notification::assertSentToTimes($league, OverdueMatchesDigestNotification::class, 1);
});

it('respects a custom grace period', function () {
    Notification::fake();
    Carbon::setTestNow(Carbon::parse('2026-06-10 00:30:00', 'America/New_York'));
    ['matchConfig' => $matchConfig, 'set' => $set] = makeOverdueLeague();
    $matchConfig->update(['overdue_grace_days' => 5]);

    $this->artisan('matches:flag-overdue')->assertSuccessful();

    expect($set->fresh()->overdue_at)->toBeNull();
});

it('ignores leagues that are not in the regular season', function () {
    Notification::fake();
    Carbon::setTestNow(Carbon::parse('2026-06-20 00:30:00', 'America/New_York'));
    ['set' => $set] = makeOverdueLeague(['status' => LeagueStatus::Playoffs->value]);

    $this->artisan('matches:flag-overdue')->assertSuccessful();

    expect($set->fresh()->overdue_at)->toBeNull();
});

it('uses the season end date as the final round deadline', function () {
    Notification::fake();
    Carbon::setTestNow(Carbon::parse('2026-06-17 00:30:00', 'America/New_York'));
    ['league' => $league] = makeOverdueLeague(['set_end_date' => '2026-06-30']);

    $this->artisan('matches:flag-overdue')->assertSuccessful();

    $flaggedRounds = Set::query()->where('league_id', $league->id)->whereNotNull('overdue_at')->pluck('round')->all();
    expect($flaggedRounds)->toBe([1]);
});

it('shows late sets on the admin page', function () {
    Carbon::setTestNow(Carbon::parse('2026-06-09 12:00:00', 'America/New_York'));
    ['owner' => $owner, 'league' => $league, 'set' => $set] = makeOverdueLeague();

    $this->actingAs($owner)
        ->get(route('leagues.admin.overdue-matches', $league))
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->component('league/admin/OverdueMatches')
            ->where('graceDays', 2)
            ->where('automationActive', true)
            ->has('lateSets', 1)
            ->where('lateSets.0.id', $set->id)
            ->where('lateSets.0.overdue_at', null));
});

it('blocks non-admins from the overdue admin page and actions', function () {
    ['league' => $league, 'set' => $set, 'team1' => $team1] = makeOverdueLeague();
    $outsider = User::factory()->create();

    $this->actingAs($outsider)->get(route('leagues.admin.overdue-matches', $league))->assertForbidden();
    $this->actingAs($outsider)
        ->post(route('leagues.admin.overdue-matches.forfeit', $league), ['set_id' => $set->id, 'winner_team_id' => $team1->id])
        ->assertForbidden();

    expect((int) $set->fresh()->status)->toBe(1);
});

it('awards a forfeit as a 2-0 win and updates standings', function () {
    Notification::fake();
    ['owner' => $owner, 'league' => $league, 'set' => $set, 'team1' => $team1, 'team2' => $team2] = makeOverdueLeague();

    $this->actingAs($owner)
        ->post(route('leagues.admin.overdue-matches.forfeit', $league), ['set_id' => $set->id, 'winner_team_id' => $team2->id])
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    $set->refresh();
    expect((int) $set->status)->toBe(0)
        ->and((int) $set->winner_id)->toBe($team2->id)
        ->and((int) $set->forfeit_team_id)->toBe($team1->id)
        ->and((int) $set->team1_score)->toBe(0)
        ->and((int) $set->team2_score)->toBe(2);

    expect($team2->fresh())
        ->victory_points->toBe(3)
        ->set_wins->toBe(1)
        ->game_wins->toBe(2);
    expect($team1->fresh())
        ->set_losses->toBe(1)
        ->game_losses->toBe(2);
});

it('rejects a forfeit winner who is not in the match', function () {
    ['owner' => $owner, 'league' => $league, 'set' => $set] = makeOverdueLeague();
    $otherTeamId = Team::query()->max('id') + 100;

    $this->actingAs($owner)
        ->post(route('leagues.admin.overdue-matches.forfeit', $league), ['set_id' => $set->id, 'winner_team_id' => $otherTeamId])
        ->assertSessionHasErrors(['winner_team_id']);

    expect((int) $set->fresh()->status)->toBe(1);
});

it('rejects a forfeit on a set from another league', function () {
    ['owner' => $owner, 'league' => $league] = makeOverdueLeague();
    ['set' => $foreignSet, 'team1' => $foreignTeam] = makeOverdueLeague();

    $this->actingAs($owner)
        ->post(route('leagues.admin.overdue-matches.forfeit', $league), ['set_id' => $foreignSet->id, 'winner_team_id' => $foreignTeam->id])
        ->assertSessionHasErrors(['set_id']);

    expect((int) $foreignSet->fresh()->status)->toBe(1);
});

it('clears the forfeit marker when a forfeited set is reopened', function () {
    Notification::fake();
    ['owner' => $owner, 'league' => $league, 'set' => $set, 'team1' => $team1] = makeOverdueLeague();

    $this->actingAs($owner)
        ->post(route('leagues.admin.overdue-matches.forfeit', $league), ['set_id' => $set->id, 'winner_team_id' => $team1->id]);
    $this->actingAs($owner)
        ->post(route('leagues.admin.reopen-match.store', $league), ['match_reference' => (string) $set->id])
        ->assertSessionHasNoErrors();

    $set->refresh();
    expect((int) $set->status)->toBe(1)
        ->and($set->forfeit_team_id)->toBeNull()
        ->and($team1->fresh()->victory_points)->toBe(0);
});

it('extends an overdue deadline and clears the flag', function () {
    Notification::fake();
    Carbon::setTestNow(Carbon::parse('2026-06-10 12:00:00', 'America/New_York'));
    ['owner' => $owner, 'league' => $league, 'set' => $set] = makeOverdueLeague();
    $this->artisan('matches:flag-overdue');

    $this->actingAs($owner)
        ->post(route('leagues.admin.overdue-matches.extend', $league), ['set_id' => $set->id, 'days' => 3])
        ->assertSessionHasNoErrors();

    $set->refresh();
    expect($set->overdue_at)->toBeNull()
        ->and($set->deadline_at->copy()->setTimezone('America/New_York')->toDateString())->toBe('2026-06-13');

    $this->artisan('matches:flag-overdue');
    expect($set->fresh()->overdue_at)->toBeNull();
});

it('extends from the current deadline when it is still in the future', function () {
    Carbon::setTestNow(Carbon::parse('2026-06-03 12:00:00', 'America/New_York'));
    ['owner' => $owner, 'league' => $league, 'set' => $set] = makeOverdueLeague();

    $this->actingAs($owner)
        ->post(route('leagues.admin.overdue-matches.extend', $league), ['set_id' => $set->id, 'days' => 2])
        ->assertSessionHasNoErrors();

    expect($set->fresh()->deadline_at->copy()->setTimezone('America/New_York')->toDateString())->toBe('2026-06-09');
});

it('validates extension length', function (int $days) {
    ['owner' => $owner, 'league' => $league, 'set' => $set] = makeOverdueLeague();

    $this->actingAs($owner)
        ->post(route('leagues.admin.overdue-matches.extend', $league), ['set_id' => $set->id, 'days' => $days])
        ->assertSessionHasErrors(['days']);
})->with([0, 31]);

it('updates the grace period', function () {
    ['owner' => $owner, 'league' => $league, 'matchConfig' => $matchConfig] = makeOverdueLeague();

    $this->actingAs($owner)
        ->patch(route('leagues.admin.overdue-matches.grace-days', $league), ['grace_days' => 4])
        ->assertSessionHasNoErrors();

    expect($matchConfig->fresh()->overdue_grace_days)->toBe(4);
});

it('schedules the overdue sweep nightly', function () {
    $this->artisan('schedule:list')
        ->expectsOutputToContain('matches:flag-overdue')
        ->assertSuccessful();
});
