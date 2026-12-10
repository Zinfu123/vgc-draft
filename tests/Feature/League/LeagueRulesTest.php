<?php

use App\Models\User;
use App\Modules\Draft\Models\DraftConfig;
use App\Modules\League\Enums\LeagueStatus;
use App\Modules\League\Models\League;
use App\Modules\League\Models\LeagueRuleSection;
use App\Modules\League\Models\LeagueRuleVersion;
use App\Modules\League\Services\LeagueRulesService;
use App\Modules\Matches\Models\MatchConfig;
use App\Modules\Matches\Models\Pool;
use App\Modules\Teams\Models\Team;
use App\Notifications\LeagueRulesUpdatedNotification;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;

uses(\Illuminate\Foundation\Testing\RefreshDatabase::class);

/**
 * @return array{owner: User, league: League}
 */
function rulesLeague(): array
{
    $owner = User::factory()->create();
    $league = League::create([
        'name' => 'Rules League',
        'status' => LeagueStatus::Registration->value,
        'league_owner' => $owner->id,
        'maximum_teams' => 12,
        'trades_per_team' => 4,
        'free_trade_window_hours' => 24,
        'set_start_date' => '2027-01-12',
        'set_frequency' => 3,
        'discord_webhook_url' => 'https://discord.com/api/webhooks/rules/token',
    ]);

    DraftConfig::create([
        'league_id' => $league->id,
        'draft_date' => '2027-01-10',
        'draft_points' => 80,
        'minimum_drafts' => 9,
        'maximum_drafts' => 12,
        'ban_enabled' => false,
    ]);

    $matchConfig = MatchConfig::create(['league_id' => $league->id, 'best_of' => 3]);
    Pool::create(['league_id' => $league->id, 'match_config_id' => $matchConfig->id]);

    return ['owner' => $owner, 'league' => $league->fresh()];
}

it('builds rule facts from league settings', function () {
    ['league' => $league] = rulesLeague();

    $facts = app(LeagueRulesService::class)->facts($league);

    expect($facts['draft.points']['value'])->toBe('80 points per coach')
        ->and($facts['draft.picks']['value'])->toBe('9 to 12 Pokémon')
        ->and($facts['battle.best_of']['value'])->toBe('Best of 3, first to 2 wins')
        ->and($facts['trading.limit']['value'])->toStartWith('4 trades per coach')
        ->and($facts['timeline.frequency']['value'])->toBe('One set a week');
});

it('shows the rules tab to any signed-in user', function () {
    ['league' => $league] = rulesLeague();
    LeagueRuleSection::create(['league_id' => $league->id, 'title' => 'Terastallization', 'body' => 'Open **Tera** sheet <script>x</script>', 'position' => 1]);

    $this->actingAs(User::factory()->create())
        ->get(route('leagues.rules', ['league' => $league->id]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('league/LeagueRules')
            ->where('ruleSections.4.title', 'Terastallization')
            ->where('ruleSections.4.body_html', fn (string $html): bool => str_contains($html, '<strong>Tera</strong>') && ! str_contains($html, '<script>'))
            ->where('openSpots', 12));
});

it('lets only league admins edit sections', function () {
    ['owner' => $owner, 'league' => $league] = rulesLeague();
    $stranger = User::factory()->create();

    $this->actingAs($stranger)
        ->post(route('leagues.admin.rules.sections.store', ['league' => $league->id]), ['title' => 'Mine', 'body' => 'Nope'])
        ->assertForbidden();

    $this->actingAs($owner)
        ->post(route('leagues.admin.rules.sections.store', ['league' => $league->id]), ['title' => 'Item clause', 'body' => 'No duplicate items.'])
        ->assertSessionHasNoErrors();

    $this->actingAs($owner)
        ->post(route('leagues.admin.rules.sections.store', ['league' => $league->id]), ['attached_to' => 'battle', 'body' => 'Timeouts are a loss.'])
        ->assertSessionHasNoErrors();

    expect(LeagueRuleSection::where('league_id', $league->id)->count())->toBe(2)
        ->and(LeagueRuleSection::where('attached_to', 'battle')->first()->title)->toBeNull();
});

it('reorders sections', function () {
    ['owner' => $owner, 'league' => $league] = rulesLeague();
    $first = LeagueRuleSection::create(['league_id' => $league->id, 'title' => 'A', 'body' => 'a', 'position' => 0]);
    $second = LeagueRuleSection::create(['league_id' => $league->id, 'title' => 'B', 'body' => 'b', 'position' => 1]);

    $this->actingAs($owner)
        ->post(route('leagues.admin.rules.sections.move', ['league' => $league->id, 'section' => $second->id]), ['direction' => 'up'])
        ->assertRedirect();

    expect($second->fresh()->position)->toBe(0)
        ->and($first->fresh()->position)->toBe(1);
});

it('publishes versions that list what changed and posts them to Discord', function () {
    Notification::fake();
    ['owner' => $owner, 'league' => $league] = rulesLeague();

    $this->actingAs($owner)
        ->post(route('leagues.admin.rules.publish', ['league' => $league->id]), ['post_to_discord' => false])
        ->assertSessionHasNoErrors();

    Notification::assertNothingSent();

    $league->update(['trades_per_team' => 5]);
    $section = LeagueRuleSection::create(['league_id' => $league->id, 'title' => 'Terastallization', 'body' => 'Open sheet', 'position' => 1]);

    $pending = app(LeagueRulesService::class)->pendingChanges($league->fresh());
    expect($pending)->toContain('Added Terastallization')
        ->and(collect($pending)->first(fn (string $c): bool => str_starts_with($c, 'Trade limit: 4 trades')))->not->toBeNull();

    $this->actingAs($owner)
        ->post(route('leagues.admin.rules.publish', ['league' => $league->id]), ['note' => 'Feedback from Discord', 'post_to_discord' => true])
        ->assertSessionHasNoErrors();

    $latest = LeagueRuleVersion::where('league_id', $league->id)->orderByDesc('version')->first();
    expect($latest->version)->toBe(2)
        ->and($latest->note)->toBe('Feedback from Discord')
        ->and($latest->changes)->toContain('Added Terastallization');

    Notification::assertSentTo($league, LeagueRulesUpdatedNotification::class);

    $section->update(['body' => 'Closed sheet']);
    expect(app(LeagueRulesService::class)->pendingChanges($league->fresh()))->toBe(['Terastallization edited']);
});

it('makes coaches confirm the rules when joining once rules are published', function () {
    ['owner' => $owner, 'league' => $league] = rulesLeague();
    app(LeagueRulesService::class)->publishVersion($league, $owner, null, false);
    $coach = User::factory()->create(['showdown_username' => 'RulesCoach']);

    $payload = [
        'name' => 'Rule Readers',
        'league_id' => $league->id,
        'user_id' => $coach->id,
        'pick_position' => 1,
    ];

    $this->actingAs($coach)->post('/teams', $payload)->assertSessionHasErrors('accepted_rules');
    expect(Team::where('league_id', $league->id)->exists())->toBeFalse();

    $this->actingAs($coach)->post('/teams', [...$payload, 'accepted_rules' => '1'])->assertSessionHasNoErrors();

    $team = Team::where('league_id', $league->id)->first();
    expect($team->rules_version_accepted)->toBe(1)
        ->and($team->trades)->toBe(4);
});
