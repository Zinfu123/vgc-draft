<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Adds the Pokémon Champions Regulation MC and MD version groups, which coexist
 * with Reg MA and MB. MC is sourced from @pkmn/mods@0.11.0 (the last release in
 * which it was the current regulation) and MD from @pkmn/mods@0.11.2.
 */
return new class extends Migration
{
    /**
     * @return array<int, array{slug: string, sort_order: int, name: string}>
     */
    private function regulations(): array
    {
        return [
            ['slug' => 'champions-reg-mc', 'sort_order' => 400, 'name' => 'Pokémon Champions (Reg MC)'],
            ['slug' => 'champions-reg-md', 'sort_order' => 500, 'name' => 'Pokémon Champions (Reg MD)'],
        ];
    }

    public function up(): void
    {
        $now = now();

        foreach ($this->regulations() as $regulation) {
            DB::table('version_groups')->insertOrIgnore([
                'slug' => $regulation['slug'],
                'generation' => 9,
                'sort_order' => $regulation['sort_order'],
                'name' => $regulation['name'],
                'showdown_format_key' => null,
                'showdown_ladder_rating' => null,
                'generational_mechanics' => json_encode([2]),
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }
    }

    public function down(): void
    {
        DB::table('version_groups')->whereIn('slug', array_column($this->regulations(), 'slug'))->delete();
    }
};
