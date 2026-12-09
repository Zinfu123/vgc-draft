<?php

namespace App\Modules\MatchPrep\Actions;

use App\Kernel\Support\ShowdownFormatHelper;
use App\Modules\League\Models\LeaguePokemon;
use Illuminate\Support\Collection;

class BuildLeaguePokemonDraftPreviewAction
{
    /**
     * @param  Collection<int, LeaguePokemon>  $leaguePokemon
     * @param  array<int, array{base_speed: int|null, showdown_id?: string|null, support: list<string>}>  $battleProfiles  keyed by pokedex id
     * @return list<array<string, mixed>>
     */
    public function __invoke(Collection $leaguePokemon, array $battleProfiles = []): array
    {
        $out = [];

        foreach ($leaguePokemon as $lp) {
            $dex = $lp->pokemon;
            $species = $dex !== null
                ? ShowdownFormatHelper::pokemonDisplayLabel((string) $dex->name)
                : ShowdownFormatHelper::pokemonDisplayLabel((string) $lp->name);
            $nickname = trim((string) $lp->name);
            $showNickname = $nickname !== '' && strcasecmp($nickname, $species) !== 0;

            $spriteUrl = $dex?->sprite_url;
            if (is_string($spriteUrl) && trim($spriteUrl) === '') {
                $spriteUrl = null;
            }

            $out[] = [
                'league_pokemon_id' => $lp->id,
                'pokedex_id' => $dex?->id,
                'species_label' => $species,
                'nickname_label' => $showNickname ? $nickname : null,
                'sprite_url' => $spriteUrl,
                'type1' => $dex?->type1,
                'type2' => $dex?->type2,
                'cost' => $lp->cost,
                'base_speed' => $dex !== null ? ($battleProfiles[$dex->id]['base_speed'] ?? null) : null,
                'support' => $dex !== null ? ($battleProfiles[$dex->id]['support'] ?? []) : [],
                'showdown_id' => $dex !== null ? ($battleProfiles[$dex->id]['showdown_id'] ?? null) : null,
            ];
        }

        return $out;
    }
}
