<?php

namespace App\Modules\Pokedex\Models;

use Database\Factories\PokemonVersionDataFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PokemonVersionData extends Model
{
    /** @use HasFactory<PokemonVersionDataFactory> */
    use HasFactory;

    protected $table = 'pokemon_version_data';

    protected $fillable = [
        'pokedex_id',
        'version_group_id',
        'showdown_species_id',
        'hp',
        'atk',
        'def',
        'spa',
        'spd',
        'spe',
        'type1',
        'type2',
        'ability_primary_slug',
        'ability_secondary_slug',
        'ability_hidden_slug',
        'mechanics',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'mechanics' => 'array',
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

    protected static function newFactory(): PokemonVersionDataFactory
    {
        return PokemonVersionDataFactory::new();
    }
}
