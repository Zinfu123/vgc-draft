<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Repoint pokepaste held-item references from the legacy PokeAPI table to the
        // Showdown-sourced version_group_items table (matching on version group + name),
        // then swap the foreign key.
        $remap = [];
        if (Schema::hasTable('version_group_held_items')) {
            foreach (DB::table('version_group_held_items as legacy')
                ->join('version_group_items as vgi', function ($join): void {
                    $join->on('vgi.version_group_id', '=', 'legacy.version_group_id')
                        ->on('vgi.name', '=', 'legacy.name');
                })
                ->get(['legacy.id as legacy_id', 'vgi.id as new_id']) as $row) {
                $remap[(int) $row->legacy_id] = (int) $row->new_id;
            }
        }

        Schema::table('set_team_pokepaste_slots', function (Blueprint $table): void {
            $table->dropForeign(['version_group_held_item_id']);
        });

        foreach (DB::table('set_team_pokepaste_slots')->whereNotNull('version_group_held_item_id')->get(['id', 'version_group_held_item_id']) as $slot) {
            $newId = $remap[(int) $slot->version_group_held_item_id] ?? null;
            DB::table('set_team_pokepaste_slots')
                ->where('id', $slot->id)
                ->update(['version_group_held_item_id' => $newId]);
        }

        Schema::table('set_team_pokepaste_slots', function (Blueprint $table): void {
            $table->foreign('version_group_held_item_id')
                ->references('id')
                ->on('version_group_items')
                ->nullOnDelete();
        });

        Schema::dropIfExists('version_group_held_items');
        Schema::dropIfExists('abilities_generation_data');
        Schema::dropIfExists('pokemon_generation_data');
        Schema::dropIfExists('pokeapi_move_cache');
    }

    public function down(): void
    {
        Schema::create('pokemon_generation_data', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('pokedex_id')->constrained('pokedex')->cascadeOnDelete();
            $table->foreignId('version_group_id')->constrained('version_groups')->cascadeOnDelete();
            $table->unsignedInteger('pokeapi_pokemon_id')->nullable();
            $table->smallInteger('hp');
            $table->smallInteger('atk');
            $table->smallInteger('def');
            $table->smallInteger('spa');
            $table->smallInteger('spd');
            $table->smallInteger('spe');
            $table->string('type1', 32);
            $table->string('type2', 32)->nullable();
            $table->json('learnset');
            $table->json('mechanics');
            $table->timestamps();
            $table->unsignedInteger('ability_primary_pokeapi_id')->nullable();
            $table->unsignedInteger('ability_secondary_pokeapi_id')->nullable();
            $table->unsignedInteger('ability_hidden_pokeapi_id')->nullable();
            $table->unique(['pokedex_id', 'version_group_id'], 'pgd_pokedex_version_unique');
        });

        Schema::create('abilities_generation_data', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('pokedex_id')->constrained('pokedex')->cascadeOnDelete();
            $table->foreignId('version_group_id')->constrained('version_groups')->cascadeOnDelete();
            $table->unsignedInteger('pokeapi_ability_id');
            $table->string('ability_name', 120);
            $table->smallInteger('slot');
            $table->boolean('is_hidden');
            $table->timestamps();
        });

        Schema::create('version_group_held_items', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('version_group_id')->constrained('version_groups')->cascadeOnDelete();
            $table->unsignedInteger('pokeapi_item_id');
            $table->string('name', 120);
            $table->string('display_name_en', 120)->nullable();
            $table->integer('cost')->nullable();
            $table->string('sprite_url')->nullable();
            $table->timestamps();
        });

        Schema::create('pokeapi_move_cache', function (Blueprint $table): void {
            $table->integer('id')->primary();
            $table->string('name', 80);
            $table->string('type_slug', 32);
            $table->string('damage_class', 16);
            $table->smallInteger('power')->nullable();
            $table->smallInteger('accuracy')->nullable();
            $table->string('ailment_name', 40)->nullable();
            $table->text('short_effect_en')->nullable();
            $table->timestamp('updated_at')->nullable();
        });

        Schema::table('set_team_pokepaste_slots', function (Blueprint $table): void {
            $table->dropForeign(['version_group_held_item_id']);
        });

        DB::table('set_team_pokepaste_slots')->update(['version_group_held_item_id' => null]);

        Schema::table('set_team_pokepaste_slots', function (Blueprint $table): void {
            $table->foreign('version_group_held_item_id')
                ->references('id')
                ->on('version_group_held_items')
                ->nullOnDelete();
        });
    }
};
