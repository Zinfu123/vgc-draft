<?php

namespace App\Modules\League\Services;

use App\Enums\PokemonGame;
use App\Models\User;
use App\Modules\League\Enums\LeagueStagingStatus;
use App\Modules\League\Enums\LeagueStatus;
use App\Modules\League\Models\League;
use App\Modules\League\Models\LeaguePokemon;
use App\Modules\League\Models\LeaguePokemonTemplate;
use App\Modules\Pokedex\Models\Pokedex;
use App\Modules\Pokedex\Models\PokemonVersionData;
use App\Modules\Pokedex\Models\VersionGroup;
use App\Modules\Pokedex\Services\DraftPoolPokedexResolver;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;

class LeaguePoolBuilderService
{
    /**
     * Highest national dex number of each generation, used to label a species' generation.
     *
     * @var list<int>
     */
    private const GENERATION_DEX_CEILINGS = [151, 251, 386, 493, 649, 721, 809, 905, 1025];

    private const MAX_PASTE_LINES = 2000;

    public function __construct(private DraftPoolPokedexResolver $pokedexResolver) {}

    /**
     * Pools can be changed only before the draft starts.
     */
    public function isPoolEditable(League $league): bool
    {
        return $league->status === LeagueStatus::Registration
            || ($league->status === LeagueStatus::Staging && $league->staging_sub_status === LeagueStagingStatus::PreDraft);
    }

    /**
     * Every draftable species for a regulation (the league's own by default, canonical pool rows only), plus any
     * Pokémon already in the pool that the game data does not list.
     *
     * @return list<array{id: int, name: string, nationaldex_id: float, sprite_url: string|null, type1: string|null, type2: string|null, bst: int|null, generation: int|null, legal: bool}>
     */
    public function catalog(League $league, ?VersionGroup $versionGroup = null): array
    {
        $versionGroup ??= $league->versionGroup();

        /** @var Collection<int, PokemonVersionData> $versionRows */
        $versionRows = $versionGroup === null
            ? collect()
            : PokemonVersionData::query()
                ->where('version_group_id', $versionGroup->id)
                ->with('pokedex:id,name,nationaldex_id,sprite_url,type1,type2')
                ->get(['id', 'pokedex_id', 'type1', 'type2', 'hp', 'atk', 'def', 'spa', 'spd', 'spe']);

        $hasGameData = $versionRows->isNotEmpty();

        /** @var array<string, array{bst: int, type1: string|null, type2: string|null, exact: bool}> $statsByKey */
        $statsByKey = [];
        foreach ($versionRows as $versionRow) {
            $pokedex = $versionRow->pokedex;
            if ($pokedex === null) {
                continue;
            }

            $key = $this->draftKey((string) $pokedex->name);
            $isExact = strtolower((string) $pokedex->name) === $key;
            if (isset($statsByKey[$key]) && ($statsByKey[$key]['exact'] || ! $isExact)) {
                continue;
            }

            $statsByKey[$key] = [
                'bst' => (int) $versionRow->hp + (int) $versionRow->atk + (int) $versionRow->def
                    + (int) $versionRow->spa + (int) $versionRow->spd + (int) $versionRow->spe,
                'type1' => $versionRow->type1,
                'type2' => $versionRow->type2,
                'exact' => $isExact,
            ];
        }

        $canonicalRows = $hasGameData
            ? $this->canonicalRowsForKeys(array_keys($statsByKey))
            : $this->allCanonicalRows();

        $poolPokedexIds = LeaguePokemon::query()->where('league_id', $league->id)->pluck('pokedex_id')->map(fn ($id): int => (int) $id)->all();
        $catalogIds = $canonicalRows->pluck('id')->map(fn ($id): int => (int) $id)->all();
        $missingPoolIds = array_values(array_diff($poolPokedexIds, $catalogIds));

        $extraRows = $missingPoolIds === []
            ? collect()
            : Pokedex::query()->whereIn('id', $missingPoolIds)->get(['id', 'name', 'nationaldex_id', 'sprite_url', 'type1', 'type2']);

        $entries = [];
        foreach ($canonicalRows as $pokedex) {
            $stats = $statsByKey[$this->draftKey((string) $pokedex->name)] ?? null;
            $entries[] = $this->catalogEntry($pokedex, $stats, true);
        }
        foreach ($extraRows as $pokedex) {
            $entries[] = $this->catalogEntry($pokedex, null, ! $hasGameData);
        }

        usort($entries, fn (array $a, array $b): int => [$a['nationaldex_id'], $a['name']] <=> [$b['nationaldex_id'], $b['name']]);

        return $entries;
    }

    /**
     * @return list<array{pokedex_id: int, league_pokemon_id: int, cost: int, locked: bool, locked_reason: string|null}>
     */
    public function poolState(League $league): array
    {
        $rows = LeaguePokemon::query()
            ->where('league_id', $league->id)
            ->get(['id', 'pokedex_id', 'cost', 'is_drafted', 'drafted_by']);

        $lockReasons = $this->lockReasons($rows);

        return $rows->map(fn (LeaguePokemon $row): array => [
            'pokedex_id' => (int) $row->pokedex_id,
            'league_pokemon_id' => (int) $row->id,
            'cost' => (int) $row->cost,
            'locked' => isset($lockReasons[(int) $row->id]),
            'locked_reason' => $lockReasons[(int) $row->id] ?? null,
        ])->values()->all();
    }

    /**
     * Leagues (other than this one) the user administers that already have a pool to copy.
     *
     * @return list<array{id: int, name: string, pool_count: int}>
     */
    public function copyableLeagues(User $user, League $league): array
    {
        return League::query()
            ->where('id', '!=', $league->id)
            ->where(function ($query) use ($user): void {
                $query->where('league_owner', $user->id)
                    ->orWhereHas('teams', function ($teams) use ($user): void {
                        $teams->where('user_id', $user->id)->where('admin_flag', 1)->whereNull('dropped_at');
                    });
            })
            ->whereHas('leaguePokemon')
            ->withCount('leaguePokemon')
            ->orderByDesc('id')
            ->limit(50)
            ->get(['id', 'name'])
            ->map(fn (League $source): array => [
                'id' => (int) $source->id,
                'name' => (string) $source->name,
                'pool_count' => (int) $source->league_pokemon_count,
            ])
            ->values()
            ->all();
    }

    /**
     * Template rows mapped onto the canonical pool rows the league would use.
     *
     * @return list<array{pokedex_id: int, cost: int}>
     */
    public function templateRows(LeaguePokemonTemplate $template): array
    {
        $template->loadMissing('rows');
        $sources = Pokedex::query()->whereIn('id', $template->rows->pluck('pokedex_id'))->get()->keyBy('id');

        /** @var array<int, int> $costByPokedexId */
        $costByPokedexId = [];
        foreach ($template->rows as $row) {
            $source = $sources->get($row->pokedex_id);
            $pokemon = $source === null ? null : $this->pokedexResolver->resolvePokedex($source);
            if ($pokemon === null) {
                continue;
            }
            $pokemon = $this->foldToDraftSpecies($pokemon);

            $id = (int) $pokemon->id;
            $costByPokedexId[$id] = max($costByPokedexId[$id] ?? 0, (int) $row->cost);
        }

        return $this->costMapToRows($costByPokedexId);
    }

    /**
     * @return list<array{pokedex_id: int, cost: int}>
     */
    public function leagueRows(League $source): array
    {
        return LeaguePokemon::query()
            ->where('league_id', $source->id)
            ->get(['pokedex_id', 'cost'])
            ->map(fn (LeaguePokemon $row): array => ['pokedex_id' => (int) $row->pokedex_id, 'cost' => (int) $row->cost])
            ->values()
            ->all();
    }

    /**
     * Parse pasted spreadsheet rows such as "Iron Hands, 15", "15\tIron Hands" or "Iron Hands - 15".
     * Two numbers on a line are read as "nationaldex_id, cost" to match the existing CSV format.
     * When the first line is a header naming a Pokémon column and a cost column (as in the exported
     * template), those columns are used and rows with a blank cost are skipped.
     *
     * @return array{matched: list<array{line: int, input: string, pokedex_id: int, name: string, cost: int}>, unmatched: list<array{line: int, input: string, reason: string}>, skipped_blank: int}
     */
    public function parsePaste(string $text): array
    {
        $text = preg_replace('/^\xEF\xBB\xBF/', '', $text) ?? $text;
        $lines = preg_split('/\r\n|\r|\n/', $text) ?: [];
        if (count($lines) > self::MAX_PASTE_LINES) {
            throw new InvalidArgumentException('Paste at most '.self::MAX_PASTE_LINES.' lines at a time.');
        }

        $columns = $this->headerColumns($lines);
        $matched = [];
        $unmatched = [];
        $skippedBlank = 0;

        foreach ($lines as $index => $rawLine) {
            $line = trim($rawLine);
            if ($line === '') {
                continue;
            }

            $lineNumber = $index + 1;

            if ($columns !== null) {
                if ($index <= $columns['header_index']) {
                    continue;
                }

                $fields = array_map('trim', str_getcsv($rawLine, $columns['delimiter'], '"', ''));
                $identifier = (string) ($fields[$columns['name']] ?? '');
                $rawCost = (string) ($fields[$columns['cost']] ?? '');

                if ($rawCost === '') {
                    $skippedBlank++;

                    continue;
                }

                if (preg_match('/^\d+$/', $rawCost) !== 1 || $identifier === '') {
                    $unmatched[] = ['line' => $lineNumber, 'input' => $line, 'reason' => 'The cost must be a whole number.'];

                    continue;
                }

                $parsed = [$identifier, (int) $rawCost];
            } else {
                $parsed = $this->splitLine($line);

                if ($parsed === null) {
                    if ($lineNumber > 1 || $matched !== [] || $unmatched !== []) {
                        $unmatched[] = ['line' => $lineNumber, 'input' => $line, 'reason' => 'No cost found on this line.'];
                    }

                    continue;
                }
            }

            [$identifier, $cost] = $parsed;
            $pokemon = is_numeric($identifier)
                ? $this->pokedexResolver->resolveByNationaldexId((float) $identifier)
                : $this->resolveName($identifier);

            if ($pokemon === null) {
                $unmatched[] = ['line' => $lineNumber, 'input' => $line, 'reason' => "Couldn't find a Pokémon called \"{$identifier}\"."];

                continue;
            }

            $matched[] = [
                'line' => $lineNumber,
                'input' => $line,
                'pokedex_id' => (int) $pokemon->id,
                'name' => (string) $pokemon->name,
                'cost' => $cost,
            ];
        }

        return ['matched' => $matched, 'unmatched' => $unmatched, 'skipped_blank' => $skippedBlank];
    }

    /**
     * Find a header row naming a Pokémon column and a cost column.
     *
     * @param  list<string>  $lines
     * @return array{header_index: int, delimiter: string, name: int, cost: int}|null
     */
    private function headerColumns(array $lines): ?array
    {
        foreach ($lines as $index => $rawLine) {
            if (trim($rawLine) === '') {
                continue;
            }

            $delimiter = substr_count($rawLine, "\t") > 0 ? "\t" : (substr_count($rawLine, ';') > substr_count($rawLine, ',') ? ';' : ',');
            $headers = array_map(fn (string $h): string => Str::lower(trim($h)), str_getcsv($rawLine, $delimiter, '"', ''));

            $nameColumn = null;
            $costColumn = null;
            foreach ($headers as $position => $header) {
                if ($nameColumn === null && in_array($header, ['name', 'pokemon', 'pokémon', 'species'], true)) {
                    $nameColumn = $position;
                }
                if ($costColumn === null && in_array($header, ['cost', 'points', 'pts', 'price', 'value'], true)) {
                    $costColumn = $position;
                }
            }

            if ($nameColumn === null || $costColumn === null || count($headers) < 3) {
                return null;
            }

            return ['header_index' => $index, 'delimiter' => $delimiter, 'name' => $nameColumn, 'cost' => $costColumn];
        }

        return null;
    }

    /**
     * Make the league pool match the given rows exactly: add new Pokémon, change costs and remove the rest.
     *
     * @param  list<array{pokedex_id: int, cost: int}>  $rows
     * @return array{added: int, updated: int, removed: int}
     *
     * @throws InvalidArgumentException
     */
    public function save(League $league, array $rows): array
    {
        /** @var array<int, int> $desired */
        $desired = [];
        foreach ($rows as $row) {
            $desired[(int) $row['pokedex_id']] = (int) $row['cost'];
        }

        $pokedex = Pokedex::query()->whereIn('id', array_keys($desired))->get(['id', 'name'])->keyBy('id');
        if ($pokedex->count() !== count($desired)) {
            throw new InvalidArgumentException('Some Pokémon could not be found. Reload the page and try again.');
        }

        $existing = LeaguePokemon::query()->where('league_id', $league->id)->get();
        $toRemove = $existing->filter(fn (LeaguePokemon $row): bool => ! array_key_exists((int) $row->pokedex_id, $desired));

        $lockReasons = $this->lockReasons($toRemove);
        if ($lockReasons !== []) {
            $names = $toRemove->filter(fn (LeaguePokemon $row): bool => isset($lockReasons[(int) $row->id]))
                ->map(fn (LeaguePokemon $row): string => (string) $row->name)
                ->take(5)
                ->implode(', ');

            throw new InvalidArgumentException("These Pokémon are drafted or used in picks, trades or sets and can't be removed: {$names}.");
        }

        return DB::transaction(function () use ($league, $desired, $existing, $toRemove, $pokedex): array {
            $added = 0;
            $updated = 0;
            $existingByPokedexId = $existing->keyBy(fn (LeaguePokemon $row): int => (int) $row->pokedex_id);

            foreach ($desired as $pokedexId => $cost) {
                $current = $existingByPokedexId->get($pokedexId);
                if ($current === null) {
                    LeaguePokemon::query()->create([
                        'league_id' => $league->id,
                        'pokedex_id' => $pokedexId,
                        'name' => (string) $pokedex->get($pokedexId)->name,
                        'cost' => $cost,
                    ]);
                    $added++;

                    continue;
                }

                if ((int) $current->cost !== $cost) {
                    $current->cost = $cost;
                    $current->save();
                    $updated++;
                }
            }

            $removed = 0;
            foreach ($toRemove as $row) {
                $row->delete();
                $removed++;
            }

            return ['added' => $added, 'updated' => $updated, 'removed' => $removed];
        });
    }

    /**
     * @param  Collection<int, LeaguePokemon>  $rows
     * @return array<int, string> league_pokemon id => reason
     */
    private function lockReasons(Collection $rows): array
    {
        if ($rows->isEmpty()) {
            return [];
        }

        $ids = $rows->pluck('id')->all();
        $reasons = [];

        foreach ($rows as $row) {
            if ($row->is_drafted || $row->drafted_by !== null) {
                $reasons[(int) $row->id] = 'Drafted';
            }
        }

        $references = [
            'draft_picks' => 'In a draft pick',
            'trade_pokemon' => 'In a trade',
            'set_team_pokepaste_slots' => 'In a submitted set',
        ];

        foreach ($references as $table => $reason) {
            $referenced = DB::table($table)->whereIn('league_pokemon_id', $ids)->distinct()->pluck('league_pokemon_id');
            foreach ($referenced as $id) {
                $reasons[(int) $id] ??= $reason;
            }
        }

        return $reasons;
    }

    /**
     * @return array{0: string, 1: int}|null
     */
    private function splitLine(string $line): ?array
    {
        $fields = array_values(array_filter(
            array_map(fn (string $field): string => trim($field, " \t\"'"), preg_split('/[,\t;|]/', $line) ?: []),
            fn (string $field): bool => $field !== '',
        ));

        if (count($fields) < 2 && preg_match('/^(.+?)[\s:=\-]+(\d+)$/u', $line, $m) === 1) {
            $fields = [trim($m[1]), $m[2]];
        }

        if (count($fields) < 2) {
            return null;
        }

        $numericFields = array_values(array_filter($fields, fn (string $field): bool => preg_match('/^\d+(\.\d+)?$/', $field) === 1));
        $textFields = array_values(array_filter($fields, fn (string $field): bool => preg_match('/^\d+(\.\d+)?$/', $field) !== 1));

        if ($textFields !== [] && $numericFields !== []) {
            return [$textFields[0], (int) $numericFields[0]];
        }

        if (count($numericFields) >= 2 && preg_match('/^\d+$/', $numericFields[1]) === 1) {
            return [$numericFields[0], (int) $numericFields[1]];
        }

        return null;
    }

    private function resolveName(string $name): ?Pokedex
    {
        $pokemon = $this->pokedexResolver->resolveByName($name);
        if ($pokemon !== null) {
            return $this->foldToDraftSpecies($pokemon);
        }

        $showdownId = preg_replace('/[^a-z0-9]/', '', Str::lower(Str::ascii($name))) ?? '';
        if ($showdownId === '') {
            return null;
        }

        $versionRow = PokemonVersionData::query()->where('showdown_species_id', $showdownId)->with('pokedex')->first();

        $resolved = $versionRow?->pokedex === null ? null : $this->pokedexResolver->resolvePokedex($versionRow->pokedex);

        return $resolved === null ? null : $this->foldToDraftSpecies($resolved);
    }

    /**
     * Draft pools list a species once: Mega and Primal forms are drafted as their base species,
     * on top of the forms the resolver already folds (e.g. Rotom appliances).
     */
    public function draftKey(string $pokedexName): string
    {
        $key = $this->pokedexResolver->canonicalName($pokedexName);

        return preg_replace('/-(mega(-[xyz])?|primal)$/', '', $key) ?? $key;
    }

    private function foldToDraftSpecies(Pokedex $pokemon): Pokedex
    {
        $key = $this->draftKey((string) $pokemon->name);
        if ($key === strtolower((string) $pokemon->name)) {
            return $pokemon;
        }

        return $this->canonicalRowsForKeys([$key])->first() ?? $pokemon;
    }

    /**
     * Regulations (version groups) that have Pokémon data loaded, for the builder's "legal in" filter.
     *
     * @return list<array{id: int, slug: string, name: string}>
     */
    public function regulationOptions(): array
    {
        $labels = [];
        foreach (PokemonGame::cases() as $game) {
            $labels[$game->versionGroupSlug()] = $game->label();
        }

        return VersionGroup::query()
            ->whereIn('id', PokemonVersionData::query()->select('version_group_id')->distinct())
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get(['id', 'slug', 'name'])
            ->map(fn (VersionGroup $group): array => [
                'id' => (int) $group->id,
                'slug' => (string) $group->slug,
                'name' => $labels[$group->slug] ?? (string) $group->name,
            ])
            ->values()
            ->all();
    }

    /**
     * @param  list<string>  $keys
     * @return Collection<int, Pokedex>
     */
    private function canonicalRowsForKeys(array $keys): Collection
    {
        if ($keys === []) {
            return collect();
        }

        return collect(array_chunk($keys, 500))
            ->flatMap(fn (array $chunk) => Pokedex::query()
                ->whereRaw('LOWER(name) IN ('.implode(',', array_fill(0, count($chunk), '?')).')', $chunk)
                ->get(['id', 'name', 'nationaldex_id', 'sprite_url', 'type1', 'type2']))
            ->pipe(fn (Collection $rows): Collection => $this->pickCanonical($rows));
    }

    /**
     * @return Collection<int, Pokedex>
     */
    private function allCanonicalRows(): Collection
    {
        $rows = Pokedex::query()->get(['id', 'name', 'nationaldex_id', 'sprite_url', 'type1', 'type2']);

        return $this->pickCanonical($rows->filter(
            fn (Pokedex $row): bool => $this->draftKey((string) $row->name) === strtolower((string) $row->name)
        ));
    }

    /**
     * Keep one row per name, preferring whole national dex numbers then the lowest id (as the resolver does).
     *
     * @param  Collection<int, Pokedex>  $rows
     * @return Collection<int, Pokedex>
     */
    private function pickCanonical(Collection $rows): Collection
    {
        return $rows
            ->sortBy(fn (Pokedex $row): array => [
                (float) $row->nationaldex_id === floor((float) $row->nationaldex_id) ? 0 : 1,
                (int) $row->id,
            ])
            ->unique(fn (Pokedex $row): string => strtolower((string) $row->name))
            ->values();
    }

    /**
     * @param  array{bst: int, type1: string|null, type2: string|null, exact: bool}|null  $stats
     * @return array{id: int, name: string, nationaldex_id: float, sprite_url: string|null, type1: string|null, type2: string|null, bst: int|null, generation: int|null, legal: bool}
     */
    private function catalogEntry(Pokedex $pokedex, ?array $stats, bool $legal): array
    {
        $dex = (float) $pokedex->nationaldex_id;

        return [
            'id' => (int) $pokedex->id,
            'name' => (string) $pokedex->name,
            'nationaldex_id' => $dex,
            'sprite_url' => $pokedex->sprite_url,
            'type1' => $stats['type1'] ?? $pokedex->type1,
            'type2' => $stats['type2'] ?? $pokedex->type2,
            'bst' => $stats['bst'] ?? null,
            'generation' => $this->generationForDex($dex),
            'legal' => $legal,
        ];
    }

    private function generationForDex(float $dex): ?int
    {
        $species = (int) floor($dex);
        foreach (self::GENERATION_DEX_CEILINGS as $index => $ceiling) {
            if ($species >= 1 && $species <= $ceiling) {
                return $index + 1;
            }
        }

        return null;
    }

    /**
     * @param  array<int, int>  $costByPokedexId
     * @return list<array{pokedex_id: int, cost: int}>
     */
    private function costMapToRows(array $costByPokedexId): array
    {
        $rows = [];
        foreach ($costByPokedexId as $pokedexId => $cost) {
            $rows[] = ['pokedex_id' => $pokedexId, 'cost' => $cost];
        }

        return $rows;
    }
}
