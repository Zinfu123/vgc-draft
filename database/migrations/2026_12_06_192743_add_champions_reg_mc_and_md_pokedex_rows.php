<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Inserts pokedex rows for formes first made legal in Pokémon Champions
 * Regulation MC (Mega-Z evolutions and new Megas) and Regulation MD (Mega
 * Heatran, Mega Tatsugiri, Greninja-Bond).
 *
 * Names are chosen so toID() matches the Showdown species id consumed by
 * scripts/showdown/generate.mjs. Cosmetic formes (Squawkabilly plumages,
 * Tatsugiri Droopy/Stretchy) are intentionally omitted, matching how the base
 * forms are modeled. nationaldex_id convention: {dex_number}.{form_index}.
 */
return new class extends Migration
{
    /**
     * @return array<int, array{nationaldex_id: float, name: string, type1: string, type2: string}>
     */
    private function newFormes(): array
    {
        return [
            ['nationaldex_id' => 359.002, 'name' => 'absol-mega-z', 'type1' => 'Dark', 'type2' => 'Ghost'],
            ['nationaldex_id' => 445.002, 'name' => 'garchomp-mega-z', 'type1' => 'Dragon', 'type2' => '-'],
            ['nationaldex_id' => 448.002, 'name' => 'lucario-mega-z', 'type1' => 'Fighting', 'type2' => 'Steel'],
            ['nationaldex_id' => 485.001, 'name' => 'heatran-mega', 'type1' => 'Fire', 'type2' => 'Steel'],
            ['nationaldex_id' => 658.004, 'name' => 'greninja-bond', 'type1' => 'Water', 'type2' => 'Dark'],
            ['nationaldex_id' => 768.001, 'name' => 'golisopod-mega', 'type1' => 'Bug', 'type2' => 'Steel'],
            ['nationaldex_id' => 978.001, 'name' => 'tatsugiri-curly-mega', 'type1' => 'Dragon', 'type2' => 'Water'],
            ['nationaldex_id' => 998.001, 'name' => 'baxcalibur-mega', 'type1' => 'Dragon', 'type2' => 'Ice'],
        ];
    }

    public function up(): void
    {
        $now = now();

        foreach ($this->newFormes() as $forme) {
            DB::table('pokedex')->insertOrIgnore([
                'nationaldex_id' => $forme['nationaldex_id'],
                'name' => $forme['name'],
                'type1' => $forme['type1'],
                'type2' => $forme['type2'],
                'sprite_url' => null,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }
    }

    public function down(): void
    {
        DB::table('pokedex')->whereIn('name', array_column($this->newFormes(), 'name'))->delete();
    }
};
