<?php

namespace App\Modules\Pokedex\Services;

use App\Kernel\Support\ShowdownFormatHelper;

class PokemonAbilityListResolver
{
    public function __construct(
        private PokemonVersionReader $versionReader,
    ) {}

    /**
     * Allowed abilities for a species in a version group.
     *
     * @return list<array{pokeapi_ability_id: int|null, ability_name: string, is_hidden: bool, slot: int}>
     */
    public function forPokemon(int $pokedexId, int $versionGroupId): array
    {
        return array_map(
            static fn (array $row): array => [
                'pokeapi_ability_id' => null,
                'ability_name' => $row['ability_name'],
                'is_hidden' => $row['is_hidden'],
                'slot' => $row['slot'],
            ],
            $this->versionReader->abilities($pokedexId, $versionGroupId),
        );
    }

    /**
     * Resolve a Showdown / paste ability label to the canonical display form, or null if not allowed.
     */
    public function matchDisplayAbility(string $input, int $pokedexId, int $versionGroupId): ?string
    {
        $abilityKey = ShowdownFormatHelper::toShowdownId($input);

        foreach ($this->versionReader->abilities($pokedexId, $versionGroupId) as $row) {
            if (ShowdownFormatHelper::toShowdownId($row['ability_slug']) === $abilityKey) {
                return $row['ability_display'];
            }
        }

        return null;
    }
}
