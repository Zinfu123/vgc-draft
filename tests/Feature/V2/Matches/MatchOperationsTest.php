<?php

use App\Models\User;

uses(\Illuminate\Foundation\Testing\RefreshDatabase::class);

it('no longer serves the v2 match set detail preview path', function () {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->get('/v2/match/set/42')
        ->assertNotFound();
});

it('no longer serves the v2 match message store preview path', function () {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->post('/v2/match/set/42/messages', ['body' => 'Hello'])
        ->assertNotFound();
});

it('no longer serves the v2 match update preview path', function () {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->put('/v2/match', ['set_id' => 1])
        ->assertNotFound();
});

it('no longer serves the v2 pools create preview path', function () {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->post('/v2/pools/create', ['league_id' => 1])
        ->assertNotFound();
});

it('registers matches module auditor', function () {
    $this->artisan('module:audit Matches')
        ->expectsOutputToContain('Matches')
        ->assertSuccessful();
});

it('requires auth for production match routes', function () {
    $this->get('/match/set/1')->assertRedirect(route('login'));
});
