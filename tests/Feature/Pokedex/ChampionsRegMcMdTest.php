<?php

use App\Enums\PokemonGame;
use App\Modules\Pokedex\Models\Pokedex;
use App\Modules\Pokedex\Models\VersionGroup;
use App\Modules\Pokedex\Services\RegulationRegistry;

uses(\Illuminate\Foundation\Testing\RefreshDatabase::class);

it('creates the reg mc and md version groups with the mega mechanic', function (string $slug, string $name, int $sortOrder) {
    $versionGroup = VersionGroup::query()->where('slug', $slug)->first();

    expect($versionGroup)->not->toBeNull()
        ->and($versionGroup->generation)->toBe(9)
        ->and($versionGroup->isMegaMechanic())->toBeTrue()
        ->and($versionGroup->isTeraMechanic())->toBeFalse()
        ->and($versionGroup->name)->toBe($name)
        ->and($versionGroup->sort_order)->toBe($sortOrder);
})->with([
    'reg mc' => ['champions-reg-mc', 'Pokémon Champions (Reg MC)', 400],
    'reg md' => ['champions-reg-md', 'Pokémon Champions (Reg MD)', 500],
]);

it('orders the champions regulations chronologically', function () {
    $slugs = VersionGroup::query()
        ->where('slug', 'like', 'champions-reg-%')
        ->orderBy('sort_order')
        ->pluck('slug')
        ->all();

    expect($slugs)->toBe(['champions-reg-ma', 'champions-reg-mb', 'champions-reg-mc', 'champions-reg-md']);
});

it('adds pokedex rows for formes introduced in reg mc and md', function (string $name) {
    expect(Pokedex::query()->where('name', $name)->exists())->toBeTrue();
})->with([
    'absol-mega-z',
    'garchomp-mega-z',
    'lucario-mega-z',
    'golisopod-mega',
    'baxcalibur-mega',
    'heatran-mega',
    'greninja-bond',
    'tatsugiri-curly-mega',
]);

it('lists reg mc and md as selectable regulations', function (string $slug) {
    expect(app(RegulationRegistry::class)->isSelectable($slug, 9))->toBeTrue()
        ->and(app(RegulationRegistry::class)->gameFor($slug))->toBe(PokemonGame::Champions);
})->with(['champions-reg-mc', 'champions-reg-md']);
