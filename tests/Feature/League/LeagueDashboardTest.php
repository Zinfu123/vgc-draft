<?php

use App\Models\User;
use App\Modules\Draft\Models\DraftConfig;
use App\Modules\League\Enums\LeagueStagingStatus;
use App\Modules\League\Enums\LeagueStatus;
use App\Modules\League\Models\League;
use App\Modules\Matches\Enums\ScheduleRequestStatus;
use App\Modules\Matches\Models\MatchConfig;
use App\Modules\Matches\Models\MatchMessage;
use App\Modules\Matches\Models\MatchScheduleRequest;
use App\Modules\Matches\Models\Pool;
use App\Modules\Matches\Models\Set;
use App\Modules\Teams\Models\Team;

uses(\Illuminate\Foundation\Testing\RefreshDatabase::class);

function makeDashboardFixture(): array
{
    $user1 = User::factory()->create();
    $user2 = User::factory()->create();

    $league = League::create([
        'name' => 'Dashboard Test League',
        'status' => LeagueStatus::RegularSeason->value,
        'draft_points' => 100,
        'league_owner' => $user1->id,
    ]);

    $matchConfig = MatchConfig::create([
        'league_id' => $league->id,
        'number_of_pools' => 1,
        'status' => 1,
    ]);

    $pool = Pool::create([
        'league_id' => $league->id,
        'match_config_id' => $matchConfig->id,
        'status' => 1,
    ]);

    $team1 = Team::create([
        'name' => 'Team 1',
        'league_id' => $league->id,
        'user_id' => $user1->id,
        'pick_position' => 1,
        'seed' => 1,
        'pool_id' => $pool->id,
        'draft_points' => 100,
        'victory_points' => 0,
        'set_wins' => 0,
        'set_losses' => 0,
        'game_wins' => 0,
        'game_losses' => 0,
    ]);

    $team2 = Team::create([
        'name' => 'Team 2',
        'league_id' => $league->id,
        'user_id' => $user2->id,
        'pick_position' => 2,
        'seed' => 2,
        'pool_id' => $pool->id,
        'draft_points' => 100,
        'victory_points' => 0,
        'set_wins' => 0,
        'set_losses' => 0,
        'game_wins' => 0,
        'game_losses' => 0,
    ]);

    $set = Set::create([
        'league_id' => $league->id,
        'pool_id' => $pool->id,
        'round' => 1,
        'team1_id' => $team1->id,
        'team2_id' => $team2->id,
        'status' => 1,
    ]);

    return compact('user1', 'user2', 'team1', 'team2', 'league', 'set');
}

it('includes unread_message_count of 0 on nextSet when no messages', function () {
    ['user1' => $user1, 'league' => $league] = makeDashboardFixture();

    $response = $this->actingAs($user1)->get(route('leagues.team', ['league' => $league->id]));

    $response->assertOk();
    $response->assertInertia(fn ($page) => $page
        ->component('league/LeagueTeam')
        ->where('nextSet.unread_message_count', 0)
        ->where('nextSet.pending_schedule_request', null)
    );
});

it('includes unread_message_count on nextSet from opponent messages', function () {
    ['user1' => $user1, 'user2' => $user2, 'set' => $set, 'league' => $league] = makeDashboardFixture();

    MatchMessage::create(['set_id' => $set->id, 'user_id' => $user2->id, 'body' => 'Hey!', 'is_read' => false]);
    MatchMessage::create(['set_id' => $set->id, 'user_id' => $user2->id, 'body' => 'Ready?', 'is_read' => false]);
    // Own message — should not be counted
    MatchMessage::create(['set_id' => $set->id, 'user_id' => $user1->id, 'body' => 'Yes!', 'is_read' => false]);

    $response = $this->actingAs($user1)->get(route('leagues.team', ['league' => $league->id]));

    $response->assertOk();
    $response->assertInertia(fn ($page) => $page
        ->component('league/LeagueTeam')
        ->where('nextSet.unread_message_count', 2)
    );
});

it('does not count already-read messages in unread_message_count', function () {
    ['user1' => $user1, 'user2' => $user2, 'set' => $set, 'league' => $league] = makeDashboardFixture();

    MatchMessage::create(['set_id' => $set->id, 'user_id' => $user2->id, 'body' => 'Read this', 'is_read' => true]);
    MatchMessage::create(['set_id' => $set->id, 'user_id' => $user2->id, 'body' => 'Unread!', 'is_read' => false]);

    $response = $this->actingAs($user1)->get(route('leagues.team', ['league' => $league->id]));

    $response->assertOk();
    $response->assertInertia(fn ($page) => $page
        ->component('league/LeagueTeam')
        ->where('nextSet.unread_message_count', 1)
    );
});

it('includes a pending schedule request sent by the opponent on nextSet', function () {
    ['user1' => $user1, 'user2' => $user2, 'set' => $set, 'league' => $league] = makeDashboardFixture();

    MatchScheduleRequest::create([
        'set_id' => $set->id,
        'proposed_by_user_id' => $user2->id,
        'proposed_at' => now()->addDays(3),
        'status' => ScheduleRequestStatus::Pending->value,
    ]);

    $response = $this->actingAs($user1)->get(route('leagues.team', ['league' => $league->id]));

    $response->assertOk();
    $response->assertInertia(fn ($page) => $page
        ->component('league/LeagueTeam')
        ->where('nextSet.pending_schedule_request.is_mine', false)
        ->has('nextSet.pending_schedule_request.proposed_at')
    );
});

it('includes a pending schedule request sent by the current user on nextSet', function () {
    ['user1' => $user1, 'set' => $set, 'league' => $league] = makeDashboardFixture();

    MatchScheduleRequest::create([
        'set_id' => $set->id,
        'proposed_by_user_id' => $user1->id,
        'proposed_at' => now()->addDays(3),
        'status' => ScheduleRequestStatus::Pending->value,
    ]);

    $response = $this->actingAs($user1)->get(route('leagues.team', ['league' => $league->id]));

    $response->assertOk();
    $response->assertInertia(fn ($page) => $page
        ->component('league/LeagueTeam')
        ->where('nextSet.pending_schedule_request.is_mine', true)
    );
});

it('returns null for pending_schedule_request when no pending request exists', function () {
    ['user1' => $user1, 'user2' => $user2, 'set' => $set, 'league' => $league] = makeDashboardFixture();

    // Declined request — should not appear
    MatchScheduleRequest::create([
        'set_id' => $set->id,
        'proposed_by_user_id' => $user2->id,
        'proposed_at' => now()->addDays(3),
        'status' => ScheduleRequestStatus::Declined->value,
    ]);

    $response = $this->actingAs($user1)->get(route('leagues.team', ['league' => $league->id]));

    $response->assertOk();
    $response->assertInertia(fn ($page) => $page
        ->component('league/LeagueTeam')
        ->where('nextSet.pending_schedule_request', null)
    );
});

it('returns null freeTradeWindowEndsAt when the league is not in the free trade window', function () {
    ['user1' => $user1, 'league' => $league] = makeDashboardFixture();

    $response = $this->actingAs($user1)->get(route('leagues.team', ['league' => $league->id]));

    $response->assertOk();
    $response->assertInertia(fn ($page) => $page
        ->component('league/LeagueTeam')
        ->where('freeTradeWindowEndsAt', null)
    );
});

it('includes freeTradeWindowEndsAt when the league is in the post-draft free trade window', function () {
    ['user1' => $user1, 'league' => $league] = makeDashboardFixture();

    $draftEndedAt = now()->subHour();

    $league->update([
        'status' => LeagueStatus::Staging->value,
        'staging_sub_status' => LeagueStagingStatus::FreeTradeWindow->value,
        'free_trade_window_hours' => 24,
    ]);

    DraftConfig::create([
        'league_id' => $league->id,
        'draft_date' => now()->subDay(),
        'draft_points' => 80,
        'ban_enabled' => false,
        'minimum_drafts' => 2,
        'draft_ended_at' => $draftEndedAt,
    ]);

    $expectedEndsAt = $draftEndedAt->copy()->addHours(24)->toIso8601String();

    $response = $this->actingAs($user1)->get(route('leagues.team', ['league' => $league->id]));

    $response->assertOk();
    $response->assertInertia(fn ($page) => $page
        ->component('league/LeagueTeam')
        ->where('freeTradeWindowEndsAt', $expectedEndsAt)
    );
});

it('includes team sets grouped by round for the selected team sorted by round', function () {
    ['user1' => $user1, 'team1' => $team1, 'team2' => $team2, 'league' => $league, 'set' => $set] = makeDashboardFixture();

    $roundTwoSet = Set::create([
        'league_id' => $league->id,
        'pool_id' => $set->pool_id,
        'round' => 2,
        'team1_id' => $team1->id,
        'team2_id' => $team2->id,
        'status' => 1,
    ]);

    $response = $this->actingAs($user1)->get(route('leagues.team', ['league' => $league->id]));

    $response->assertOk();
    $response->assertInertia(fn ($page) => $page
        ->component('league/LeagueTeam')
        ->has('team_sets_by_round.1', 1)
        ->has('team_sets_by_round.2', 1)
        ->where('team_sets_by_round.1.0.id', $set->id)
        ->where('team_sets_by_round.2.0.id', $roundTwoSet->id)
        ->where('team_sets_by_round.1.0.round', 1)
        ->where('team_sets_by_round.2.0.round', 2)
    );
});

it('returns team sets for the team selected via query param', function () {
    ['user1' => $user1, 'user2' => $user2, 'team1' => $team1, 'team2' => $team2, 'league' => $league, 'set' => $set] = makeDashboardFixture();

    Set::create([
        'league_id' => $league->id,
        'pool_id' => $set->pool_id,
        'round' => 2,
        'team1_id' => $team1->id,
        'team2_id' => $team2->id,
        'status' => 1,
    ]);

    $response = $this->actingAs($user1)->get(route('leagues.team', [
        'league' => $league->id,
        'team' => $team2->id,
    ]));

    $response->assertOk();
    $response->assertInertia(fn ($page) => $page
        ->component('league/LeagueTeam')
        ->where('selected_team_id', $team2->id)
        ->has('team_sets_by_round.1', 1)
        ->has('team_sets_by_round.2', 1)
        ->where('team_sets_by_round.1.0.team1.id', $team1->id)
        ->where('team_sets_by_round.1.0.team2.id', $team2->id)
    );
});

it('returns an empty team_sets_by_round when the league has no teams', function () {
    $user = User::factory()->create();

    $league = League::create([
        'name' => 'Empty League',
        'status' => LeagueStatus::RegularSeason->value,
        'draft_points' => 100,
        'league_owner' => $user->id,
    ]);

    $response = $this->actingAs($user)->get(route('leagues.team', ['league' => $league->id]));

    $response->assertOk();
    $response->assertInertia(fn ($page) => $page
        ->component('league/LeagueTeam')
        ->where('team_sets_by_round', [])
    );
});

it('marks an in-progress league as active on the dashboard', function () {
    ['user1' => $user1, 'league' => $league] = makeDashboardFixture();

    $this->actingAs($user1)
        ->get(route('leagues.team', ['league' => $league->id]))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('isLeagueActive', true)
            ->whereNot('nextSet', null)
        );
});

it('hides the next match and marks the league inactive once it is finished', function (LeagueStatus $status) {
    ['user1' => $user1, 'league' => $league] = makeDashboardFixture();
    $league->update(['status' => $status->value]);

    $this->actingAs($user1)
        ->get(route('leagues.team', ['league' => $league->id]))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('isLeagueActive', false)
            ->where('nextSet', null)
        );
})->with([
    'completed' => LeagueStatus::Completed,
    'cancelled' => LeagueStatus::Cancelled,
]);

it('renders the league overview with standings, the viewer\'s next match and recent activity', function () {
    ['user1' => $user1, 'team1' => $team1, 'league' => $league, 'set' => $set] = makeDashboardFixture();

    $this->actingAs($user1)
        ->get(route('leagues.dashboard', ['league' => $league->id]))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('league/LeagueOverview')
            ->where('section', 'dashboard')
            ->where('userTeamId', $team1->id)
            ->where('isLeagueActive', true)
            ->where('nextSet.id', $set->id)
            ->where('nextSet.opponent_name', 'Team 2')
            ->has('standings')
            ->has('leagueTransactions', 0)
        );
});

it('shows no next match on the overview for a viewer without a team', function () {
    ['league' => $league] = makeDashboardFixture();
    $visitor = User::factory()->create();

    $this->actingAs($visitor)
        ->get(route('leagues.dashboard', ['league' => $league->id]))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('league/LeagueOverview')
            ->where('userTeamId', null)
            ->where('nextSet', null)
        );
});

it('hides the next match on the overview once the league is finished', function () {
    ['user1' => $user1, 'league' => $league] = makeDashboardFixture();
    $league->update(['status' => LeagueStatus::Completed->value]);

    $this->actingAs($user1)
        ->get(route('leagues.dashboard', ['league' => $league->id]))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('league/LeagueOverview')
            ->where('isLeagueActive', false)
            ->where('nextSet', null)
        );
});

it('opens the team page on the team section', function () {
    ['user1' => $user1, 'league' => $league] = makeDashboardFixture();

    $this->actingAs($user1)
        ->get(route('leagues.team', ['league' => $league->id]))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('league/LeagueTeam')
            ->where('section', 'team')
            ->missing('leagueTransactions')
        );
});
