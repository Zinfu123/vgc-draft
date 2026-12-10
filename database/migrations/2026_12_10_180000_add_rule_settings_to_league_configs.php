<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * League rule settings that used to live only in league spreadsheets: max roster size,
     * trades per coach, and the best-of length of every set.
     */
    public function up(): void
    {
        Schema::table('draft_config', function (Blueprint $table) {
            $table->unsignedSmallInteger('maximum_drafts')->nullable()->after('minimum_drafts');
        });

        Schema::table('leagues', function (Blueprint $table) {
            $table->unsignedSmallInteger('trades_per_team')->default(4)->after('free_trade_window_hours');
        });

        Schema::table('match_configs', function (Blueprint $table) {
            $table->unsignedTinyInteger('best_of')->default(3)->after('round_count');
        });

        // Carry over the trade count admins already set for their teams.
        $perLeague = DB::table('teams')
            ->select('league_id', DB::raw('MAX(trades) as trades'))
            ->groupBy('league_id')
            ->get();

        foreach ($perLeague as $row) {
            DB::table('leagues')->where('id', $row->league_id)->update(['trades_per_team' => max(0, (int) $row->trades)]);
        }
    }

    public function down(): void
    {
        Schema::table('match_configs', function (Blueprint $table) {
            $table->dropColumn('best_of');
        });

        Schema::table('leagues', function (Blueprint $table) {
            $table->dropColumn('trades_per_team');
        });

        Schema::table('draft_config', function (Blueprint $table) {
            $table->dropColumn('maximum_drafts');
        });
    }
};
