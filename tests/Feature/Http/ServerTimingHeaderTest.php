<?php

use App\Models\User;

uses(\Illuminate\Foundation\Testing\RefreshDatabase::class);

beforeEach(function () {
    config(['app.site_admin_emails' => ['site-admin@example.test']]);
});

it('adds app and database timings outside production', function () {
    $response = $this->actingAs(User::factory()->create())->get(route('dashboard'));

    $response->assertOk();
    expect($response->headers->get('Server-Timing'))
        ->toMatch('/^app;dur=[\d.]+, db;dur=[\d.]+;desc="\d+ queries"$/');
});

it('hides timings from regular players in production', function () {
    app()->detectEnvironment(fn () => 'production');

    $response = $this->actingAs(User::factory()->create())->get(route('dashboard'));

    $response->assertOk();
    expect($response->headers->has('Server-Timing'))->toBeFalse();
});

it('shows timings to site admins in production', function () {
    app()->detectEnvironment(fn () => 'production');

    $admin = User::factory()->create(['email' => 'site-admin@example.test']);

    $response = $this->actingAs($admin)->get(route('dashboard'));

    $response->assertOk();
    expect($response->headers->get('Server-Timing'))->toContain('queries');
});
