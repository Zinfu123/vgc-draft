<?php

use App\Kernel\Contracts\UsageStatsPages;
use App\Models\User;
use App\Modules\Stats\Services\UsageStatsPagesService;
use App\Modules\V2\Stats\Http\Controllers\PokemonUsageStatsController;
use Illuminate\Support\Facades\Route;

uses(\Illuminate\Foundation\Testing\RefreshDatabase::class);

it('binds the usage stats contract to the stats service', function () {
    expect(app(UsageStatsPages::class))->toBeInstanceOf(UsageStatsPagesService::class);
});

it('serves the usage stats routes from the v2 controller', function (string $routeName) {
    expect(Route::getRoutes()->getByName($routeName)?->getControllerClass())->toBe(PokemonUsageStatsController::class);
})->with(['usage-stats.index', 'usage-stats.show']);

it('renders the usage stats index with empty stats', function () {
    $this->actingAs(User::factory()->create())
        ->get('/usage-stats')
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('usage-stats/Index')
            ->where('meta.total_picks', 0)
            ->has('rows', 0)
            ->has('charts.top_pick_labels', 0));
});

it('returns not found for an unknown pokemon', function () {
    $this->actingAs(User::factory()->create())
        ->get('/usage-stats/999999')
        ->assertNotFound();
});

it('returns not found for a non-numeric pokemon id', function () {
    $this->actingAs(User::factory()->create())
        ->get('/usage-stats/pikachu')
        ->assertNotFound();
});

it('registers the stats module auditor and passes on an empty database', function () {
    $this->artisan('module:audit', ['module' => 'Stats'])->assertSuccessful();
});
