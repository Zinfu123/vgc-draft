<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * A coach's reported score waits here until the opponent confirms it (or it auto-confirms).
     */
    public function up(): void
    {
        Schema::table('sets', function (Blueprint $table) {
            $table->unsignedBigInteger('reported_by_team_id')->nullable()->after('forfeit_team_id');
            $table->unsignedTinyInteger('reported_team1_score')->nullable()->after('reported_by_team_id');
            $table->unsignedTinyInteger('reported_team2_score')->nullable()->after('reported_team1_score');
            $table->timestamp('reported_at')->nullable()->after('reported_team2_score');
        });
    }

    public function down(): void
    {
        Schema::table('sets', function (Blueprint $table) {
            $table->dropColumn(['reported_by_team_id', 'reported_team1_score', 'reported_team2_score', 'reported_at']);
        });
    }
};
