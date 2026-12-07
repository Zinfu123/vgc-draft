<?php

use App\Models\User;

uses(\Illuminate\Foundation\Testing\RefreshDatabase::class);

it('no longer serves the v2 draft detail preview path', function () {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->get('/v2/draft/42')
        ->assertNotFound();
});

it('no longer serves the v2 draft wishlist toggle preview path', function () {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->post('/v2/draft/wishlist/toggle', ['league_id' => 1, 'league_pokemon_id' => 1])
        ->assertNotFound();
});

it('no longer serves the v2 draft create preview path', function () {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->post('/v2/draft/create', ['league_id' => 1])
        ->assertNotFound();
});

it('no longer serves the v2 draft pick preview path', function () {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->post('/v2/draft', ['league_id' => 1])
        ->assertNotFound();
});

it('registers draft module auditor', function () {
    $this->artisan('module:audit Draft')
        ->expectsOutputToContain('Draft')
        ->assertSuccessful();
});

it('requires auth for production draft routes', function () {
    $this->get('/draft/1')->assertRedirect(route('login'));
});
