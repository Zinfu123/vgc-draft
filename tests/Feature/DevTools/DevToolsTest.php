<?php

use App\Models\User;
use App\Modules\Draft\Models\Draft;
use App\Modules\Draft\Models\DraftConfig;
use App\Modules\Draft\Models\DraftPick;
use App\Modules\League\Enums\LeagueStatus;
use App\Modules\League\Models\League;
use App\Modules\League\Models\LeaguePokemon;
use App\Modules\Pokedex\Models\Pokedex;
use App\Modules\Teams\Models\Team;
use App\Support\DevTools\DevTools;
use Illuminate\Support\Facades\Notification;

uses(\Illuminate\Foundation\Testing\RefreshDatabase::class);

beforeEach(function () {
    Notification::fake();
    config(['dev_tools.enabled' => true, 'dev_tools.token' => 'secret-dev-token']);
});

function unlockDevTools(): void
{
    test()->withSession([DevTools::SESSION_UNLOCKED => true]);
}

function devTestUser(string $label = '01'): User
{
    return User::factory()->create(['email' => 'coach'.$label.'@'.DevTools::emailDomain(), 'name' => 'Test Coach '.$label]);
}

describe('gating', function () {
    it('is never enabled in production, even with the flag on', function () {
        app()->detectEnvironment(fn () => 'production');

        expect(DevTools::enabled())->toBeFalse();
    });

    it('is off when the flag is off', function () {
        config(['dev_tools.enabled' => false]);

        expect(DevTools::enabled())->toBeFalse();
    });

    it('is on outside production when the flag is on', function () {
        app()->detectEnvironment(fn () => 'staging');

        expect(DevTools::enabled())->toBeTrue();
    });

    it('defaults the flag to off when DEV_TOOLS_ENABLED is not set', function () {
        $original = getenv('DEV_TOOLS_ENABLED');
        putenv('DEV_TOOLS_ENABLED');
        unset($_ENV['DEV_TOOLS_ENABLED'], $_SERVER['DEV_TOOLS_ENABLED']);

        try {
            $config = require config_path('dev_tools.php');
            expect($config['enabled'])->toBeFalse();
        } finally {
            putenv('DEV_TOOLS_ENABLED='.$original);
            $_ENV['DEV_TOOLS_ENABLED'] = $original;
            $_SERVER['DEV_TOOLS_ENABLED'] = $original;
        }
    });

    it('404s every dev route in production', function () {
        app()->detectEnvironment(fn () => 'production');
        $this->withoutMiddleware(\Illuminate\Foundation\Http\Middleware\ValidateCsrfToken::class);
        $user = devTestUser();
        unlockDevTools();

        $this->get('/dev')->assertNotFound();
        $this->post('/dev/unlock', ['token' => 'secret-dev-token'])->assertNotFound();
        $this->post('/dev/users', ['count' => 2])->assertNotFound();
        $this->get('/dev/login-as/'.$user->id)->assertNotFound();
        $this->assertGuest();
        expect(User::count())->toBe(1);
    });

    it('404s every dev route when the flag is off', function () {
        config(['dev_tools.enabled' => false]);
        unlockDevTools();

        $this->get('/dev')->assertNotFound();
        $this->post('/dev/users', ['count' => 2])->assertNotFound();
    });

    it('only registers the dev route file behind DevTools::enabled()', function () {
        $web = file_get_contents(base_path('routes/web.php'));

        expect($web)->toContain("if (\\App\\Support\\DevTools\\DevTools::enabled()) {\n    require __DIR__.'/dev.php';");
    });

    it('refuses the artisan command in production', function () {
        app()->detectEnvironment(fn () => 'production');

        $this->artisan('dev:test-users', ['count' => 2])->assertFailed();
        expect(User::count())->toBe(0);
    });
});

describe('unlocking', function () {
    it('shows a locked page to guests', function () {
        $this->get('/dev')->assertOk()->assertInertia(fn ($page) => $page
            ->component('dev/DevTools')
            ->where('unlocked', false)
            ->where('testUsers', []));
    });

    it('unlocks with the right token and rejects a wrong one', function () {
        $this->post('/dev/unlock', ['token' => 'nope'])->assertSessionHasErrors('token');
        $this->post('/dev/users', ['count' => 1])->assertRedirect(route('dev-tools.index'));
        expect(User::count())->toBe(0);

        $this->post('/dev/unlock', ['token' => 'secret-dev-token'])->assertSessionHas(DevTools::SESSION_UNLOCKED, true);
    });

    it('cannot be unlocked by token when no token is configured', function () {
        config(['dev_tools.token' => null]);

        $this->post('/dev/unlock', ['token' => ''])->assertSessionHasErrors('token');
        $this->post('/dev/unlock', ['token' => 'anything'])->assertSessionHasErrors('token');
    });

    it('unlocks automatically for site admins', function () {
        config(['app.site_admin_emails' => ['admin@example.com']]);
        $admin = User::factory()->create(['email' => 'admin@example.com']);

        $this->actingAs($admin)->get('/dev')->assertInertia(fn ($page) => $page->where('unlocked', true));
    });
});

describe('test users', function () {
    it('creates numbered, verified test coaches on the test domain', function () {
        unlockDevTools();
        devTestUser('03');

        $this->post('/dev/users', ['count' => 2])->assertRedirect();

        $emails = User::query()->orderBy('id')->pluck('email')->all();
        expect($emails)->toBe([
            'coach03@'.DevTools::emailDomain(),
            'coach04@'.DevTools::emailDomain(),
            'coach05@'.DevTools::emailDomain(),
        ]);
        expect(User::query()->whereNull('email_verified_at')->count())->toBe(0)
            ->and(User::query()->orderBy('id')->pluck('discord_id')->all())->toBe(['devtest-03', 'devtest-04', 'devtest-05']);
    });

    it('signs in as a test user and lands on a safe redirect', function () {
        unlockDevTools();
        $coach = devTestUser();

        $this->get('/dev/login-as/'.$coach->id.'?redirect=/dashboard')->assertRedirect('/dashboard');
        $this->assertAuthenticatedAs($coach);
    });

    it('ignores off-site redirects', function () {
        unlockDevTools();
        $coach = devTestUser();

        $this->post('/dev/login-as/'.$coach->id, ['redirect' => '//evil.example'])->assertRedirect(route('dev-tools.index'));
    });

    it('refuses to sign in as a real user', function () {
        unlockDevTools();
        $real = User::factory()->create(['email' => 'real@example.com']);

        $this->post('/dev/login-as/'.$real->id)->assertForbidden();
        $this->assertGuest();
    });

    it('refuses to sign in while locked', function () {
        $coach = devTestUser();

        $this->post('/dev/login-as/'.$coach->id)->assertRedirect(route('dev-tools.index'));
        $this->assertGuest();
    });

    it('returns the operator to their own account on sign out', function () {
        config(['app.site_admin_emails' => ['admin@example.com']]);
        $admin = User::factory()->create(['email' => 'admin@example.com']);
        $coach = devTestUser();

        $this->actingAs($admin)->post('/dev/login-as/'.$coach->id);
        $this->assertAuthenticatedAs($coach);

        $this->post('/dev/sign-out')->assertRedirect(route('dev-tools.index'));
        $this->assertAuthenticatedAs($admin);
    });
});

describe('league helpers', function () {
    it('fills a registration league with test teams', function () {
        unlockDevTools();
        $owner = devTestUser('01');
        $league = League::create(['name' => 'Dev Fill', 'status' => LeagueStatus::Registration->value, 'league_owner' => $owner->id, 'maximum_teams' => 16, 'open' => true]);
        DraftConfig::create(['league_id' => $league->id, 'draft_points' => 80, 'minimum_drafts' => 1]);

        $this->post('/dev/leagues/'.$league->id.'/fill', ['count' => 4])->assertSessionHasNoErrors();

        $teams = Team::query()->where('league_id', $league->id)->get();
        expect($teams)->toHaveCount(4)
            ->and($teams->pluck('user_id')->contains($owner->id))->toBeFalse()
            ->and($teams->every(fn (Team $team) => DevTools::isTestUser($team->user)))->toBeTrue();
    });

    it('refuses a league with a Discord webhook unless asked to clear it', function () {
        unlockDevTools();
        $owner = devTestUser('01');
        $league = League::create(['name' => 'Dev Hooked', 'status' => LeagueStatus::Registration->value, 'league_owner' => $owner->id, 'maximum_teams' => 16, 'open' => true, 'discord_webhook_url' => 'https://discord.com/api/webhooks/1/abc']);
        DraftConfig::create(['league_id' => $league->id, 'draft_points' => 80, 'minimum_drafts' => 1]);

        $this->post('/dev/leagues/'.$league->id.'/fill', ['count' => 2])->assertSessionHasErrors('league_id');
        expect(Team::query()->where('league_id', $league->id)->count())->toBe(0);

        $this->post('/dev/leagues/'.$league->id.'/fill', ['count' => 2, 'clear_webhooks' => true])->assertSessionHasNoErrors();
        expect($league->fresh()->discord_webhook_url)->toBeNull()
            ->and(Team::query()->where('league_id', $league->id)->count())->toBe(2);
    });

    it('autodrafts a running draft to completion', function () {
        unlockDevTools();
        $owner = devTestUser('01');
        $league = League::create(['name' => 'Dev Draft', 'status' => LeagueStatus::Staging->value, 'league_owner' => $owner->id, 'maximum_teams' => 4]);
        DraftConfig::create(['league_id' => $league->id, 'draft_date' => '2026-05-15', 'draft_points' => 20, 'minimum_drafts' => 2, 'ban_enabled' => false]);

        foreach ([1, 2] as $position) {
            Team::create([
                'league_id' => $league->id, 'user_id' => devTestUser('1'.$position)->id, 'name' => 'Team '.$position,
                'pick_position' => $position, 'draft_points' => 20, 'admin_flag' => 0,
                'set_wins' => 0, 'set_losses' => 0, 'game_wins' => 0, 'game_losses' => 0, 'victory_points' => 0,
            ]);
        }

        foreach (range(1, 8) as $dex) {
            $pokedex = Pokedex::create(['nationaldex_id' => $dex, 'name' => 'Mon '.$dex, 'type1' => 'Normal', 'type2' => null, 'sprite_url' => null]);
            LeaguePokemon::create(['league_id' => $league->id, 'pokedex_id' => $pokedex->id, 'name' => 'Mon '.$dex, 'cost' => 10, 'banned' => false, 'is_drafted' => false]);
        }

        $this->actingAs($owner)->post(route('draft.create'), ['league_id' => $league->id]);
        expect(Draft::query()->where('league_id', $league->id)->value('status'))->toBe(1);

        $this->post('/dev/leagues/'.$league->id.'/autodraft', ['actions' => 20])->assertSessionHasNoErrors();

        expect(DraftPick::query()->where('league_id', $league->id)->count())->toBe(4)
            ->and(Draft::query()->where('league_id', $league->id)->value('status'))->toBe(0)
            ->and($league->fresh()->status)->toBe(LeagueStatus::Staging);
    });
});
