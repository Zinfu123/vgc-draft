<?php

use Illuminate\Support\Facades\DB;

uses(\Illuminate\Foundation\Testing\RefreshDatabase::class);

function seedHomeSpritePokedexRow(string $name, float $nationaldexId, ?string $spriteUrl): void
{
    DB::table('pokedex')->updateOrInsert(['name' => $name], [
        'nationaldex_id' => $nationaldexId,
        'type1' => 'Normal',
        'type2' => '-',
        'sprite_url' => $spriteUrl,
        'created_at' => now(),
        'updated_at' => now(),
    ]);
}

function homeRenderMigration(): object
{
    return require database_path('migrations/2026_12_07_233000_point_pokedex_sprite_urls_at_home_renders.php');
}

const HOME_BASE = 'https://raw.githubusercontent.com/PokeAPI/sprites/master/sprites/pokemon/other/home/';
const COLOURED_BASE = 'https://raw.githubusercontent.com/Autumnchi/coloured-home-sprites/main/';

it('points pokedex rows at their PokeAPI HOME render', function (string $name, float $dexId, string $expectedFile) {
    seedHomeSpritePokedexRow($name, $dexId, COLOURED_BASE.$name.'.png');

    homeRenderMigration()->up();

    expect(DB::table('pokedex')->where('name', $name)->value('sprite_url'))->toBe(HOME_BASE.$expectedFile);
})->with([
    'base species' => ['pikachu', 25, '25.png'],
    'default forme' => ['landorus', 645, '645.png'],
    'therian forme' => ['landorus-therian', 645.001, '10021.png'],
    'regional forme' => ['tauros-paldea-fire', 128.002, '10251.png'],
    'type forme' => ['arceus-fire', 493.006, '493-fire.png'],
    'champions mega' => ['crabominable-mega', 740.001, '10315.png'],
    'base species stand-in' => ['eevee-starter', 133.001, '133.png'],
]);

it('every map entry is a pokemon id or a dex-form file name', function () {
    $keys = json_decode((string) file_get_contents(resource_path('js/lib/pokemonHomeSprites.json')), true);

    expect($keys)->toHaveKeys(['pikachu', 'crabominable-mega', 'raichu-mega-x', 'silvally-bug'])
        ->and(collect($keys)->reject(fn (string $file): bool => (bool) preg_match('/^\d+(-[a-z-]+)?$/', $file)))->toBeEmpty();
});

it('leaves rows that are not in the map alone', function () {
    seedHomeSpritePokedexRow('brand-new-forme', 9999.001, null);

    homeRenderMigration()->up();

    expect(DB::table('pokedex')->where('name', 'brand-new-forme')->value('sprite_url'))->toBeNull();
});

it('restores the coloured HOME sprites on rollback', function () {
    seedHomeSpritePokedexRow('pikachu', 25, null);
    seedHomeSpritePokedexRow('crabominable-mega', 740.001, null);

    $migration = homeRenderMigration();
    $migration->up();
    $migration->down();

    expect(DB::table('pokedex')->where('name', 'pikachu')->value('sprite_url'))->toBe(COLOURED_BASE.'pikachu.png')
        ->and(DB::table('pokedex')->where('name', 'crabominable-mega')->value('sprite_url'))->toBe(HOME_BASE.'10315.png');
});
