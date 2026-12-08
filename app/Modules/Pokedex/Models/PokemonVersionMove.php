<?php

namespace App\Modules\Pokedex\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PokemonVersionMove extends Model
{
    protected $table = 'pokemon_version_moves';

    public $timestamps = false;

    protected $fillable = [
        'pokedex_id',
        'version_group_id',
        'move_slug',
    ];

    public function pokedex(): BelongsTo
    {
        return $this->belongsTo(Pokedex::class, 'pokedex_id');
    }

    public function versionGroup(): BelongsTo
    {
        return $this->belongsTo(VersionGroup::class, 'version_group_id');
    }

    public function move(): BelongsTo
    {
        return $this->belongsTo(Move::class, 'move_slug', 'slug');
    }
}
