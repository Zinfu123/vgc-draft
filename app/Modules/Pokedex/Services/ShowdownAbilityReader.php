<?php

namespace App\Modules\Pokedex\Services;

use App\Modules\Pokedex\Models\Ability;

/**
 * Local ability detail reader backed by the Showdown `abilities` table.
 * Produces the ability detail payload for the Pokedex ability page, keyed by slug.
 */
class ShowdownAbilityReader
{
    /**
     * @return array<string, mixed>
     */
    public function propsForInertia(string $slug): array
    {
        $ability = Ability::query()->whereKey($slug)->first();

        if ($ability === null) {
            return [
                'error' => 'not_found',
                'id' => $slug,
                'name_display' => 'Unknown',
            ];
        }

        return [
            'error' => null,
            'id' => $ability->slug,
            'name_display' => $ability->name,
            'name_slug' => $ability->slug,
            'effect' => $ability->effect,
            'short_effect' => $ability->short_effect,
            'generation' => $ability->gen !== null ? 'Generation '.$ability->gen : null,
            'flavor_lines' => [],
        ];
    }
}
