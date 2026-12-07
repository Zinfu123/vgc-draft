<?php

use App\Kernel\Audit\ModuleAuditRegistry;

uses(\Illuminate\Foundation\Testing\RefreshDatabase::class);

it('no longer serves the v2 health endpoint', function () {
    $this->get('/v2')->assertNotFound();
});

it('registers module audit command', function () {
    $this->artisan('module:audit')
        ->expectsOutput('Registered module auditors: Pokedex, TeamCoverage, Teams, Draft, Matches, Trade, Playoffs, League, Pokepaste, MatchPrep, Stats')
        ->assertSuccessful();
});

it('resolves module audit registry from container', function () {
    expect(app(ModuleAuditRegistry::class))->toBeInstanceOf(ModuleAuditRegistry::class);
});

it('loads the module providers from config', function () {
    expect(config('modules.providers'))->toBeArray()->not->toBeEmpty()
        ->and(config('modules.v2'))->toBeNull();
});

it('has no v2 module folder left', function () {
    expect(is_dir(app_path('Modules/V2')))->toBeFalse();
});

it('no longer shares v2 preview nav props', function () {
    $this->actingAs(\App\Models\User::factory()->create())
        ->get('/dashboard')
        ->assertInertia(fn ($page) => $page->missing('v2Preview'));
});

it('no longer serves the v2 draft detail preview path', function () {
    $user = \App\Models\User::factory()->create();

    $this->actingAs($user)
        ->get('/v2/draft/1')
        ->assertNotFound();
})->group('v2');

it('no longer serves the v2 teams index preview path', function () {
    $user = \App\Models\User::factory()->create();

    $this->actingAs($user)
        ->get('/v2/teams?league_id=1')
        ->assertNotFound();
})->group('v2');

it('no longer serves the v2 match set detail preview path', function () {
    $user = \App\Models\User::factory()->create();

    $this->actingAs($user)
        ->get('/v2/match/set/1')
        ->assertNotFound();
})->group('v2');

it('no longer serves the v2 league trades index preview path', function () {
    $user = \App\Models\User::factory()->create();

    $this->actingAs($user)
        ->get('/v2/leagues/1/trades')
        ->assertNotFound();
})->group('v2');

it('no longer serves the v2 league admin playoffs index preview path', function () {
    $user = \App\Models\User::factory()->create();

    $this->actingAs($user)
        ->get('/v2/leagues/1/admin/playoffs')
        ->assertNotFound();
})->group('v2');

it('no longer serves the v2 league dashboard preview path', function () {
    $user = \App\Models\User::factory()->create();

    $this->actingAs($user)
        ->get('/v2/leagues/1/dashboard')
        ->assertNotFound();
})->group('v2');
