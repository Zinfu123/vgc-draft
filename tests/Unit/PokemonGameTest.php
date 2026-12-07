<?php

use App\Enums\PokemonGame;

it('maps each game to a version group slug', function (PokemonGame $game, string $slug) {
    expect($game->versionGroupSlug())->toBe($slug);
})->with([
    'scarlet/violet' => [PokemonGame::ScarletViolet, 'scarlet-violet'],
    'champions reg ma' => [PokemonGame::Champions, 'champions-reg-ma'],
    'champions reg mb' => [PokemonGame::ChampionsRegMb, 'champions-reg-mb'],
    'champions reg mc' => [PokemonGame::ChampionsRegMc, 'champions-reg-mc'],
    'champions reg md' => [PokemonGame::ChampionsRegMd, 'champions-reg-md'],
]);

it('exposes each later champions regulation as an available gen 9 game', function (PokemonGame $game, string $label) {
    expect($game->isAvailable())->toBeTrue()
        ->and($game->generation())->toBe(9)
        ->and($game->label())->toBe($label);
})->with([
    'reg mc' => [PokemonGame::ChampionsRegMc, 'Pokémon Champions (Reg MC)'],
    'reg md' => [PokemonGame::ChampionsRegMd, 'Pokémon Champions (Reg MD)'],
]);

it('exposes champions reg mb as an available gen 9 game with a distinct label', function () {
    expect(PokemonGame::ChampionsRegMb->isAvailable())->toBeTrue()
        ->and(PokemonGame::ChampionsRegMb->generation())->toBe(9)
        ->and(PokemonGame::ChampionsRegMb->label())->toBe('Pokémon Champions (Reg MB)')
        ->and(PokemonGame::Champions->label())->toBe('Pokémon Champions (Reg MA)');
});

it('keeps the legacy champions value stable for existing leagues', function () {
    expect(PokemonGame::Champions->value)->toBe('champions')
        ->and(PokemonGame::ChampionsRegMb->value)->toBe('champions_reg_mb');
});
