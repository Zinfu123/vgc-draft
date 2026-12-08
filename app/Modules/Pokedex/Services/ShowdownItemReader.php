<?php

namespace App\Modules\Pokedex\Services;

use App\Modules\Pokedex\Models\Item;

/**
 * Local item detail reader backed by the Showdown `items` table.
 * Produces the item detail payload for the Pokedex item page, keyed by slug.
 */
class ShowdownItemReader
{
    /**
     * @return array<string, mixed>
     */
    public function propsForInertia(string $slug): array
    {
        $item = Item::query()->whereKey($slug)->first();

        if ($item === null) {
            return [
                'error' => 'not_found',
                'id' => $slug,
                'name_display' => 'Unknown',
            ];
        }

        return [
            'error' => null,
            'id' => $item->slug,
            'name_display' => $item->name,
            'name_slug' => $item->slug,
            'cost' => 0,
            'category' => $item->is_berry ? 'Berries' : null,
            'effect' => null,
            'short_effect' => $item->short_effect,
            'sprite_url' => $item->resolvedSpriteUrl(),
            'flavor_lines' => [],
        ];
    }
}
