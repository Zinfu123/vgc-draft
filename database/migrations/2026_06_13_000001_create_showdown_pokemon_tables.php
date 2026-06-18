<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Slug-native tables sourced from Pokemon Showdown. These run alongside the
     * legacy PokeAPI/Serebii tables until the read path is cut over; the old
     * tables are removed in a later drop migration.
     */
    public function up(): void
    {
        Schema::create('moves', function (Blueprint $table) {
            $table->string('slug', 80)->primary();
            $table->string('name', 80);
            $table->unsignedSmallInteger('num')->nullable();
            $table->string('type_slug', 32);
            $table->string('damage_class', 16);
            $table->unsignedSmallInteger('power')->nullable();
            $table->unsignedSmallInteger('accuracy')->nullable();
            $table->text('short_effect')->nullable();
            $table->unsignedTinyInteger('gen')->nullable();
            $table->timestamp('updated_at')->nullable();
        });

        Schema::create('abilities', function (Blueprint $table) {
            $table->string('slug', 80)->primary();
            $table->string('name', 80);
            $table->unsignedSmallInteger('num')->nullable();
            $table->text('short_effect')->nullable();
            $table->text('effect')->nullable();
            $table->unsignedTinyInteger('gen')->nullable();
            $table->timestamp('updated_at')->nullable();
        });

        Schema::create('items', function (Blueprint $table) {
            $table->string('slug', 80)->primary();
            $table->string('name', 80);
            $table->unsignedSmallInteger('num')->nullable();
            $table->text('short_effect')->nullable();
            $table->string('sprite_url')->nullable();
            $table->boolean('is_berry')->default(false);
            $table->unsignedTinyInteger('gen')->nullable();
            $table->timestamp('updated_at')->nullable();
        });

        Schema::create('pokemon_version_data', function (Blueprint $table) {
            $table->id();
            $table->foreignId('pokedex_id')->constrained('pokedex')->cascadeOnDelete();
            $table->foreignId('version_group_id')->constrained('version_groups')->cascadeOnDelete();
            $table->string('showdown_species_id', 80)->nullable();
            $table->unsignedSmallInteger('hp');
            $table->unsignedSmallInteger('atk');
            $table->unsignedSmallInteger('def');
            $table->unsignedSmallInteger('spa');
            $table->unsignedSmallInteger('spd');
            $table->unsignedSmallInteger('spe');
            $table->string('type1');
            $table->string('type2')->nullable();
            $table->string('ability_primary_slug', 80)->nullable();
            $table->string('ability_secondary_slug', 80)->nullable();
            $table->string('ability_hidden_slug', 80)->nullable();
            $table->json('mechanics');
            $table->timestamps();

            $table->unique(['pokedex_id', 'version_group_id'], 'pokemon_version_data_unique');
        });

        Schema::create('pokemon_version_moves', function (Blueprint $table) {
            $table->id();
            $table->foreignId('pokedex_id')->constrained('pokedex')->cascadeOnDelete();
            $table->foreignId('version_group_id')->constrained('version_groups')->cascadeOnDelete();
            $table->string('move_slug', 80);

            $table->unique(['pokedex_id', 'version_group_id', 'move_slug'], 'pokemon_version_moves_unique');
            $table->index(['version_group_id', 'move_slug'], 'pokemon_version_moves_vg_move_idx');
        });

        Schema::create('pokemon_version_abilities', function (Blueprint $table) {
            $table->id();
            $table->foreignId('pokedex_id')->constrained('pokedex')->cascadeOnDelete();
            $table->foreignId('version_group_id')->constrained('version_groups')->cascadeOnDelete();
            $table->string('ability_slug', 80);
            $table->string('ability_name', 80);
            $table->unsignedTinyInteger('slot');
            $table->boolean('is_hidden')->default(false);
            $table->timestamps();

            $table->unique(['pokedex_id', 'version_group_id', 'ability_slug'], 'pokemon_version_abilities_unique');
        });

        Schema::create('version_group_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('version_group_id')->constrained('version_groups')->cascadeOnDelete();
            $table->string('item_slug', 80);
            $table->string('name');
            $table->string('display_name_en')->nullable();
            $table->unsignedInteger('cost')->nullable();
            $table->string('sprite_url')->nullable();
            $table->timestamps();

            $table->unique(['version_group_id', 'item_slug'], 'version_group_items_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('version_group_items');
        Schema::dropIfExists('pokemon_version_abilities');
        Schema::dropIfExists('pokemon_version_moves');
        Schema::dropIfExists('pokemon_version_data');
        Schema::dropIfExists('items');
        Schema::dropIfExists('abilities');
        Schema::dropIfExists('moves');
    }
};
