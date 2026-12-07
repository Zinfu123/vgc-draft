<?php

use App\Enums\PokemonGame;

it('keeps the game family values stable for existing leagues', function () {
    expect(array_map(fn (PokemonGame $game): string => $game->value, PokemonGame::cases()))
        ->toBe(['scarlet_violet', 'champions']);
});

it('labels each game family', function (PokemonGame $game, string $label) {
    expect($game->label())->toBe($label);
})->with([
    'scarlet/violet' => [PokemonGame::ScarletViolet, 'Pokémon Scarlet & Violet'],
    'champions' => [PokemonGame::Champions, 'Pokémon Champions'],
]);

it('falls back to the first regulation of a game for leagues without one', function (PokemonGame $game, string $slug) {
    expect($game->versionGroupSlug())->toBe($slug);
})->with([
    'scarlet/violet' => [PokemonGame::ScarletViolet, 'scarlet-violet'],
    'champions' => [PokemonGame::Champions, 'champions-reg-ma'],
]);
