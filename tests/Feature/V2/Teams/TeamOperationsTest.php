<?php

use App\Models\User;

uses(\Illuminate\Foundation\Testing\RefreshDatabase::class);

it('no longer serves the v2 teams index preview path', function () {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->get('/v2/teams?league_id=1')
        ->assertNotFound();
});

it('no longer serves the v2 team detail preview path', function () {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->get('/v2/teams/42')
        ->assertNotFound();
});

it('no longer serves the v2 team create preview path', function () {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->post('/v2/teams', ['name' => 'Test'])
        ->assertNotFound();
});

it('no longer serves the v2 team edit preview path', function () {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->post('/v2/teams/42', ['name' => 'Test'])
        ->assertNotFound();
});

it('registers teams module auditor', function () {
    $this->artisan('module:audit Teams')
        ->expectsOutputToContain('Teams')
        ->assertSuccessful();
});

it('requires auth for production teams routes', function () {
    $this->get('/teams?league_id=1')->assertRedirect(route('login'));
});
