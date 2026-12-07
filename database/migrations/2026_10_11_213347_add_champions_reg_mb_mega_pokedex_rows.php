<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Inserts pokedex rows for Mega Evolutions introduced in Pokémon Champions
 * Regulation MB that have never existed in a previous generation (and therefore
 * have no pre-existing pokedex row). Pre-MB Megas (e.g. Mega Sceptile, Mega
 * Blaziken) already have rows from the XY/ORAS era and are skipped.
 *
 * Names use the "{base}-mega[-x|-y]" convention so toID() matches the Showdown
 * species id consumed by scripts/showdown/generate.mjs. Types mirror the
 * champions mod data. nationaldex_id convention: {dex_number}.{form_index}.
 */
return new class extends Migration
{
    /**
     * @return array<int, array{nationaldex_id: float, name: string, type1: string, type2: string}>
     */
    private function newMegas(): array
    {
        return [
            ['nationaldex_id' => 26.002, 'name' => 'raichu-mega-x', 'type1' => 'Electric', 'type2' => '-'],
            ['nationaldex_id' => 26.003, 'name' => 'raichu-mega-y', 'type1' => 'Electric', 'type2' => '-'],
            ['nationaldex_id' => 398.001, 'name' => 'staraptor-mega', 'type1' => 'Fighting', 'type2' => 'Flying'],
            ['nationaldex_id' => 545.001, 'name' => 'scolipede-mega', 'type1' => 'Bug', 'type2' => 'Poison'],
            ['nationaldex_id' => 560.001, 'name' => 'scrafty-mega', 'type1' => 'Dark', 'type2' => 'Fighting'],
            ['nationaldex_id' => 604.001, 'name' => 'eelektross-mega', 'type1' => 'Electric', 'type2' => '-'],
            ['nationaldex_id' => 668.001, 'name' => 'pyroar-mega', 'type1' => 'Fire', 'type2' => 'Normal'],
            ['nationaldex_id' => 687.001, 'name' => 'malamar-mega', 'type1' => 'Dark', 'type2' => 'Psychic'],
            ['nationaldex_id' => 689.001, 'name' => 'barbaracle-mega', 'type1' => 'Rock', 'type2' => 'Fighting'],
            ['nationaldex_id' => 691.001, 'name' => 'dragalge-mega', 'type1' => 'Poison', 'type2' => 'Dragon'],
            ['nationaldex_id' => 870.001, 'name' => 'falinks-mega', 'type1' => 'Fighting', 'type2' => '-'],
        ];
    }

    public function up(): void
    {
        $now = now();

        foreach ($this->newMegas() as $mega) {
            DB::table('pokedex')->insertOrIgnore([
                'nationaldex_id' => $mega['nationaldex_id'],
                'name' => $mega['name'],
                'type1' => $mega['type1'],
                'type2' => $mega['type2'],
                'sprite_url' => null,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }
    }

    public function down(): void
    {
        $names = array_column($this->newMegas(), 'name');

        DB::table('pokedex')->whereIn('name', $names)->delete();
    }
};
