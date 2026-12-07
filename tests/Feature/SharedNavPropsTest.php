<?php

use App\Models\User;
use Inertia\Testing\AssertableInertia;

uses(\Illuminate\Foundation\Testing\RefreshDatabase::class);

beforeEach(function () {
    config([
        'app.site_admin_emails' => ['site-admin@example.test'],
        'modules.v2.preview_nav' => true,
    ]);
});

it('flags site admins in the shared auth props and shows them the v2 preview bar', function () {
    $admin = User::factory()->create(['email' => 'Site-Admin@example.test']);

    $this->actingAs($admin)
        ->get(route('dashboard'))
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('auth.isSiteAdmin', true)
            ->where('v2Preview.visible', true)
        );
});

it('hides the v2 preview bar and site admin flag from regular players', function () {
    $player = User::factory()->create(['email' => 'player@example.test']);

    $this->actingAs($player)
        ->get(route('dashboard'))
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('auth.isSiteAdmin', false)
            ->where('v2Preview.visible', false)
        );
});

it('treats site admins listed by discord id the same as by email', function () {
    config(['app.site_admin_discord_ids' => ['123456789']]);
    $admin = User::factory()->create(['email' => 'other@example.test', 'discord_id' => '123456789']);

    expect($admin->can('site-admin'))->toBeTrue()
        ->and($admin->can('manage-pool-templates'))->toBeTrue();
});
