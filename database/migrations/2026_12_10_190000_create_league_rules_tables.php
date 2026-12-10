<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * League rules summary: commissioner-written sections, published versions with their change list,
     * and which version a coach agreed to when joining.
     */
    public function up(): void
    {
        Schema::create('league_rule_sections', function (Blueprint $table) {
            $table->id();
            $table->foreignId('league_id')->constrained('leagues')->cascadeOnDelete();
            $table->string('attached_to', 32)->nullable()->comment('Auto section key this note sits under; null = its own section');
            $table->string('title')->nullable();
            $table->text('body');
            $table->unsignedSmallInteger('position')->default(0);
            $table->timestamps();

            $table->index(['league_id', 'position']);
        });

        Schema::create('league_rule_versions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('league_id')->constrained('leagues')->cascadeOnDelete();
            $table->unsignedInteger('version');
            $table->json('snapshot');
            $table->json('changes');
            $table->string('note', 500)->nullable();
            $table->foreignId('published_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['league_id', 'version']);
        });

        Schema::table('teams', function (Blueprint $table) {
            $table->unsignedInteger('rules_version_accepted')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('teams', function (Blueprint $table) {
            $table->dropColumn('rules_version_accepted');
        });

        Schema::dropIfExists('league_rule_versions');
        Schema::dropIfExists('league_rule_sections');
    }
};
