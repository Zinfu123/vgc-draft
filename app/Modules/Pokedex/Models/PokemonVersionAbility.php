<?php

namespace App\Modules\Pokedex\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PokemonVersionAbility extends Model
{
    protected $table = 'pokemon_version_abilities';

    protected $fillable = [
        'pokedex_id',
        'version_group_id',
        'ability_slug',
        'ability_name',
        'slot',
        'is_hidden',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'slot' => 'integer',
            'is_hidden' => 'boolean',
        ];
    }

    public function pokedex(): BelongsTo
    {
        return $this->belongsTo(Pokedex::class, 'pokedex_id');
    }

    public function versionGroup(): BelongsTo
    {
        return $this->belongsTo(VersionGroup::class, 'version_group_id');
    }

    public function ability(): BelongsTo
    {
        return $this->belongsTo(Ability::class, 'ability_slug', 'slug');
    }
}
