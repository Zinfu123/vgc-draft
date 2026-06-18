<?php

namespace App\Modules\Pokepaste\Actions;

use App\Kernel\Support\ShowdownFormatHelper;
use App\Modules\Pokedex\Models\VersionGroup;
use App\Modules\Pokedex\Services\PokemonVersionReader;
use Illuminate\Support\Collection;

class BuildPokepasteRosterPayloadAction
{
    public function __construct(
        private PokemonVersionReader $versionReader,
    ) {}

    /**
     * @param  Collection<int, \App\Modules\League\Models\LeaguePokemon>  $leaguePokemon
     * @return list<array<string, mixed>>
     */
    public function __invoke(Collection $leaguePokemon, ?VersionGroup $versionGroup): array
    {
        $out = [];

        foreach ($leaguePokemon as $lp) {
            $versionData = $versionGroup !== null
                ? $this->versionReader->versionData($lp->pokedex_id, (int) $versionGroup->id)
                : null;

            $abilities = [];
            if ($versionGroup !== null) {
                foreach ($this->versionReader->abilities($lp->pokedex_id, (int) $versionGroup->id) as $row) {
                    $label = $row['ability_display'];
                    if ($label !== '' && ! in_array($label, $abilities, true)) {
                        $abilities[] = $label;
                    }
                }
            }

            $moves = [];
            if ($versionData !== null) {
                foreach ($this->versionReader->learnset($lp->pokedex_id, (int) $versionGroup->id) as $row) {
                    $moves[] = [
                        'slug' => ShowdownFormatHelper::moveToSlug($row['move_name']),
                        'label' => $row['move_name'],
                        'type_slug' => $row['type_slug'],
                        'damage_class' => $row['damage_class'],
                        'power' => $row['power'],
                        'accuracy' => $row['accuracy'],
                        'short_effect' => $row['short_effect'],
                    ];
                }
            }

            usort($moves, fn (array $a, array $b) => strcmp($a['label'], $b['label']));

            $mechanics = $versionData?->mechanics ?? [];
            $dex = $lp->pokemon;

            $out[] = [
                'league_pokemon_id' => $lp->id,
                'name' => ShowdownFormatHelper::pokemonDisplayLabel((string) $lp->name),
                'pokedex_name' => ShowdownFormatHelper::pokemonDisplayLabel($dex !== null ? (string) $dex->name : (string) $lp->name),
                'sprite_url' => $dex?->sprite_url,
                'abilities' => $abilities,
                'moves' => $moves,
                'tera_capable' => ! empty($mechanics['tera_capable']),
                'game_data_missing' => $versionData === null,
            ];
        }

        return $out;
    }
}
