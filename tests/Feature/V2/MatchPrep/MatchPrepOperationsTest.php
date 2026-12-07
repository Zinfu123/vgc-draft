<?php

use App\Kernel\Contracts\MatchPrepOperations;
use App\Models\User;
use App\Modules\MatchPrep\Services\MatchPrepOperationsService;
use App\Modules\V2\MatchPrep\Http\Controllers\MatchPrepController;
use Illuminate\Support\Facades\Route;

uses(\Illuminate\Foundation\Testing\RefreshDatabase::class);

it('binds the match prep operations contract to the match prep service', function () {
    expect(app(MatchPrepOperations::class))->toBeInstanceOf(MatchPrepOperationsService::class);
});

it('serves every production match prep route from the v2 controller', function (string $routeName) {
    expect(Route::getRoutes()->getByName($routeName)?->getControllerClass())->toBe(MatchPrepController::class);
})->with([
    'match-prep.index',
    'match-prep.update',
    'match-prep.share',
    'match-prep.share.show',
]);

it('renders the match prep index for a user with no leagues', function () {
    $this->actingAs(User::factory()->create())
        ->get('/match-prep')
        ->assertOk()
        ->assertInertia(fn ($page) => $page->component('match-prep/MatchPrepIndex'));
});

it('returns not found when saving prep for an unknown set', function () {
    $this->actingAs(User::factory()->create())
        ->post('/match-prep/999999/share', ['share_enabled' => true])
        ->assertNotFound();
});

it('returns not found for an unknown share link', function () {
    $this->get('/match-prep/share/'.fake()->uuid())->assertNotFound();
});

it('registers the match prep module auditor and passes on an empty database', function () {
    $this->artisan('module:audit', ['module' => 'MatchPrep'])->assertSuccessful();
});
