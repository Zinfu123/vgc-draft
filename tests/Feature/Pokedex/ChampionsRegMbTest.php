<?php

use App\Enums\PokemonGame;
use App\Modules\Pokedex\Models\Pokedex;
use App\Modules\Pokedex\Models\VersionGroup;

uses(\Illuminate\Foundation\Testing\RefreshDatabase::class);

it('creates the champions reg mb version group with the mega mechanic', function () {
    $mb = VersionGroup::query()->where('slug', 'champions-reg-mb')->first();

    expect($mb)->not->toBeNull()
        ->and($mb->generation)->toBe(9)
        ->and($mb->isMegaMechanic())->toBeTrue()
        ->and($mb->name)->toBe('Pokémon Champions (Reg MB)');
});

it('relabels the reg ma version group so the two regulations are distinguishable', function () {
    $ma = VersionGroup::query()->where('slug', 'champions-reg-ma')->first();

    expect($ma)->not->toBeNull()
        ->and($ma->name)->toBe('Pokémon Champions (Reg MA)');
});

it('adds pokedex rows for mega evolutions introduced in reg mb', function (string $name) {
    expect(Pokedex::query()->where('name', $name)->exists())->toBeTrue();
})->with([
    'raichu-mega-x',
    'raichu-mega-y',
    'staraptor-mega',
    'scolipede-mega',
    'scrafty-mega',
    'eelektross-mega',
    'pyroar-mega',
    'malamar-mega',
    'barbaracle-mega',
    'dragalge-mega',
    'falinks-mega',
]);

it('resolves the champions reg mb game to an existing version group', function () {
    $slug = PokemonGame::ChampionsRegMb->versionGroupSlug();

    expect(VersionGroup::query()->where('slug', $slug)->exists())->toBeTrue();
});

it('backs every configured showdown source slug with a version group row', function () {
    foreach (array_keys(config('pokemon.version_group_sources')) as $slug) {
        expect(VersionGroup::query()->where('slug', $slug)->exists())
            ->toBeTrue("Missing version_groups row for configured source [{$slug}]");
    }
});

it('maps every game version group slug to a configured showdown source', function () {
    $sources = array_keys(config('pokemon.version_group_sources'));

    foreach (PokemonGame::cases() as $game) {
        expect($sources)->toContain($game->versionGroupSlug());
    }
});
