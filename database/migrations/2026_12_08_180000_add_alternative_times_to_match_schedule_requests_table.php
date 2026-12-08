<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * A time request can offer up to two more times besides proposed_at; the opponent picks one.
     */
    public function up(): void
    {
        Schema::table('match_schedule_requests', function (Blueprint $table) {
            $table->json('alternative_times')->nullable()->after('proposed_at');
        });
    }

    public function down(): void
    {
        Schema::table('match_schedule_requests', function (Blueprint $table) {
            $table->dropColumn('alternative_times');
        });
    }
};
