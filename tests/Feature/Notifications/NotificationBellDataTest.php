<?php

use App\Actions\GetNotificationDataAction;
use App\Models\User;
use App\Modules\League\Enums\LeagueStatus;
use App\Modules\League\Models\League;
use App\Modules\Matches\Enums\ScheduleRequestStatus;
use App\Modules\Matches\Models\MatchConfig;
use App\Modules\Matches\Models\MatchMessage;
use App\Modules\Matches\Models\MatchScheduleRequest;
use App\Modules\Matches\Models\Pool;
use App\Modules\Matches\Models\Set;
use App\Modules\Teams\Models\Team;
use App\Modules\Trade\Models\Trade;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

uses(\Illuminate\Foundation\Testing\RefreshDatabase::class);

/**
 * @return array{me: User, opponent: User, myTeam: Team, theirTeam: Team, set: Set, league: League}
 */
function notificationBellFixture(): array
{
    $me = User::factory()->create(['name' => 'Me']);
    $opponent = User::factory()->create(['name' => 'Opponent']);

    $league = League::create([
        'name' => 'Bell League',
        'status' => LeagueStatus::RegularSeason->value,
        'draft_points' => 100,
        'league_owner' => $me->id,
    ]);

    $matchConfig = MatchConfig::create(['league_id' => $league->id, 'number_of_pools' => 1, 'status' => 1]);
    $pool = Pool::create(['league_id' => $league->id, 'match_config_id' => $matchConfig->id, 'status' => 1]);

    $teamDefaults = [
        'league_id' => $league->id,
        'pool_id' => $pool->id,
        'draft_points' => 100,
        'victory_points' => 0,
        'set_wins' => 0,
        'set_losses' => 0,
        'game_wins' => 0,
        'game_losses' => 0,
    ];

    $myTeam = Team::create([...$teamDefaults, 'name' => 'My Team', 'user_id' => $me->id, 'pick_position' => 1, 'seed' => 1]);
    $theirTeam = Team::create([...$teamDefaults, 'name' => 'Their Team', 'user_id' => $opponent->id, 'pick_position' => 2, 'seed' => 2]);

    $set = Set::create([
        'league_id' => $league->id,
        'pool_id' => $pool->id,
        'round' => 1,
        'team1_id' => $myTeam->id,
        'team2_id' => $theirTeam->id,
        'status' => 1,
    ]);

    return compact('me', 'opponent', 'myTeam', 'theirTeam', 'set', 'league');
}

it('returns empty data for a user without teams', function () {
    $user = User::factory()->create();

    expect(app(GetNotificationDataAction::class)($user))->toBe([
        'unread_messages' => 0,
        'pending_trades' => 0,
        'pending_schedules' => 0,
        'items' => [],
    ]);
});

it('counts and lists unread messages, pending trades and schedule requests aimed at the user', function () {
    ['me' => $me, 'opponent' => $opponent, 'myTeam' => $myTeam, 'theirTeam' => $theirTeam, 'set' => $set, 'league' => $league] = notificationBellFixture();

    Carbon::setTestNow('2026-12-01 10:00:00');
    MatchMessage::create(['set_id' => $set->id, 'user_id' => $opponent->id, 'body' => 'gl hf', 'is_read' => false]);

    Carbon::setTestNow('2026-12-01 11:00:00');
    MatchMessage::create(['set_id' => $set->id, 'user_id' => $opponent->id, 'body' => 'ready?', 'is_read' => false]);
    MatchMessage::create(['set_id' => $set->id, 'user_id' => $opponent->id, 'body' => 'old', 'is_read' => true]);
    MatchMessage::create(['set_id' => $set->id, 'user_id' => $me->id, 'body' => 'mine', 'is_read' => false]);

    Carbon::setTestNow('2026-12-01 12:00:00');
    $trade = Trade::create([
        'league_id' => $league->id,
        'requesting_team_id' => $theirTeam->id,
        'target_team_id' => $myTeam->id,
        'counterparty' => 'team',
        'status' => 'pending',
    ]);
    Trade::create([
        'league_id' => $league->id,
        'requesting_team_id' => $myTeam->id,
        'target_team_id' => $theirTeam->id,
        'counterparty' => 'team',
        'status' => 'pending',
    ]);

    Carbon::setTestNow('2026-12-01 13:00:00');
    $schedule = MatchScheduleRequest::create([
        'set_id' => $set->id,
        'proposed_by_user_id' => $opponent->id,
        'proposed_at' => '2026-12-05 20:00:00',
        'status' => ScheduleRequestStatus::Pending->value,
    ]);
    MatchScheduleRequest::create([
        'set_id' => $set->id,
        'proposed_by_user_id' => $me->id,
        'proposed_at' => '2026-12-06 20:00:00',
        'status' => ScheduleRequestStatus::Pending->value,
    ]);

    Carbon::setTestNow();

    $data = app(GetNotificationDataAction::class)($me);

    expect($data['unread_messages'])->toBe(2)
        ->and($data['pending_trades'])->toBe(1)
        ->and($data['pending_schedules'])->toBe(1)
        ->and(array_column($data['items'], 'type'))->toBe(['schedule', 'trade', 'message', 'message'])
        ->and($data['items'][0])->toMatchArray([
            'id' => $schedule->id,
            'title' => 'Opponent proposed a match time',
            'body' => Carbon::parse('2026-12-05 20:00:00')->toDayDateTimeString(),
            'href' => route('sets.show', ['set_id' => $set->id]),
        ])
        ->and($data['items'][1])->toMatchArray([
            'id' => $trade->id,
            'title' => 'Trade offer from Their Team',
            'href' => route('leagues.team', ['league' => $league->id]),
        ])
        ->and($data['items'][2])->toMatchArray(['title' => 'Opponent', 'body' => 'ready?'])
        ->and($data['items'][3]['created_at'])->toBe(Carbon::parse('2026-12-01 10:00:00')->toISOString());
});

it('reports the full unread count even when only the latest items are listed', function () {
    ['me' => $me, 'opponent' => $opponent, 'set' => $set] = notificationBellFixture();

    foreach (range(1, 12) as $index) {
        MatchMessage::create(['set_id' => $set->id, 'user_id' => $opponent->id, 'body' => "msg {$index}", 'is_read' => false]);
    }

    $data = app(GetNotificationDataAction::class)($me);

    expect($data['unread_messages'])->toBe(12)
        ->and($data['items'])->toHaveCount(10);
});

it('loads the bell with one query per notification type', function () {
    ['me' => $me, 'opponent' => $opponent, 'set' => $set] = notificationBellFixture();

    MatchMessage::create(['set_id' => $set->id, 'user_id' => $opponent->id, 'body' => 'hi', 'is_read' => false]);

    DB::enableQueryLog();
    app(GetNotificationDataAction::class)($me);

    expect(DB::getQueryLog())->toHaveCount(4);
});
