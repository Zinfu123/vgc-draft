<?php

namespace App\Modules\Pokedex\Models;

use Illuminate\Database\Eloquent\Model;

class Item extends Model
{
    protected $table = 'items';

    protected $primaryKey = 'slug';

    public $incrementing = false;

    protected $keyType = 'string';

    public $timestamps = false;

    protected $fillable = [
        'slug',
        'name',
        'num',
        'short_effect',
        'sprite_url',
        'is_berry',
        'gen',
        'updated_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'num' => 'integer',
            'is_berry' => 'boolean',
            'gen' => 'integer',
            'updated_at' => 'datetime',
        ];
    }

    public function resolvedSpriteUrl(): ?string
    {
        $direct = $this->sprite_url;
        if (is_string($direct) && trim($direct) !== '') {
            return trim($direct);
        }

        $slug = trim((string) $this->slug);
        if ($slug === '') {
            return null;
        }

        return 'https://raw.githubusercontent.com/PokeAPI/sprites/master/sprites/items/'.rawurlencode($slug).'.png';
    }
}
