<?php

use App\Models\User;

uses(\Illuminate\Foundation\Testing\RefreshDatabase::class);

it('no longer serves the v2 league admin playoffs preview path', function () {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->get('/v2/leagues/42/admin/playoffs')
        ->assertNotFound();
})->group('v2');

it('no longer serves the v2 league admin playoffs update preview path', function () {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->patch('/v2/leagues/42/admin/playoffs', ['format' => 'single_elimination'])
        ->assertNotFound();
});

it('no longer serves the v2 league admin playoffs generate preview path', function () {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->post('/v2/leagues/42/admin/playoffs/generate')
        ->assertNotFound();
});

it('no longer serves the v2 league admin playoffs record preview path', function () {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->post('/v2/leagues/42/admin/playoffs/record', ['playoff_match_id' => 1])
        ->assertNotFound();
});

it('no longer serves the v2 league admin playoffs reset preview path', function () {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->post('/v2/leagues/42/admin/playoffs/reset')
        ->assertNotFound();
});

it('registers playoffs module auditor', function () {
    $this->artisan('module:audit Playoffs')
        ->expectsOutputToContain('Playoffs')
        ->assertSuccessful();
});

it('requires auth for production playoffs routes', function () {
    $this->get('/leagues/1/admin/playoffs')->assertRedirect(route('login'));
});
