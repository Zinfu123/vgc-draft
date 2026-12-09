<?php

namespace App\Modules\Pokedex\Actions;

use App\Modules\Pokedex\Models\PokemonVersionAbility;
use App\Modules\Pokedex\Models\PokemonVersionData;
use App\Modules\Pokedex\Models\PokemonVersionMove;
use App\Modules\Pokedex\Models\VersionGroup;

/**
 * Reads the battle facts match prep and planning tools need for a set of species in one
 * regulation: base Speed plus the VGC support options each species can run (Fake Out,
 * Tailwind, Trick Room, Intimidate, redirection, weather and terrain setters, and so on).
 */
class ReadSpeciesBattleProfilesAction
{
    /**
     * Support tag => learnable move slugs that grant it.
     *
     * @var array<string, list<string>>
     */
    public const SUPPORT_MOVES = [
        'fake_out' => ['fakeout'],
        'tailwind' => ['tailwind'],
        'trick_room' => ['trickroom'],
        'redirection' => ['followme', 'ragepowder'],
        'wide_guard' => ['wideguard'],
        'speed_drop' => ['icywind', 'electroweb', 'bulldoze', 'scaryface'],
        'sleep' => ['spore', 'sleeppowder', 'hypnosis', 'yawn'],
        'helping_hand' => ['helpinghand'],
        'taunt' => ['taunt'],
    ];

    /**
     * Support tag => ability slugs that grant it.
     *
     * @var array<string, list<string>>
     */
    public const SUPPORT_ABILITIES = [
        'intimidate' => ['intimidate'],
        'weather' => ['drizzle', 'drought', 'sandstream', 'snowwarning', 'orichalcumpulse', 'desolateland', 'primordialsea'],
        'terrain' => ['electricsurge', 'psychicsurge', 'grassysurge', 'mistysurge', 'hadronengine', 'seedsower'],
        'prankster' => ['prankster'],
        'redirection' => ['lightningrod', 'stormdrain'],
    ];

    /**
     * @param  list<int>  $pokedexIds
     * @return array<int, array{base_speed: int|null, showdown_id: string|null, support: list<string>}>
     */
    public function __invoke(array $pokedexIds, ?VersionGroup $versionGroup): array
    {
        $pokedexIds = array_values(array_unique(array_filter($pokedexIds)));
        if ($pokedexIds === [] || $versionGroup === null) {
            return [];
        }

        $versionData = PokemonVersionData::query()
            ->where('version_group_id', $versionGroup->id)
            ->whereIn('pokedex_id', $pokedexIds)
            ->get(['pokedex_id', 'spe', 'showdown_species_id'])
            ->keyBy('pokedex_id');

        $moveTagBySlug = self::tagsBySlug(self::SUPPORT_MOVES);
        $abilityTagBySlug = self::tagsBySlug(self::SUPPORT_ABILITIES);

        /** @var array<int, array<string, true>> $tags */
        $tags = [];

        PokemonVersionMove::query()
            ->where('version_group_id', $versionGroup->id)
            ->whereIn('pokedex_id', $pokedexIds)
            ->whereIn('move_slug', array_keys($moveTagBySlug))
            ->get(['pokedex_id', 'move_slug'])
            ->each(function (PokemonVersionMove $row) use (&$tags, $moveTagBySlug): void {
                $tags[(int) $row->pokedex_id][$moveTagBySlug[$row->move_slug]] = true;
            });

        PokemonVersionAbility::query()
            ->where('version_group_id', $versionGroup->id)
            ->whereIn('pokedex_id', $pokedexIds)
            ->whereIn('ability_slug', array_keys($abilityTagBySlug))
            ->get(['pokedex_id', 'ability_slug'])
            ->each(function (PokemonVersionAbility $row) use (&$tags, $abilityTagBySlug): void {
                $tags[(int) $row->pokedex_id][$abilityTagBySlug[$row->ability_slug]] = true;
            });

        $order = array_values(array_unique([...array_keys(self::SUPPORT_ABILITIES), ...array_keys(self::SUPPORT_MOVES)]));

        $profiles = [];
        foreach ($pokedexIds as $pokedexId) {
            $speciesTags = $tags[$pokedexId] ?? [];
            $data = $versionData->get($pokedexId);

            $profiles[$pokedexId] = [
                'base_speed' => $data !== null ? (int) $data->spe : null,
                'showdown_id' => $data?->showdown_species_id,
                'support' => array_values(array_filter($order, fn (string $tag): bool => isset($speciesTags[$tag]))),
            ];
        }

        return $profiles;
    }

    /**
     * @param  array<string, list<string>>  $map
     * @return array<string, string>
     */
    private static function tagsBySlug(array $map): array
    {
        $out = [];
        foreach ($map as $tag => $slugs) {
            foreach ($slugs as $slug) {
                $out[$slug] = $tag;
            }
        }

        return $out;
    }
}
