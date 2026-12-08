<?php

use App\Kernel\Support\ShowdownFormatHelper;

it('collapses showdown tatsugiri forms to a single match key', function (string $raw, string $expectedKey) {
    expect(ShowdownFormatHelper::speciesToMatchKey($raw))->toBe($expectedKey);
})->with([
    'base name' => ['Tatsugiri', 'tatsugiri'],
    'stretchy form' => ['Tatsugiri-Stretchy', 'tatsugiri'],
    'curly form' => ['Tatsugiri-Curly', 'tatsugiri'],
    'droopy form' => ['Tatsugiri-Droopy', 'tatsugiri'],
    'lowercase stretchy' => ['tatsugiri-stretchy', 'tatsugiri'],
    'ash greninja form' => ['Greninja-Ash', 'greninja'],
]);

it('maps showdown paldea tauros forms to pokedex row slugs', function (string $raw, string $expectedKey) {
    expect(ShowdownFormatHelper::speciesToMatchKey($raw))->toBe($expectedKey);
})->with([
    'combat' => ['Tauros-Paldea-Combat', 'tauros-paldea'],
    'blaze' => ['Tauros-Paldea-Blaze', 'tauros-paldea-fire'],
    'aqua' => ['Tauros-Paldea-Aqua', 'tauros-paldea-water'],
]);

it('does not change unrelated species keys', function () {
    expect(ShowdownFormatHelper::speciesToMatchKey('Pikachu'))->toBe('pikachu');
    expect(ShowdownFormatHelper::speciesToMatchKey('Chien-Pao'))->toBe('chien-pao');
});

it('keeps each rotom form as its own species', function (string $raw, string $expectedKey) {
    expect(ShowdownFormatHelper::speciesToMatchKey($raw))->toBe($expectedKey);
})->with([
    'base' => ['Rotom', 'rotom'],
    'wash' => ['Rotom-Wash', 'rotom-wash'],
    'heat' => ['Rotom-Heat', 'rotom-heat'],
    'frost' => ['Rotom-Frost', 'rotom-frost'],
    'mow' => ['Rotom-Mow', 'rotom-mow'],
    'fan' => ['Rotom-Fan', 'rotom-fan'],
]);

it('lets rotom forms fall back to base rotom when matching a roster', function () {
    expect(ShowdownFormatHelper::speciesRosterMatchKeys('Rotom-Wash'))->toBe(['rotom-wash', 'rotom'])
        ->and(ShowdownFormatHelper::speciesRosterMatchKeys('Rotom'))->toBe(['rotom'])
        ->and(ShowdownFormatHelper::speciesRosterMatchKeys('Tatsugiri-Curly'))->toBe(['tatsugiri']);
});
