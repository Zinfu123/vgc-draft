<?php

namespace App\Modules\Pokedex\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class Move extends Model
{
    protected $table = 'moves';

    protected $primaryKey = 'slug';

    public $incrementing = false;

    protected $keyType = 'string';

    public $timestamps = false;

    protected $fillable = [
        'slug',
        'name',
        'num',
        'type_slug',
        'damage_class',
        'power',
        'accuracy',
        'short_effect',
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
            'power' => 'integer',
            'accuracy' => 'integer',
            'gen' => 'integer',
            'updated_at' => 'datetime',
        ];
    }

    /**
     * Species that can have this move. Filter with
     * `->wherePivot('version_group_id', $id)` for a single game.
     */
    public function pokedex(): BelongsToMany
    {
        return $this->belongsToMany(Pokedex::class, 'pokemon_version_moves', 'move_slug', 'pokedex_id', 'slug', 'id')
            ->withPivot('version_group_id');
    }
}
