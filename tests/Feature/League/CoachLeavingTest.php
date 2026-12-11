<?php

use App\Enums\Playoffs\PlayoffStatus;
use App\Models\User;
use App\Modules\League\Enums\LeagueStatus;
use App\Modules\League\Models\League;
use App\Modules\League\Models\LeaguePokemon;
use App\Modules\Matches\Models\MatchConfig;
use App\Modules\Matches\Models\Pool;
use App\Modules\Matches\Models\Set;
use App\Modules\Playoffs\Models\Playoff;
use App\Modules\Playoffs\Models\PlayoffMatch;
use App\Modules\Playoffs\Services\PlayoffBracketService;
use App\Modules\Pokedex\Models\Pokedex;
use App\Modules\Teams\Models\Team;
use App\Modules\Trade\Models\Trade;
use App\Notifications\CoachReplacedNotification;
use App\Notifications\TeamWithdrawnNotification;
use Illuminate\Support\Facades\Notification;
use Spatie\Activitylog\Models\Activity;

uses(\Illuminate\Foundation\Testing\RefreshDatabase::class);

/**
 * @return array{owner: User, league: League, pool: Pool, teams: list<Team>}
 */
function coachLeavingLeague(int $teamCount = 3, int $bestOf = 3, LeagueStatus $status = LeagueStatus::RegularSeason): array
{
    $owner = User::factory()->create();
    $league = League::create([
        'name' => 'Coach Leaving League',
        'status' => $status->value,
        'league_owner' => $owner->id,
    ]);

    $matchConfig = MatchConfig::create([
        'league_id' => $league->id,
        'number_of_pools' => 1,
        'enforce_round_count' => false,
        'best_of' => $bestOf,
    ]);

    $pool = Pool::create(['league_id' => $league->id, 'match_config_id' => $matchConfig->id]);

    $teams = [];
    for ($i = 0; $i < $teamCount; $i++) {
        $teams[] = Team::create([
            'name' => 'Team '.($i + 1),
            'league_id' => $league->id,
            'user_id' => User::factory()->create()->id,
            'pick_position' => $i + 1,
            'seed' => $i,
            'pool_id' => $pool->id,
            'draft_points' => 80,
            'victory_points' => 0,
            'set_wins' => 0,
            'set_losses' => 0,
            'game_wins' => 0,
            'game_losses' => 0,
            'trades' => 4,
        ]);
    }

    return ['owner' => $owner, 'league' => $league, 'pool' => $pool, 'teams' => $teams];
}

function coachLeavingSet(League $league, Pool $pool, Team $team1, Team $team2, int $round, ?array $result = null): Set
{
    $set = Set::create([
        'league_id' => $league->id,
        'pool_id' => $pool->id,
        'round' => $round,
        'team1_id' => $team1->id,
        'team2_id' => $team2->id,
        'status' => 1,
        'is_bye' => false,
    ]);

    if ($result !== null) {
        [$team1Score, $team2Score] = $result;
        $set->update([
            'team1_score' => $team1Score,
            'team2_score' => $team2Score,
            'winner_id' => $team1Score > $team2Score ? $team1->id : $team2->id,
            'status' => 0,
        ]);
        app(\App\Modules\Matches\Services\PoolSetStandingsAdjuster::class)->applyCompletedMatchStandings($set->fresh());
    }

    return $set;
}

it('changes played results to forfeits when the commissioner chooses to', function () {
    Notification::fake();
    ['owner' => $owner, 'league' => $league, 'pool' => $pool, 'teams' => [$teamA, $teamB, $leaving]] = coachLeavingLeague();

    $played = coachLeavingSet($league, $pool, $leaving, $teamA, 1, [2, 1]);

    $teamA->refresh();
    expect($teamA->set_losses)->toBe(1)->and($teamA->victory_points)->toBe(1);

    $this->actingAs($owner)
        ->post(route('leagues.admin.drop-team', ['league' => $league->id]), [
            'team_id' => $leaving->id,
            'played_sets' => 'forfeit',
            'reason' => 'Stopped responding',
        ])
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    $played->refresh();
    expect((int) $played->winner_id)->toBe($teamA->id)
        ->and((int) $played->forfeit_team_id)->toBe($leaving->id)
        ->and((int) $played->team1_score)->toBe(0)
        ->and((int) $played->team2_score)->toBe(2);

    $teamA->refresh();
    expect($teamA->set_wins)->toBe(1)
        ->and($teamA->set_losses)->toBe(0)
        ->and($teamA->victory_points)->toBe(3)
        ->and($teamA->game_wins)->toBe(2)
        ->and($teamA->game_losses)->toBe(0);

    $activity = Activity::query()->where('description', 'Team withdrawn from league')->sole();
    expect($activity->causer_id)->toBe($owner->id)
        ->and($activity->properties['reason'])->toBe('Stopped responding')
        ->and($activity->properties['played_sets'])->toBe('forfeit')
        ->and($activity->properties['forfeited_played'])->toBe(1);
});

it('records forfeits as 1-0 in a best-of-one league', function () {
    Notification::fake();
    ['owner' => $owner, 'league' => $league, 'pool' => $pool, 'teams' => [$teamA, , $leaving]] = coachLeavingLeague(bestOf: 1);

    $open = coachLeavingSet($league, $pool, $teamA, $leaving, 1);

    $this->actingAs($owner)
        ->post(route('leagues.admin.drop-team', ['league' => $league->id]), ['team_id' => $leaving->id])
        ->assertSessionHasNoErrors();

    $open->refresh();
    expect((int) $open->team1_score)->toBe(1)
        ->and((int) $open->team2_score)->toBe(0);

    expect($teamA->fresh()->victory_points)->toBe(3);
});

it('announces a withdrawal in Discord unless the commissioner opts out', function () {
    Notification::fake();
    ['owner' => $owner, 'league' => $league, 'teams' => [$teamA, $teamB, $leaving]] = coachLeavingLeague();

    $this->actingAs($owner)
        ->post(route('leagues.admin.drop-team', ['league' => $league->id]), ['team_id' => $leaving->id])
        ->assertSessionHasNoErrors();

    Notification::assertSentTo($league, TeamWithdrawnNotification::class, fn (TeamWithdrawnNotification $notification): bool => $notification->teamName === 'Team 3');

    $this->actingAs($owner)
        ->post(route('leagues.admin.drop-team', ['league' => $league->id]), ['team_id' => $teamB->id, 'notify_discord' => false])
        ->assertSessionHasNoErrors();

    Notification::assertSentToTimes($league, TeamWithdrawnNotification::class, 1);
});

it('rejects dropping a team that already withdrew', function () {
    Notification::fake();
    ['owner' => $owner, 'league' => $league, 'teams' => [, , $leaving]] = coachLeavingLeague();
    $leaving->update(['dropped_at' => now()]);

    $this->actingAs($owner)
        ->post(route('leagues.admin.drop-team', ['league' => $league->id]), ['team_id' => $leaving->id])
        ->assertSessionHasErrors('team_id');
});

it('gives the playoff opponent a walkover instead of resetting the bracket', function () {
    Notification::fake();
    ['owner' => $owner, 'league' => $league, 'teams' => $teams] = coachLeavingLeague(teamCount: 4, status: LeagueStatus::Playoffs);

    $playoff = Playoff::create([
        'league_id' => $league->id,
        'status' => PlayoffStatus::Draft,
        'bracket_size' => 4,
        'seed_order' => array_map(fn (Team $team): int => $team->id, $teams),
    ]);
    app(PlayoffBracketService::class)->generateSingleElimination($playoff->fresh());

    $leaving = $teams[3];
    $semi = PlayoffMatch::query()
        ->where('playoff_id', $playoff->id)
        ->where(fn ($query) => $query->where('team1_id', $leaving->id)->orWhere('team2_id', $leaving->id))
        ->sole();
    $opponentId = (int) $semi->team1_id === $leaving->id ? (int) $semi->team2_id : (int) $semi->team1_id;
    $matchCount = PlayoffMatch::query()->where('playoff_id', $playoff->id)->count();

    $this->actingAs($owner)
        ->post(route('leagues.admin.drop-team', ['league' => $league->id]), ['team_id' => $leaving->id])
        ->assertSessionHasNoErrors();

    $semi->refresh();
    expect((int) $semi->winner_team_id)->toBe($opponentId)
        ->and(PlayoffMatch::query()->where('playoff_id', $playoff->id)->count())->toBe($matchCount)
        ->and($league->fresh()->status)->toBe(LeagueStatus::Playoffs)
        ->and($playoff->fresh()->seed_order)->toContain($leaving->id);
});

it('removes a withdrawn team from the seeds before the bracket exists', function () {
    Notification::fake();
    ['owner' => $owner, 'league' => $league, 'teams' => $teams] = coachLeavingLeague(teamCount: 4);

    $playoff = Playoff::create([
        'league_id' => $league->id,
        'status' => PlayoffStatus::Draft,
        'bracket_size' => 4,
        'seed_order' => array_map(fn (Team $team): int => $team->id, $teams),
    ]);

    $this->actingAs($owner)
        ->post(route('leagues.admin.drop-team', ['league' => $league->id]), ['team_id' => $teams[1]->id])
        ->assertSessionHasNoErrors();

    expect($playoff->fresh()->seed_order)->not->toContain($teams[1]->id)->toHaveCount(3);
});

it('hands a team to a replacement coach with roster, record and schedule intact', function () {
    Notification::fake();
    ['owner' => $owner, 'league' => $league, 'pool' => $pool, 'teams' => [$teamA, $teamB, $leaving]] = coachLeavingLeague();
    $previousCoachId = $leaving->user_id;
    $leaving->update(['admin_flag' => 1, 'victory_points' => 6, 'set_wins' => 2]);

    $pokedex = Pokedex::create(['nationaldex_id' => 1, 'name' => 'Bulba', 'type1' => 'Grass']);
    $pokemon = LeaguePokemon::create([
        'league_id' => $league->id,
        'pokedex_id' => $pokedex->id,
        'name' => 'Bulba',
        'cost' => 10,
        'drafted_by' => $leaving->id,
        'is_drafted' => true,
    ]);
    $open = coachLeavingSet($league, $pool, $leaving, $teamA, 3);
    $trade = Trade::create([
        'league_id' => $league->id,
        'requesting_team_id' => $leaving->id,
        'target_team_id' => $teamB->id,
        'counterparty' => 'team',
        'status' => 'pending',
    ]);

    $newCoach = User::factory()->create(['name' => 'Fresh Coach']);

    $this->actingAs($owner)
        ->post(route('leagues.admin.replace-coach', ['league' => $league->id]), [
            'team_id' => $leaving->id,
            'user_id' => $newCoach->id,
            'team_name' => 'Fresh Squad',
            'reason' => 'Moved away',
        ])
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    $leaving->refresh();
    expect($leaving->user_id)->toBe($newCoach->id)
        ->and($leaving->name)->toBe('Fresh Squad')
        ->and($leaving->dropped_at)->toBeNull()
        ->and((int) $leaving->admin_flag)->toBe(0)
        ->and($leaving->victory_points)->toBe(6)
        ->and($leaving->set_wins)->toBe(2);

    expect((int) $pokemon->fresh()->drafted_by)->toBe($leaving->id)
        ->and((int) $open->fresh()->status)->toBe(1)
        ->and($trade->fresh()->status)->toBe('cancelled');

    Notification::assertSentTo($league, CoachReplacedNotification::class, fn (CoachReplacedNotification $notification): bool => $notification->newCoachName === 'Fresh Coach');

    $activity = Activity::query()->where('description', 'Team handed to replacement coach')->sole();
    expect($activity->properties['previous_coach_user_id'])->toBe($previousCoachId)
        ->and($activity->properties['new_coach_user_id'])->toBe($newCoach->id);
});

it('rejects a replacement coach who already has a team in the league', function () {
    Notification::fake();
    ['owner' => $owner, 'league' => $league, 'teams' => [$teamA, , $leaving]] = coachLeavingLeague();

    $this->actingAs($owner)
        ->post(route('leagues.admin.replace-coach', ['league' => $league->id]), [
            'team_id' => $leaving->id,
            'user_id' => $teamA->user_id,
        ])
        ->assertSessionHasErrors('user_id');

    expect($leaving->fresh()->user_id)->not->toBe($teamA->user_id);
});

it('does not let a regular coach replace or withdraw teams', function () {
    ['league' => $league, 'teams' => [$teamA, , $leaving]] = coachLeavingLeague();
    $coach = User::query()->findOrFail($teamA->user_id);

    $this->actingAs($coach)
        ->post(route('leagues.admin.replace-coach', ['league' => $league->id]), [
            'team_id' => $leaving->id,
            'user_id' => User::factory()->create()->id,
        ])
        ->assertForbidden();

    $this->actingAs($coach)
        ->post(route('leagues.admin.drop-team', ['league' => $league->id]), ['team_id' => $leaving->id])
        ->assertForbidden();
});

it('shows a drop preview and replacement candidates on the admins page', function () {
    ['owner' => $owner, 'league' => $league, 'pool' => $pool, 'teams' => [$teamA, $teamB, $leaving]] = coachLeavingLeague();
    coachLeavingSet($league, $pool, $leaving, $teamA, 1, [2, 0]);
    coachLeavingSet($league, $pool, $leaving, $teamB, 2);
    $candidate = User::factory()->create();

    $this->actingAs($owner)
        ->get(route('leagues.admin.league-admins', ['league' => $league->id]))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('league/admin/LeagueAdmins')
            ->where("dropPreview.{$leaving->id}.played_sets", 1)
            ->where("dropPreview.{$leaving->id}.unplayed_sets", 1)
            ->where('replacementCoachCandidates', fn ($candidates): bool => collect($candidates)->pluck('id')->contains($candidate->id)
                && ! collect($candidates)->pluck('id')->contains($teamA->user_id)));
});
