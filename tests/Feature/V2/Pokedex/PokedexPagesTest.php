<?php

use App\Models\User;

uses(\Illuminate\Foundation\Testing\RefreshDatabase::class);

it('no longer serves the v2 pokedex index preview path', function () {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->get('/v2/pokedex?ability=overgrow')
        ->assertNotFound();
});

it('no longer serves the v2 pokedex show preview path', function () {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->get('/v2/pokedex/25?game=scarlet-violet')
        ->assertNotFound();
});

it('no longer serves the v2 pokedex ability show preview path', function () {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->get('/v2/pokedex/abilities/65')
        ->assertNotFound();
});

it('no longer serves the v2 pokedex item show preview path', function () {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->get('/v2/pokedex/items/211')
        ->assertNotFound();
});
