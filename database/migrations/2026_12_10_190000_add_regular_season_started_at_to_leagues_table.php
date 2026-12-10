<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Records when the regular season began so the free trade window can run for the first day of the season.
     */
    public function up(): void
    {
        Schema::table('leagues', function (Blueprint $table) {
            $table->timestamp('regular_season_started_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('leagues', function (Blueprint $table) {
            $table->dropColumn('regular_season_started_at');
        });
    }
};
