<?php

use App\Enums\PokemonGame;
use App\Modules\Pokedex\Enums\GenerationalMechanic;
use App\Modules\Pokedex\Services\RegulationRegistry;

it('reads every regulation from config/regulations.json keyed by slug', function () {
    $json = json_decode(file_get_contents(config_path('regulations.json')), true);

    expect(array_keys(app(RegulationRegistry::class)->all()))
        ->toBe(array_column($json, 'slug'));
});

it('lists selectable regulations oldest first', function () {
    expect(array_column(app(RegulationRegistry::class)->selectable(), 'slug'))
        ->toBe(['scarlet-violet', 'champions-reg-ma', 'champions-reg-mb', 'champions-reg-mc', 'champions-reg-md']);
});

it('checks a regulation against the league generation', function () {
    $registry = app(RegulationRegistry::class);

    expect($registry->isSelectable('champions-reg-md', 9))->toBeTrue()
        ->and($registry->isSelectable('champions-reg-md', 8))->toBeFalse()
        ->and($registry->isSelectable('not-a-regulation'))->toBeFalse();
});

it('maps a regulation to its game family and mechanics', function () {
    $registry = app(RegulationRegistry::class);

    expect($registry->gameFor('champions-reg-mb'))->toBe(PokemonGame::Champions)
        ->and($registry->gameFor('scarlet-violet'))->toBe(PokemonGame::ScarletViolet)
        ->and($registry->mechanicsFor('champions-reg-mb'))->toBe([GenerationalMechanic::Mega->value])
        ->and($registry->mechanicsFor('scarlet-violet'))->toBe([GenerationalMechanic::Tera->value])
        ->and($registry->label('champions-reg-md'))->toBe('Pokémon Champions (Reg MD)');
});

it('derives the showdown sources from the regulation list', function () {
    expect(config('pokemon.version_group_sources'))->toMatchArray([
        'scarlet-violet' => ['mod' => null, 'gen' => 9],
        'champions-reg-md' => ['mod' => 'champions', 'gen' => 9],
    ]);
});
