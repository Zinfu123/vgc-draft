<?php

namespace Database\Factories;

use App\Modules\Pokedex\Models\PokemonVersionData;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<PokemonVersionData>
 */
class PokemonVersionDataFactory extends Factory
{
    protected $model = PokemonVersionData::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'pokedex_id' => 1,
            'version_group_id' => 1,
            'showdown_species_id' => 'bulbasaur',
            'hp' => 50,
            'atk' => 50,
            'def' => 50,
            'spa' => 50,
            'spd' => 50,
            'spe' => 50,
            'type1' => 'Normal',
            'type2' => null,
            'ability_primary_slug' => 'overgrow',
            'ability_secondary_slug' => null,
            'ability_hidden_slug' => null,
            'mechanics' => [
                'tera_capable' => true,
                'mega' => false,
                'z_move' => false,
                'dynamax' => false,
                'gmax' => false,
            ],
        ];
    }
}
