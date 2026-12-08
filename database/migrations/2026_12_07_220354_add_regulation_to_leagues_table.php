<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Leagues now store their regulation (version group slug) directly, so adding a
 * regulation no longer needs a PokemonGame enum case. Existing leagues are
 * backfilled from pokemon_game, which is reduced to the game family.
 */
return new class extends Migration
{
    /**
     * @var array<string, array{regulation: string, game: string}>
     */
    private const LEGACY_GAMES = [
        'scarlet_violet' => ['regulation' => 'scarlet-violet', 'game' => 'scarlet_violet'],
        'champions' => ['regulation' => 'champions-reg-ma', 'game' => 'champions'],
        'champions_reg_mb' => ['regulation' => 'champions-reg-mb', 'game' => 'champions'],
        'champions_reg_mc' => ['regulation' => 'champions-reg-mc', 'game' => 'champions'],
        'champions_reg_md' => ['regulation' => 'champions-reg-md', 'game' => 'champions'],
    ];

    public function up(): void
    {
        Schema::table('leagues', function (Blueprint $table) {
            $table->string('regulation', 64)->nullable()->after('pokemon_game');
        });

        foreach (self::LEGACY_GAMES as $legacy => $mapping) {
            DB::table('leagues')
                ->where('pokemon_game', $legacy)
                ->update(['regulation' => $mapping['regulation'], 'pokemon_game' => $mapping['game']]);
        }

        DB::table('leagues')->whereNull('regulation')->update(['regulation' => 'scarlet-violet']);
    }

    public function down(): void
    {
        Schema::table('leagues', function (Blueprint $table) {
            $table->dropColumn('regulation');
        });
    }
};
