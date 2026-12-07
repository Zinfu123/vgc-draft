<?php

use App\Kernel\Contracts\LeaguePoolPages;
use App\Models\User;
use App\Modules\League\Services\LeaguePoolPagesService;
use App\Modules\V2\League\Http\Controllers\LeaguePokemonController;
use App\Modules\V2\League\Http\Controllers\LeaguePoolBuilderController;
use App\Modules\V2\League\Http\Controllers\PoolTemplateCatalogController;
use Illuminate\Support\Facades\Route;

uses(\Illuminate\Foundation\Testing\RefreshDatabase::class);

it('binds the league pool pages contract to its service', function () {
    expect(app(LeaguePoolPages::class))->toBeInstanceOf(LeaguePoolPagesService::class);
});

it('serves pool pages from v2 controllers', function (string $routeName, string $controller) {
    expect(Route::getRoutes()->getByName($routeName)?->getControllerClass())->toBe($controller);
})->with([
    ['leagues.pokemon', LeaguePokemonController::class],
    ['leagues.pokemon.create', LeaguePokemonController::class],
    ['pool-templates.index', PoolTemplateCatalogController::class],
    ['pool-templates.preview', PoolTemplateCatalogController::class],
    ['leagues.admin.pool-builder', LeaguePoolBuilderController::class],
    ['leagues.admin.pool-builder.save', LeaguePoolBuilderController::class],
    ['leagues.admin.pool-builder.parse', LeaguePoolBuilderController::class],
    ['leagues.admin.pool-builder.template-source', LeaguePoolBuilderController::class],
    ['leagues.admin.pool-builder.league-source', LeaguePoolBuilderController::class],
]);

it('returns not found for pool pages of an unknown league', function (string $path) {
    $this->actingAs(User::factory()->create())->get($path)->assertNotFound();
})->with([
    '/leagues/999999/pokemon',
    '/leagues/999999/admin/pool-builder',
]);

it('returns not found when parsing a paste for an unknown league', function () {
    $this->actingAs(User::factory()->create())
        ->postJson('/leagues/999999/admin/pool-builder/parse', ['text' => 'mew, 1'])
        ->assertNotFound();
});

it('serves the commissioner pool page routes from the v2 controller', function (string $routeName) {
    expect(Route::getRoutes()->getByName($routeName)?->getControllerClass())
        ->toBe(\App\Modules\V2\League\Http\Controllers\LeaguePokemonAdminController::class);
})->with([
    'leagues.admin.pokemon-pool',
    'leagues.admin.pokemon-templates.index',
    'leagues.admin.pokemon-templates.preview',
    'leagues.admin.pokemon-templates.apply',
    'leagues.admin.pokemon-pool.update',
    'leagues.admin.pokemon-pool.destroy',
    'leagues.admin.pokemon-pool.store',
    'leagues.admin.pokemon-pool.import-csv',
    'leagues.admin.pokedex-search',
]);

it('returns not found when the owner edits a pool entry that does not exist', function () {
    $owner = User::factory()->create();
    $league = \App\Modules\League\Models\League::create([
        'name' => 'Pool League',
        'status' => \App\Modules\League\Enums\LeagueStatus::Registration->value,
        'draft_points' => 100,
        'league_owner' => $owner->id,
    ]);

    $this->actingAs($owner)
        ->patch("/leagues/{$league->id}/admin/pokemon-pool/999999", ['cost' => 5])
        ->assertNotFound();

    $this->actingAs($owner)
        ->delete("/leagues/{$league->id}/admin/pokemon-pool/999999")
        ->assertNotFound();
});

it('has no v1 http controllers left', function () {
    expect(glob(app_path('Modules/*/Controllers/*.php')))->toBe([]);
});
