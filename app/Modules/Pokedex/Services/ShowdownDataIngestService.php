<?php

namespace App\Modules\Pokedex\Services;

use App\Modules\Pokedex\Models\VersionGroup;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use RuntimeException;

class ShowdownDataIngestService
{
    /**
     * Ingest the global Showdown reference tables (moves, abilities, items).
     *
     * @return array{moves: int, abilities: int, items: int}
     */
    public function ingestMetadata(): array
    {
        $base = $this->dataDir();

        $moves = $this->upsertBySlug('moves', "{$base}/moves.csv", [
            'slug', 'name', 'num', 'type_slug', 'damage_class', 'power', 'accuracy', 'short_effect', 'gen',
        ], ['num' => 'int', 'power' => 'int', 'accuracy' => 'int', 'gen' => 'int']);

        $abilities = $this->upsertBySlug('abilities', "{$base}/abilities.csv", [
            'slug', 'name', 'num', 'short_effect', 'effect', 'gen',
        ], ['num' => 'int', 'gen' => 'int']);

        $items = $this->upsertBySlug('items', "{$base}/items.csv", [
            'slug', 'name', 'num', 'short_effect', 'sprite_url', 'is_berry', 'gen',
        ], ['num' => 'int', 'is_berry' => 'bool', 'gen' => 'int']);

        return ['moves' => $moves, 'abilities' => $abilities, 'items' => $items];
    }

    /**
     * Ingest all per-version-group data for a single version group from its CSVs.
     *
     * Legal formes the generator found with no pokedex row (new Megas, etc.) are
     * listed in `new-species.csv` and referenced as `new:<name>`; their pokedex
     * rows are created here so a new regulation needs no pokedex migration.
     *
     * @return array{pokemon: int, moves: int, abilities: int, items: int, unmatched: list<string>, created: list<string>}
     */
    public function ingestVersionGroup(string $slug): array
    {
        $versionGroup = VersionGroup::query()->where('slug', $slug)->first();
        if ($versionGroup === null) {
            throw new InvalidArgumentException("Unknown version group slug: {$slug}");
        }

        $dir = $this->dataDir()."/{$slug}";
        if (! is_dir($dir)) {
            throw new InvalidArgumentException("No generated Showdown data for [{$slug}] at {$dir}. Run `npm run showdown:generate {$slug}`.");
        }

        $versionGroupId = (int) $versionGroup->id;
        $created = $this->createNewSpecies("{$dir}/new-species.csv");
        $validPokedexIds = $this->pokedexIds();
        $newSpeciesIds = $this->pokedexIdsByName();
        $unmatched = [];

        $now = now();
        $pokemonRows = [];
        foreach ($this->readCsv("{$dir}/pokemon.csv") as $row) {
            $pokedexId = $this->resolvePokedexId($row['pokedex_id'], $newSpeciesIds);
            if (! isset($validPokedexIds[$pokedexId])) {
                $unmatched[$row['pokedex_name'] ?? (string) $pokedexId] = true;

                continue;
            }

            $pokemonRows[$pokedexId] = [
                'pokedex_id' => $pokedexId,
                'version_group_id' => $versionGroupId,
                'showdown_species_id' => $this->nullableString($row['showdown_species_id'] ?? null),
                'hp' => (int) $row['hp'],
                'atk' => (int) $row['atk'],
                'def' => (int) $row['def'],
                'spa' => (int) $row['spa'],
                'spd' => (int) $row['spd'],
                'spe' => (int) $row['spe'],
                'type1' => $row['type1'],
                'type2' => $this->nullableString($row['type2'] ?? null),
                'ability_primary_slug' => $this->nullableString($row['ability_primary_slug'] ?? null),
                'ability_secondary_slug' => $this->nullableString($row['ability_secondary_slug'] ?? null),
                'ability_hidden_slug' => $this->nullableString($row['ability_hidden_slug'] ?? null),
                'mechanics' => ($row['mechanics'] ?? '') !== '' ? $row['mechanics'] : '{}',
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }

        $moveRows = [];
        foreach ($this->readCsv("{$dir}/movesets.csv") as $row) {
            $pokedexId = $this->resolvePokedexId($row['pokedex_id'], $newSpeciesIds);
            if (! isset($validPokedexIds[$pokedexId])) {
                continue;
            }
            $moveRows["{$pokedexId}:{$row['move_slug']}"] = [
                'pokedex_id' => $pokedexId,
                'version_group_id' => $versionGroupId,
                'move_slug' => $row['move_slug'],
            ];
        }

        $abilityRows = [];
        foreach ($this->readCsv("{$dir}/abilities.csv") as $row) {
            $pokedexId = $this->resolvePokedexId($row['pokedex_id'], $newSpeciesIds);
            if (! isset($validPokedexIds[$pokedexId])) {
                continue;
            }
            $abilityRows["{$pokedexId}:{$row['ability_slug']}"] = [
                'pokedex_id' => $pokedexId,
                'version_group_id' => $versionGroupId,
                'ability_slug' => $row['ability_slug'],
                'ability_name' => $row['ability_name'],
                'slot' => (int) $row['slot'],
                'is_hidden' => (int) $row['is_hidden'],
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }

        $itemRows = [];
        foreach ($this->readCsv("{$dir}/items.csv") as $row) {
            $itemRows[$row['item_slug']] = [
                'version_group_id' => $versionGroupId,
                'item_slug' => $row['item_slug'],
                'name' => $row['name'],
                'display_name_en' => $this->nullableString($row['display_name_en'] ?? null),
                'cost' => $this->nullableInt($row['cost'] ?? null),
                'sprite_url' => $this->nullableString($row['sprite_url'] ?? null),
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }

        DB::transaction(function () use ($versionGroupId, $pokemonRows, $moveRows, $abilityRows, $itemRows): void {
            // Replace this version group's data wholesale (idempotent re-ingest).
            DB::table('pokemon_version_moves')->where('version_group_id', $versionGroupId)->delete();
            DB::table('pokemon_version_abilities')->where('version_group_id', $versionGroupId)->delete();
            DB::table('version_group_items')->where('version_group_id', $versionGroupId)->delete();

            foreach (array_chunk(array_values($pokemonRows), 500) as $chunk) {
                DB::table('pokemon_version_data')->upsert(
                    $chunk,
                    ['pokedex_id', 'version_group_id'],
                    ['showdown_species_id', 'hp', 'atk', 'def', 'spa', 'spd', 'spe', 'type1', 'type2', 'ability_primary_slug', 'ability_secondary_slug', 'ability_hidden_slug', 'mechanics', 'updated_at'],
                );
            }

            foreach (array_chunk(array_values($moveRows), 1000) as $chunk) {
                DB::table('pokemon_version_moves')->insert($chunk);
            }
            foreach (array_chunk(array_values($abilityRows), 500) as $chunk) {
                DB::table('pokemon_version_abilities')->insert($chunk);
            }
            foreach (array_chunk(array_values($itemRows), 500) as $chunk) {
                DB::table('version_group_items')->insert($chunk);
            }
        });

        return [
            'pokemon' => count($pokemonRows),
            'moves' => count($moveRows),
            'abilities' => count($abilityRows),
            'items' => count($itemRows),
            'unmatched' => array_keys($unmatched),
            'created' => $created,
        ];
    }

    /**
     * @param  list<string>  $columns
     * @param  array<string, 'int'|'bool'>  $numeric
     */
    private function upsertBySlug(string $table, string $path, array $columns, array $numeric): int
    {
        $now = now();
        $rows = [];
        foreach ($this->readCsv($path) as $row) {
            $record = [];
            foreach ($columns as $column) {
                $value = $row[$column] ?? null;
                $record[$column] = match ($numeric[$column] ?? null) {
                    'int' => $this->nullableInt($value),
                    'bool' => (int) ($value === '1' || $value === 'true'),
                    default => $value,
                };
            }
            $record['updated_at'] = $now;
            $rows[] = $record;
        }

        $update = array_values(array_filter($columns, static fn (string $c): bool => $c !== 'slug'));
        $update[] = 'updated_at';

        foreach (array_chunk($rows, 500) as $chunk) {
            DB::table($table)->upsert($chunk, ['slug'], $update);
        }

        return count($rows);
    }

    /**
     * Create pokedex rows for new formes listed by the generator. The
     * nationaldex_id follows the {dex_number}.{form_index} convention, taking
     * the next free form index for that dex number.
     *
     * @return list<string> Names of the pokedex rows created.
     */
    private function createNewSpecies(string $path): array
    {
        if (! is_readable($path)) {
            return [];
        }

        $created = [];
        $now = now();

        foreach ($this->readCsv($path) as $row) {
            $name = $row['pokedex_name'];
            if ($name === '' || DB::table('pokedex')->where('name', $name)->exists()) {
                continue;
            }

            $dexNumber = (int) $row['nationaldex_number'];
            $highestFormId = (float) (DB::table('pokedex')
                ->where('nationaldex_id', '>=', $dexNumber)
                ->where('nationaldex_id', '<', $dexNumber + 1)
                ->max('nationaldex_id') ?? $dexNumber);
            $formIndex = (int) round(($highestFormId - $dexNumber) * 1000) + 1;

            DB::table('pokedex')->insert([
                'nationaldex_id' => round($dexNumber + $formIndex / 1000, 3),
                'name' => $name,
                'type1' => $row['type1'],
                'type2' => $row['type2'] !== '' ? $row['type2'] : '-',
                'sprite_url' => null,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
            $created[] = $name;
        }

        return $created;
    }

    /**
     * Resolve a CSV pokedex_id: a numeric id, or `new:<name>` for a forme created from new-species.csv.
     *
     * @param  array<string, int>  $idsByName
     */
    private function resolvePokedexId(string $value, array $idsByName): int
    {
        if (str_starts_with($value, 'new:')) {
            return $idsByName[substr($value, 4)] ?? 0;
        }

        return (int) $value;
    }

    /**
     * @return array<string, int>
     */
    private function pokedexIdsByName(): array
    {
        return DB::table('pokedex')->pluck('id', 'name')->map(fn ($id): int => (int) $id)->all();
    }

    /**
     * @return array<int, true> Set of valid pokedex ids keyed for O(1) lookup.
     */
    private function pokedexIds(): array
    {
        $ids = [];
        foreach (DB::table('pokedex')->pluck('id') as $id) {
            $ids[(int) $id] = true;
        }

        return $ids;
    }

    /**
     * @return iterable<array<string, string>>
     */
    private function readCsv(string $path): iterable
    {
        if (! is_readable($path)) {
            throw new InvalidArgumentException("Showdown CSV not found or unreadable: {$path}");
        }

        $handle = fopen($path, 'rb');
        if ($handle === false) {
            throw new RuntimeException("Could not open CSV: {$path}");
        }

        try {
            $header = fgetcsv($handle, 0, ',', '"', '\\');
            if ($header === false || $header === [null]) {
                return;
            }
            /** @var list<string> $header */
            $header = array_map(static fn ($h): string => trim((string) $h), $header);

            while (($data = fgetcsv($handle, 0, ',', '"', '\\')) !== false) {
                if ($data === [null]) {
                    continue;
                }
                $data = array_pad($data, count($header), '');
                $data = array_slice($data, 0, count($header));
                $assoc = array_combine($header, array_map(static fn ($v): string => (string) ($v ?? ''), $data));
                yield $assoc;
            }
        } finally {
            fclose($handle);
        }
    }

    private function dataDir(): string
    {
        $relative = (string) config('pokemon.showdown_data_path', 'database/data/showdown');

        return base_path($relative);
    }

    private function nullableString(?string $value): ?string
    {
        if ($value === null) {
            return null;
        }
        $trim = trim($value);

        return $trim === '' ? null : $trim;
    }

    private function nullableInt(?string $value): ?int
    {
        if ($value === null) {
            return null;
        }
        $trim = trim($value);

        return $trim === '' ? null : (int) $trim;
    }
}
