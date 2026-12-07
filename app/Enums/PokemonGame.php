<?php

namespace App\Enums;

/**
 * Game family a league plays. The specific regulation (version group) lives on
 * leagues.regulation and comes from config/regulations.json, so new regulations
 * need no new case here.
 */
enum PokemonGame: string
{
    case ScarletViolet = 'scarlet_violet';
    case Champions = 'champions';

    public function label(): string
    {
        return match ($this) {
            self::ScarletViolet => 'Pokémon Scarlet & Violet',
            self::Champions => 'Pokémon Champions',
        };
    }

    /**
     * Version group for leagues saved before leagues.regulation existed.
     */
    public function versionGroupSlug(): string
    {
        return match ($this) {
            self::ScarletViolet => 'scarlet-violet',
            self::Champions => 'champions-reg-ma',
        };
    }
}
