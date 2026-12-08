<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if ($this->schemaIsUpToDate()) {
            return;
        }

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

        $this->dropHeldItemForeignKey();

        foreach (DB::table('set_team_pokepaste_slots')->whereNotNull('version_group_held_item_id')->get(['id', 'version_group_held_item_id']) as $slot) {
            $newId = $remap[(int) $slot->version_group_held_item_id] ?? null;
            DB::table('set_team_pokepaste_slots')
                ->where('id', $slot->id)
                ->update(['version_group_held_item_id' => $newId]);
        }

        if (! $this->heldItemForeignKeyReferences('version_group_items')) {
            try {
                Schema::table('set_team_pokepaste_slots', function (Blueprint $table): void {
                    $table->foreign('version_group_held_item_id')
                        ->references('id')
                        ->on('version_group_items')
                        ->nullOnDelete();
                });
            } catch (\Throwable) {
                // Foreign key already exists.
            }
        }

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

        $this->dropHeldItemForeignKey();

        DB::table('set_team_pokepaste_slots')->update(['version_group_held_item_id' => null]);

        if (! $this->heldItemForeignKeyReferences('version_group_held_items')) {
            try {
                Schema::table('set_team_pokepaste_slots', function (Blueprint $table): void {
                    $table->foreign('version_group_held_item_id')
                        ->references('id')
                        ->on('version_group_held_items')
                        ->nullOnDelete();
                });
            } catch (\Throwable) {
                // Foreign key already exists.
            }
        }
    }

    private function schemaIsUpToDate(): bool
    {
        $legacyDropped = ! Schema::hasTable('version_group_held_items')
            && ! Schema::hasTable('pokemon_generation_data')
            && ! Schema::hasTable('abilities_generation_data')
            && ! Schema::hasTable('pokeapi_move_cache');

        if (! $legacyDropped) {
            return false;
        }

        if (Schema::getConnection()->getDriverName() === 'pgsql') {
            return $this->heldItemForeignKeyReferences('version_group_items');
        }

        return true;
    }

    private function dropHeldItemForeignKey(): void
    {
        if (Schema::getConnection()->getDriverName() === 'pgsql') {
            foreach ($this->heldItemForeignKeyNames() as $constraintName) {
                DB::statement(sprintf(
                    'ALTER TABLE set_team_pokepaste_slots DROP CONSTRAINT IF EXISTS %s',
                    $this->quoteIdentifier($constraintName),
                ));
            }

            return;
        }

        try {
            Schema::table('set_team_pokepaste_slots', function (Blueprint $table): void {
                $table->dropForeign(['version_group_held_item_id']);
            });
        } catch (\Throwable) {
            // Foreign key already dropped or never existed.
        }
    }

    /**
     * @return list<string>
     */
    private function heldItemForeignKeyNames(): array
    {
        $rows = DB::select("
            SELECT tc.constraint_name
            FROM information_schema.table_constraints AS tc
            JOIN information_schema.key_column_usage AS kcu
                ON tc.constraint_name = kcu.constraint_name
                AND tc.table_schema = kcu.table_schema
            WHERE tc.table_schema = current_schema()
              AND tc.table_name = 'set_team_pokepaste_slots'
              AND tc.constraint_type = 'FOREIGN KEY'
              AND kcu.column_name = 'version_group_held_item_id'
        ");

        return array_values(array_map(
            static fn (object $row): string => (string) $row->constraint_name,
            $rows,
        ));
    }

    private function heldItemForeignKeyReferences(string $referencedTable): bool
    {
        if (Schema::getConnection()->getDriverName() === 'pgsql') {
            $result = DB::selectOne('
                SELECT 1
                FROM information_schema.table_constraints AS tc
                JOIN information_schema.key_column_usage AS kcu
                    ON tc.constraint_name = kcu.constraint_name
                    AND tc.table_schema = kcu.table_schema
                JOIN information_schema.constraint_column_usage AS ccu
                    ON ccu.constraint_name = tc.constraint_name
                    AND ccu.table_schema = tc.table_schema
                WHERE tc.table_schema = current_schema()
                  AND tc.table_name = ?
                  AND tc.constraint_type = ?
                  AND kcu.column_name = ?
                  AND ccu.table_name = ?
            ', [
                'set_team_pokepaste_slots',
                'FOREIGN KEY',
                'version_group_held_item_id',
                $referencedTable,
            ]);

            return $result !== null;
        }

        return false;
    }

    private function quoteIdentifier(string $identifier): string
    {
        return '"'.str_replace('"', '""', $identifier).'"';
    }
};
