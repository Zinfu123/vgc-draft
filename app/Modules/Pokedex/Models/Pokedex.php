<?php

namespace App\Modules\Pokedex\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Laravel\Scout\Searchable;

class Pokedex extends Model
{
    use Searchable;

    protected $table = 'pokedex';

    protected $fillable = [
        'nationaldex_id',
        'name',
        'type1',
        'type2',
        'sprite_url',
    ];

    /**
     * @return array<string, string|int|float|null>
     */
    public function toSearchableArray(): array
    {
        return [
            'name' => $this->name,
            'type1' => $this->type1,
            'type2' => $this->type2,
            'nationaldex_id' => $this->nationaldex_id,
        ];
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'nationaldex_id' => 'float',
        ];
    }

    public function league(): BelongsToMany
    {
        return $this->belongsToMany(\App\Modules\League\Models\League::class, 'league_pokemon', 'pokedex_id')->withPivot('cost', 'id');
    }

    public function leaguePokemon(): HasMany
    {
        return $this->hasMany(\App\Modules\League\Models\LeaguePokemon::class, 'pokedex_id');
    }

    public function versionData(): HasMany
    {
        return $this->hasMany(PokemonVersionData::class, 'pokedex_id');
    }

    public function versionMoves(): HasMany
    {
        return $this->hasMany(PokemonVersionMove::class, 'pokedex_id');
    }

    public function versionAbilities(): HasMany
    {
        return $this->hasMany(PokemonVersionAbility::class, 'pokedex_id');
    }

    /**
     * Moves this species can have across version groups. Filter with
     * `->wherePivot('version_group_id', $id)` for a single game.
     */
    public function moves(): BelongsToMany
    {
        return $this->belongsToMany(Move::class, 'pokemon_version_moves', 'pokedex_id', 'move_slug', 'id', 'slug')
            ->withPivot('version_group_id');
    }

    /**
     * Abilities this species can have across version groups. Filter with
     * `->wherePivot('version_group_id', $id)` for a single game.
     */
    public function abilities(): BelongsToMany
    {
        return $this->belongsToMany(Ability::class, 'pokemon_version_abilities', 'pokedex_id', 'ability_slug', 'id', 'slug')
            ->withPivot(['version_group_id', 'slot', 'is_hidden']);
    }
}
