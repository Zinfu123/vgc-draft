<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Usage stats are rebuilt once for all leagues (regulation '') and once per
 * league regulation, so the usage page can filter by regulation.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('pokemon_usage_stats', function (Blueprint $table) {
            $table->string('regulation', 64)->default('')->after('pokedex_id');
        });

        Schema::table('pokemon_usage_stats', function (Blueprint $table) {
            $table->unique(['pokedex_id', 'regulation']);
        });

        Schema::table('pokemon_usage_stats', function (Blueprint $table) {
            $table->dropUnique(['pokedex_id']);
            $table->index('regulation');
        });

        Schema::table('pokemon_usage_stats_meta', function (Blueprint $table) {
            $table->string('regulation', 64)->default('')->after('id');
            $table->unique('regulation');
        });
    }

    public function down(): void
    {
        Schema::table('pokemon_usage_stats_meta', function (Blueprint $table) {
            $table->dropUnique(['regulation']);
            $table->dropColumn('regulation');
        });

        DB::table('pokemon_usage_stats')->where('regulation', '!=', '')->delete();

        Schema::table('pokemon_usage_stats', function (Blueprint $table) {
            $table->unique('pokedex_id');
        });

        Schema::table('pokemon_usage_stats', function (Blueprint $table) {
            $table->dropIndex(['regulation']);
            $table->dropUnique(['pokedex_id', 'regulation']);
            $table->dropColumn('regulation');
        });
    }
};
