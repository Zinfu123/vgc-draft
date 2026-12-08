<?php

use App\Models\User;
use Inertia\Testing\AssertableInertia;

uses(\Illuminate\Foundation\Testing\RefreshDatabase::class);

beforeEach(function () {
    config([
        'app.site_admin_emails' => ['site-admin@example.test'],
    ]);
});

it('flags site admins in the shared auth props', function () {
    $admin = User::factory()->create(['email' => 'Site-Admin@example.test']);

    $this->actingAs($admin)
        ->get(route('dashboard'))
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('auth.isSiteAdmin', true)
        );
});

it('does not flag regular players as site admins', function () {
    $player = User::factory()->create(['email' => 'player@example.test']);

    $this->actingAs($player)
        ->get(route('dashboard'))
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('auth.isSiteAdmin', false)
        );
});

it('treats site admins listed by discord id the same as by email', function () {
    config(['app.site_admin_discord_ids' => ['123456789']]);
    $admin = User::factory()->create(['email' => 'other@example.test', 'discord_id' => '123456789']);

    expect($admin->can('site-admin'))->toBeTrue()
        ->and($admin->can('manage-pool-templates'))->toBeTrue();
});

it('shares the feedback link when one is configured', function () {
    config(['app.feedback_url' => 'https://example.test/feedback']);

    $this->actingAs(User::factory()->create())
        ->get(route('dashboard'))
        ->assertInertia(fn (AssertableInertia $page) => $page->where('feedbackUrl', 'https://example.test/feedback'));
});

it('shares no feedback link when none is configured', function () {
    config(['app.feedback_url' => null]);

    $this->actingAs(User::factory()->create())
        ->get(route('dashboard'))
        ->assertInertia(fn (AssertableInertia $page) => $page->where('feedbackUrl', null));
});

it('shares only the current location in the ziggy prop because @routes already holds the route list', function () {
    $this->actingAs(User::factory()->create())
        ->get(route('dashboard'))
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('ziggy', ['location' => route('dashboard')])
        );
});

it('still shares the full route list to ziggy when SSR is enabled', function () {
    config(['inertia.ssr.enabled' => true]);

    $this->actingAs(User::factory()->create())
        ->get(route('dashboard'))
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->has('ziggy.routes')
            ->where('ziggy.location', route('dashboard'))
        );
});
