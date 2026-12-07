<?php

use App\Kernel\Contracts\PokepasteOperations;
use App\Models\User;
use App\Modules\Pokepaste\Services\PokepasteOperationsService;
use App\Modules\V2\Pokepaste\Http\Controllers\PokepasteController;
use Illuminate\Support\Facades\Route;

uses(\Illuminate\Foundation\Testing\RefreshDatabase::class);

it('binds the pokepaste operations contract to the pokepaste service', function () {
    expect(app(PokepasteOperations::class))->toBeInstanceOf(PokepasteOperationsService::class);
});

it('serves every production pokepaste route from the v2 controller', function (string $routeName) {
    expect(Route::getRoutes()->getByName($routeName)?->getControllerClass())->toBe(PokepasteController::class);
})->with([
    'pokepaste.show',
    'pokepaste.update',
    'pokepaste.update-details-visible',
    'pokepaste.parse',
]);

it('returns not found for an unknown pokepaste', function () {
    $this->get('/pokepaste/999999999')->assertNotFound();
});

it('returns not found for a non-numeric pokepaste id', function () {
    $this->get('/pokepaste/not-a-paste')->assertNotFound();
});

it('returns not found when updating an unknown pokepaste', function () {
    $this->actingAs(User::factory()->create())
        ->patch('/pokepaste/999999999/details-visible', ['details_visible' => true])
        ->assertNotFound();
});

it('requires authentication to parse a paste', function () {
    $this->post('/pokepaste/1/parse', ['paste' => 'Pikachu'])->assertRedirect('/login');
});

it('registers the pokepaste module auditor and passes on an empty database', function () {
    $this->artisan('module:audit', ['module' => 'Pokepaste'])->assertSuccessful();
});
