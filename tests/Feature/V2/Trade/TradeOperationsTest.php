<?php

use App\Models\User;

uses(\Illuminate\Foundation\Testing\RefreshDatabase::class);

it('no longer serves the v2 league trades index preview path', function () {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->get('/v2/leagues/42/trades')
        ->assertNotFound();
})->group('v2');

it('no longer serves the v2 league trades create preview path', function () {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->post('/v2/leagues/42/trades', ['offered' => [1], 'requested' => [2]])
        ->assertNotFound();
});

it('no longer serves the v2 league trades free-agency preview path', function () {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->post('/v2/leagues/42/trades/free-agency', ['offered' => [1], 'requested' => [2]])
        ->assertNotFound();
});

it('no longer serves the v2 league trades respond preview path', function () {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->put('/v2/leagues/42/trades/7', ['action' => 'accept'])
        ->assertNotFound();
});

it('no longer serves the v2 league set-team-trades preview path', function () {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->post('/v2/leagues/42/trades/set-team-trades', ['trades' => 3])
        ->assertNotFound();
});

it('registers trade module auditor', function () {
    $this->artisan('module:audit Trade')
        ->expectsOutputToContain('Trade')
        ->assertSuccessful();
});

it('requires auth for production trade routes', function () {
    $this->get('/leagues/1/trades')->assertRedirect(route('login'));
});
