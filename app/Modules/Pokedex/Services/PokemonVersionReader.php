<?php

namespace App\Modules\Pokedex\Services;

use App\Modules\Pokedex\Models\PokemonVersionData;
use Illuminate\Support\Facades\DB;

/**
 * Read layer for the Showdown-sourced slug-native tables (pokemon_version_data,
 * pokemon_version_moves, pokemon_version_abilities). Produces payloads shaped to
 * be a superset of the legacy PokeAPI tables so existing consumers keep working.
 */
class PokemonVersionReader
{
    public function versionData(int $pokedexId, int $versionGroupId): ?PokemonVersionData
    {
        return PokemonVersionData::query()
            ->where('pokedex_id', $pokedexId)
            ->where('version_group_id', $versionGroupId)
            ->first();
    }

    /**
     * Allowed abilities for a species in a version group, ordered by slot.
     *
     * @return list<array{pokeapi_ability_id: int|null, ability_slug: string, ability_name: string, ability_display: string, slot: int, is_hidden: bool}>
     */
    public function abilities(int $pokedexId, int $versionGroupId): array
    {
        return DB::table('pokemon_version_abilities as pva')
            ->leftJoin('abilities as a', 'a.slug', '=', 'pva.ability_slug')
            ->where('pva.pokedex_id', $pokedexId)
            ->where('pva.version_group_id', $versionGroupId)
            ->orderBy('pva.slot')
            ->get(['pva.ability_slug', 'pva.ability_name', 'a.name as ability_display', 'pva.slot', 'pva.is_hidden'])
            ->map(fn ($row): array => [
                'pokeapi_ability_id' => null,
                'ability_slug' => (string) $row->ability_slug,
                'ability_name' => (string) $row->ability_name,
                'ability_display' => (string) ($row->ability_display ?? $row->ability_name),
                'slot' => (int) $row->slot,
                'is_hidden' => (bool) $row->is_hidden,
            ])
            ->all();
    }

    /**
     * Distinct moves a species can access in a version group, joined to move
     * metadata and ordered by display name.
     *
     * @return list<array{move_id: null, move_slug: string, move_name: string, method: null, level: null, type_slug: string|null, damage_class: string|null, power: int|null, accuracy: int|null, short_effect: string|null, ailment_name: null}>
     */
    public function learnset(int $pokedexId, int $versionGroupId): array
    {
        return DB::table('pokemon_version_moves as pvm')
            ->leftJoin('moves as m', 'm.slug', '=', 'pvm.move_slug')
            ->where('pvm.pokedex_id', $pokedexId)
            ->where('pvm.version_group_id', $versionGroupId)
            ->orderBy(DB::raw('COALESCE(m.name, pvm.move_slug)'))
            ->get([
                'pvm.move_slug',
                'm.name as move_name',
                'm.type_slug',
                'm.damage_class',
                'm.power',
                'm.accuracy',
                'm.short_effect',
            ])
            ->map(fn ($row): array => [
                'move_id' => null,
                'move_slug' => (string) $row->move_slug,
                'move_name' => (string) ($row->move_name ?? $row->move_slug),
                'method' => null,
                'level' => null,
                'type_slug' => $row->type_slug !== null ? (string) $row->type_slug : null,
                'damage_class' => $row->damage_class !== null ? (string) $row->damage_class : null,
                'power' => $row->power !== null ? (int) $row->power : null,
                'accuracy' => $row->accuracy !== null ? (int) $row->accuracy : null,
                'short_effect' => $row->short_effect !== null ? (string) $row->short_effect : null,
                'ailment_name' => null,
            ])
            ->all();
    }
}
