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
