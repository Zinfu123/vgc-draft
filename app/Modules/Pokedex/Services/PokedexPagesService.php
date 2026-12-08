<?php

namespace App\Modules\Pokedex\Services;

use App\Kernel\Contracts\PokedexPages;
use App\Modules\Pokedex\Models\Pokedex;
use App\Modules\Pokedex\Models\VersionGroup;

class PokedexPagesService implements PokedexPages
{
    public function __construct(
        private PokedexFilterService $pokedexFilterService,
        private PokemonVersionReader $versionReader,
        private ShowdownAbilityReader $showdownAbilityReader,
        private ShowdownItemReader $showdownItemReader,
    ) {}

    /**
     * @param  array{search?: string|null, type1?: string|null, type2?: string|null, generation?: int|null, game?: string|null, ability?: string|null, move?: string|null, per_page?: int}  $validated
     * @return array{pokemon: mixed, filters: array{search: string, type1: string, type2: string, generation: int|null, game: string, ability: string, move: string, per_page: int}, typeOptions: list<string>, generationFilterOptions: list<int>, versionGroups: mixed, abilityFilterOptions: list<string>}
     */
    public function indexProps(array $validated): array
    {
        $perPage = $validated['per_page'] ?? 36;
        $search = isset($validated['search']) ? trim((string) $validated['search']) : '';
        $type1 = isset($validated['type1']) ? trim((string) $validated['type1']) : '';
        $type2 = isset($validated['type2']) ? trim((string) $validated['type2']) : '';
        $generation = $validated['generation'] ?? null;
        $game = isset($validated['game']) ? trim((string) $validated['game']) : '';
        $ability = isset($validated['ability']) ? trim((string) $validated['ability']) : '';
        $move = isset($validated['move']) ? trim((string) $validated['move']) : '';

        if ($game === '') {
            $game = (string) config('pokemon.default_version_group_slug');
        }

        $versionGroups = VersionGroup::query()
            ->orderByDesc('sort_order')
            ->get(['id', 'slug', 'name', 'generation', 'sort_order']);

        $versionGroupId = $versionGroups->firstWhere('slug', $game)?->id
            ?? $versionGroups->first()?->id;

        $pokemon = $this->pokedexFilterService->paginate($perPage, [
            'search' => $search,
            'type1' => $type1,
            'type2' => $type2,
            'generation' => $generation,
            'game' => $game,
            'ability' => $ability,
            'move' => $move,
        ]);

        return [
            'pokemon' => $pokemon,
            'filters' => [
                'search' => $search,
                'type1' => $type1,
                'type2' => $type2,
                'generation' => $generation,
                'game' => $game,
                'ability' => $ability,
                'move' => $move,
                'per_page' => $perPage,
            ],
            'typeOptions' => $this->typeOptions(),
            'generationFilterOptions' => PokedexFilterService::generationFilterOptionInts(),
            'versionGroups' => $versionGroups,
            'abilityFilterOptions' => $versionGroupId !== null
                ? PokedexFilterService::abilityFilterOptionsForVersionGroup((int) $versionGroupId)
                : [],
        ];
    }

    /**
     * @return array{pokemon: array{id: int, name: string, sprite_url: string|null, type1: string, type2: string|null, nationaldex_id: int}, versionGroups: mixed, selectedVersionSlug: string, gameData: array<string, mixed>|null}
     */
    public function showProps(int $pokedexId, ?string $requestedGameSlug): array
    {
        $pokedex = Pokedex::query()->findOrFail($pokedexId);

        $versionGroups = VersionGroup::query()
            ->orderByDesc('sort_order')
            ->get(['id', 'slug', 'name', 'generation', 'sort_order']);

        $defaultSlug = $versionGroups->first()?->slug ?? (string) config('pokemon.default_version_group_slug');
        $requestedSlug = is_string($requestedGameSlug) && $requestedGameSlug !== '' ? $requestedGameSlug : $defaultSlug;

        $selectedGroup = $versionGroups->firstWhere('slug', $requestedSlug)
            ?? $versionGroups->first();

        $gameDataPayload = null;

        if ($selectedGroup !== null) {
            $gameDataPayload = $this->showdownGameData($pokedex->id, (int) $selectedGroup->id);
        }

        return [
            'pokemon' => [
                'id' => $pokedex->id,
                'name' => $pokedex->name,
                'sprite_url' => $pokedex->sprite_url,
                'type1' => $pokedex->type1,
                'type2' => $pokedex->type2,
                'nationaldex_id' => $pokedex->nationaldex_id,
            ],
            'versionGroups' => $versionGroups,
            'selectedVersionSlug' => $selectedGroup?->slug ?? $requestedSlug,
            'gameData' => $gameDataPayload,
        ];
    }

    /**
     * @return array<string, mixed>|null
     */
    private function showdownGameData(int $pokedexId, int $versionGroupId): ?array
    {
        $gameData = $this->versionReader->versionData($pokedexId, $versionGroupId);
        if ($gameData === null) {
            return null;
        }

        return [
            'hp' => $gameData->hp,
            'atk' => $gameData->atk,
            'def' => $gameData->def,
            'spa' => $gameData->spa,
            'spd' => $gameData->spd,
            'spe' => $gameData->spe,
            'type1' => $gameData->type1,
            'type2' => $gameData->type2,
            'ability_primary_pokeapi_id' => null,
            'ability_secondary_pokeapi_id' => null,
            'ability_hidden_pokeapi_id' => null,
            'abilities' => $this->versionReader->abilities($pokedexId, $versionGroupId),
            'learnset' => $this->versionReader->learnset($pokedexId, $versionGroupId),
            'mechanics' => $gameData->mechanics,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function abilityProps(int|string $id): array
    {
        return $this->showdownAbilityReader->propsForInertia((string) $id);
    }

    /**
     * @return array<string, mixed>
     */
    public function itemProps(int|string $id): array
    {
        return $this->showdownItemReader->propsForInertia((string) $id);
    }

    /**
     * @return list<string>
     */
    private function typeOptions(): array
    {
        return [
            'Bug',
            'Dark',
            'Dragon',
            'Electric',
            'Fairy',
            'Fighting',
            'Fire',
            'Flying',
            'Ghost',
            'Grass',
            'Ground',
            'Ice',
            'Normal',
            'Poison',
            'Psychic',
            'Rock',
            'Steel',
            'Water',
        ];
    }
}
