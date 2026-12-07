<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Adds the Pokémon Champions Regulation MB version group, which coexists with
 * the existing Reg MA group. MB shares the Mega battle mechanic ([2]) with MA
 * and is sourced from @pkmn/mods@0.10.11. The MA row is relabeled for clarity.
 */
return new class extends Migration
{
    public function up(): void
    {
        $now = now();

        DB::table('version_groups')
            ->where('slug', 'champions-reg-ma')
            ->update(['name' => 'Pokémon Champions (Reg MA)', 'updated_at' => $now]);

        DB::table('version_groups')->insertOrIgnore([
            'slug' => 'champions-reg-mb',
            'generation' => 9,
            'sort_order' => 300,
            'name' => 'Pokémon Champions (Reg MB)',
            'showdown_format_key' => null,
            'showdown_ladder_rating' => null,
            'generational_mechanics' => json_encode([2]),
            'created_at' => $now,
            'updated_at' => $now,
        ]);
    }

    public function down(): void
    {
        DB::table('version_groups')->where('slug', 'champions-reg-mb')->delete();

        DB::table('version_groups')
            ->where('slug', 'champions-reg-ma')
            ->update(['name' => 'Pokémon Champions', 'updated_at' => now()]);
    }
};
