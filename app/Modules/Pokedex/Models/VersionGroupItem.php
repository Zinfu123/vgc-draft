<?php

namespace App\Modules\Pokedex\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class VersionGroupItem extends Model
{
    protected $table = 'version_group_items';

    protected $fillable = [
        'version_group_id',
        'item_slug',
        'name',
        'display_name_en',
        'cost',
        'sprite_url',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'cost' => 'integer',
        ];
    }

    public function versionGroup(): BelongsTo
    {
        return $this->belongsTo(VersionGroup::class, 'version_group_id');
    }

    public function item(): BelongsTo
    {
        return $this->belongsTo(Item::class, 'item_slug', 'slug');
    }

    public function resolvedSpriteUrl(): ?string
    {
        $direct = $this->sprite_url;
        if (is_string($direct) && trim($direct) !== '') {
            return trim($direct);
        }

        $slug = trim((string) $this->item_slug);
        if ($slug === '') {
            return null;
        }

        return 'https://raw.githubusercontent.com/PokeAPI/sprites/master/sprites/items/'.rawurlencode($slug).'.png';
    }
}
