<?php

namespace App\Modules\Pokedex\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class Ability extends Model
{
    protected $table = 'abilities';

    protected $primaryKey = 'slug';

    public $incrementing = false;

    protected $keyType = 'string';

    public $timestamps = false;

    protected $fillable = [
        'slug',
        'name',
        'num',
        'short_effect',
        'effect',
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
            'gen' => 'integer',
            'updated_at' => 'datetime',
        ];
    }

    /**
     * Species that can have this ability. Filter with
     * `->wherePivot('version_group_id', $id)` for a single game.
     */
    public function pokedex(): BelongsToMany
    {
        return $this->belongsToMany(Pokedex::class, 'pokemon_version_abilities', 'ability_slug', 'pokedex_id', 'slug', 'id')
            ->withPivot(['version_group_id', 'slot', 'is_hidden']);
    }
}
