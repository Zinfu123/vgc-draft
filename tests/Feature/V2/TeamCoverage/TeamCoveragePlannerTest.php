<?php

use App\Models\User;

uses(\Illuminate\Foundation\Testing\RefreshDatabase::class);

it('no longer serves the v2 team coverage index preview path', function () {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->get('/v2/team-coverage')
        ->assertNotFound();
});

it('no longer serves the v2 team coverage pokedex search preview path', function () {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->get('/v2/team-coverage/pokedex-search?search=pika')
        ->assertNotFound();
});

it('no longer serves the v2 team coverage learnset preview path', function () {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->get('/v2/team-coverage/pokedex/25/learnset?game=scarlet-violet')
        ->assertNotFound();
});

it('no longer serves the v2 team coverage roster preview path', function () {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->get('/v2/team-coverage/teams/1/roster')
        ->assertNotFound();
});
