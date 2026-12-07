<?php

use App\Models\User;
use App\Modules\Draft\Models\DraftConfig;
use App\Modules\League\Enums\LeagueStatus;
use App\Modules\League\Models\League;
use Inertia\Testing\AssertableInertia as Assert;

uses(\Illuminate\Foundation\Testing\RefreshDatabase::class);

it('defaults new draft configs to 110 points', function () {
    $league = League::create(['name' => 'Default Points League', 'status' => LeagueStatus::Registration->value, 'league_owner' => User::factory()->create()->id]);

    $config = DraftConfig::create(['league_id' => $league->id]);

    expect(DraftConfig::DEFAULT_DRAFT_POINTS)->toBe(110)
        ->and($config->fresh()->draft_points)->toBe(110);
});

it('creates a missing draft config with 110 points when an admin opens draft settings', function () {
    $owner = User::factory()->create();
    $league = League::create(['name' => 'No Config League', 'status' => LeagueStatus::Registration->value, 'league_owner' => $owner->id]);

    $this->actingAs($owner)
        ->get(route('leagues.admin.draft', $league->id))
        ->assertSuccessful()
        ->assertInertia(fn (Assert $page) => $page->where('draftConfig.draft_points', 110));
});
