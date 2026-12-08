<?php

use App\Models\User;

uses(\Illuminate\Foundation\Testing\RefreshDatabase::class);

it('no longer serves the v2 leagues index preview path', function () {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->get('/v2/leagues')
        ->assertNotFound();
})->group('v2');

it('no longer serves the v2 league dashboard preview path', function () {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->get('/v2/leagues/42/dashboard')
        ->assertNotFound();
});

it('no longer serves the v2 league create preview path', function () {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->post('/v2/leagues', ['league_name' => 'Test League'])
        ->assertNotFound();
});

it('no longer serves the v2 league admin draft config update preview path', function () {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->patch('/v2/leagues/42/admin/draft-config', ['draft_points' => 80])
        ->assertNotFound();
});

it('no longer serves the v2 league cancel preview path', function () {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->post('/v2/leagues/42/cancel')
        ->assertNotFound();
});

it('registers league module auditor', function () {
    $this->artisan('module:audit League')
        ->expectsOutputToContain('League')
        ->assertSuccessful();
});

it('requires auth for production league routes', function () {
    $this->get('/leagues')->assertRedirect(route('login'));
});
