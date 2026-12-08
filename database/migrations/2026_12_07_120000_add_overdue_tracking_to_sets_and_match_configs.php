<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sets', function (Blueprint $table) {
            $table->timestamp('deadline_at')->nullable()->after('scheduled_at');
            $table->timestamp('overdue_at')->nullable()->after('deadline_at');
            $table->unsignedBigInteger('forfeit_team_id')->nullable()->after('overdue_at');
        });

        Schema::table('match_configs', function (Blueprint $table) {
            $table->unsignedSmallInteger('overdue_grace_days')->default(2);
        });
    }

    public function down(): void
    {
        Schema::table('sets', function (Blueprint $table) {
            $table->dropColumn(['deadline_at', 'overdue_at', 'forfeit_team_id']);
        });

        Schema::table('match_configs', function (Blueprint $table) {
            $table->dropColumn('overdue_grace_days');
        });
    }
};
