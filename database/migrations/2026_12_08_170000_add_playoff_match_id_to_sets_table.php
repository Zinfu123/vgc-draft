<?php

use App\Enums\Playoffs\PlayoffStatus;
use App\Modules\Playoffs\Models\Playoff;
use App\Modules\Playoffs\Services\PlayoffMatchSetSync;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Playoff matches get a linked set so coaches report them on the same match page as the regular season.
     */
    public function up(): void
    {
        Schema::table('sets', function (Blueprint $table) {
            $table->foreignId('playoff_match_id')->nullable()->unique()->after('league_id')->constrained('playoff_matches')->cascadeOnDelete();
        });

        // Give brackets that are already running their match pages.
        $sync = app(PlayoffMatchSetSync::class);
        Playoff::query()
            ->where('status', PlayoffStatus::Active->value)
            ->each(fn (Playoff $playoff) => $sync->syncPlayoff($playoff));
    }

    public function down(): void
    {
        Schema::table('sets', function (Blueprint $table) {
            $table->dropConstrainedForeignId('playoff_match_id');
        });
    }
};
