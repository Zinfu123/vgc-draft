<?php

use Illuminate\Support\Facades\DB;

uses(\Illuminate\Foundation\Testing\RefreshDatabase::class);

function seedPokedexRow(string $name, float $nationaldexId, ?string $spriteUrl): void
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

function runSpriteBackfill(): object
{
    return require database_path('migrations/2026_12_07_230000_backfill_missing_pokedex_sprite_urls.php');
}

it('points Champions Megas at their PokeAPI HOME sprite', function () {
    seedPokedexRow('crabominable-mega', 740.001, null);
    seedPokedexRow('raichu-mega-x', 26.002, null);
    seedPokedexRow('floette-eternal-mega', 670.002, null);

    runSpriteBackfill()->up();

    expect(DB::table('pokedex')->where('name', 'crabominable-mega')->value('sprite_url'))
        ->toBe('https://raw.githubusercontent.com/PokeAPI/sprites/master/sprites/pokemon/other/home/10315.png')
        ->and(DB::table('pokedex')->where('name', 'raichu-mega-x')->value('sprite_url'))
        ->toBe('https://raw.githubusercontent.com/PokeAPI/sprites/master/sprites/pokemon/other/home/10304.png')
        ->and(DB::table('pokedex')->where('name', 'floette-eternal-mega')->value('sprite_url'))
        ->toBe('https://raw.githubusercontent.com/PokeAPI/sprites/master/sprites/pokemon/other/home/10296.png');
});

it('uses the base species sprite for type and cosmetic formes', function () {
    $broken = 'https://raw.githubusercontent.com/Autumnchi/coloured-home-sprites/main/silvally-fire.png';
    seedPokedexRow('silvally-fire', 773.007, $broken);
    seedPokedexRow('pichu-spiky-eared', 172.001, null);

    runSpriteBackfill()->up();

    expect(DB::table('pokedex')->where('name', 'silvally-fire')->value('sprite_url'))
        ->toBe('https://raw.githubusercontent.com/Autumnchi/coloured-home-sprites/main/silvally.png')
        ->and(DB::table('pokedex')->where('name', 'pichu-spiky-eared')->value('sprite_url'))
        ->toBe('https://raw.githubusercontent.com/Autumnchi/coloured-home-sprites/main/pichu.png');
});

it('leaves Pokémon that already have a working sprite alone', function () {
    $sprite = 'https://raw.githubusercontent.com/Autumnchi/coloured-home-sprites/main/rotom-wash.png';
    seedPokedexRow('rotom-wash', 479.002, $sprite);

    runSpriteBackfill()->up();

    expect(DB::table('pokedex')->where('name', 'rotom-wash')->value('sprite_url'))->toBe($sprite);
});

it('restores the previous values on rollback', function () {
    seedPokedexRow('crabominable-mega', 740.001, null);
    seedPokedexRow('silvally-fire', 773.007, null);

    $migration = runSpriteBackfill();
    $migration->up();
    $migration->down();

    expect(DB::table('pokedex')->where('name', 'crabominable-mega')->value('sprite_url'))->toBeNull()
        ->and(DB::table('pokedex')->where('name', 'silvally-fire')->value('sprite_url'))
        ->toBe('https://raw.githubusercontent.com/Autumnchi/coloured-home-sprites/main/silvally-fire.png');
});
