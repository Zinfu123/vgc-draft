<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Usage stats are rebuilt once for all leagues (regulation '') and once per
 * league regulation, so the usage page can filter by regulation.
 *
 * Some databases were loaded from a dump, so the old unique key on
 * pokedex_id may have another name (or be a plain unique index rather than
 * a constraint). Look it up instead of assuming Laravel's default name, and
 * guard each step so a partly applied run can be retried.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('pokemon_usage_stats', 'regulation')) {
            Schema::table('pokemon_usage_stats', function (Blueprint $table) {
                $table->string('regulation', 64)->default('')->after('pokedex_id');
            });
        }

        if (! Schema::hasIndex('pokemon_usage_stats', ['pokedex_id', 'regulation'], 'unique')) {
            Schema::table('pokemon_usage_stats', function (Blueprint $table) {
                $table->unique(['pokedex_id', 'regulation']);
            });
        }

        foreach ($this->uniqueIndexNamesOn('pokemon_usage_stats', ['pokedex_id']) as $indexName) {
            $this->dropUniqueByName('pokemon_usage_stats', $indexName);
        }

        if (! Schema::hasIndex('pokemon_usage_stats', ['regulation'])) {
            Schema::table('pokemon_usage_stats', function (Blueprint $table) {
                $table->index('regulation');
            });
        }

        if (! Schema::hasColumn('pokemon_usage_stats_meta', 'regulation')) {
            Schema::table('pokemon_usage_stats_meta', function (Blueprint $table) {
                $table->string('regulation', 64)->default('')->after('id');
            });
        }

        if (! Schema::hasIndex('pokemon_usage_stats_meta', ['regulation'], 'unique')) {
            Schema::table('pokemon_usage_stats_meta', function (Blueprint $table) {
                $table->unique('regulation');
            });
        }
    }

    public function down(): void
    {
        Schema::table('pokemon_usage_stats_meta', function (Blueprint $table) {
            $table->dropUnique(['regulation']);
            $table->dropColumn('regulation');
        });

        DB::table('pokemon_usage_stats')->where('regulation', '!=', '')->delete();

        Schema::table('pokemon_usage_stats', function (Blueprint $table) {
            $table->unique('pokedex_id');
        });

        Schema::table('pokemon_usage_stats', function (Blueprint $table) {
            $table->dropIndex(['regulation']);
            $table->dropUnique(['pokedex_id', 'regulation']);
            $table->dropColumn('regulation');
        });
    }

    /**
     * Names of the non-primary unique indexes covering exactly these columns.
     *
     * @param  list<string>  $columns
     * @return list<string>
     */
    private function uniqueIndexNamesOn(string $table, array $columns): array
    {
        return collect(Schema::getIndexes($table))
            ->filter(fn (array $index): bool => $index['unique'] && ! $index['primary'] && $index['columns'] === $columns)
            ->pluck('name')
            ->values()
            ->all();
    }

    private function dropUniqueByName(string $table, string $indexName): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::statement(sprintf('alter table "%s" drop constraint if exists "%s"', $table, $indexName));
            DB::statement(sprintf('drop index if exists "%s"', $indexName));

            return;
        }

        Schema::table($table, function (Blueprint $blueprint) use ($indexName) {
            $blueprint->dropUnique($indexName);
        });
    }
};
