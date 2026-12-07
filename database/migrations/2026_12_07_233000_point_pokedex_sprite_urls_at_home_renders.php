<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Points every pokedex.sprite_url at its PokeAPI HOME render, using the same
 * name-to-sprite map the frontend uses (resources/js/lib/pokemonHomeSprites.json).
 * Rows whose name is not in the map are left alone.
 */
return new class extends Migration
{
    private const POKEAPI_HOME_BASE = 'https://raw.githubusercontent.com/PokeAPI/sprites/master/sprites/pokemon/other/home/';

    private const COLOURED_HOME_BASE = 'https://raw.githubusercontent.com/Autumnchi/coloured-home-sprites/main/';

    /**
     * @return array<string, string>
     */
    private function homeSpriteKeys(): array
    {
        return json_decode(
            (string) file_get_contents(resource_path('js/lib/pokemonHomeSprites.json')),
            true,
            flags: JSON_THROW_ON_ERROR,
        );
    }

    public function up(): void
    {
        foreach ($this->homeSpriteKeys() as $name => $spriteKey) {
            DB::table('pokedex')->where('name', $name)->update([
                'sprite_url' => self::POKEAPI_HOME_BASE.$spriteKey.'.png',
            ]);
        }
    }

    public function down(): void
    {
        foreach (array_keys($this->homeSpriteKeys()) as $name) {
            DB::table('pokedex')->where('name', $name)->update([
                'sprite_url' => self::COLOURED_HOME_BASE.$name.'.png',
            ]);
        }

        (require database_path('migrations/2026_12_07_230000_backfill_missing_pokedex_sprite_urls.php'))->up();
    }
};
