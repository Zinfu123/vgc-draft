<?php

namespace App\Modules\MatchPrep\Support;

use App\Enums\PokemonGame;
use App\Modules\League\Models\League;

/**
 * How investment turns into a level 50 stat for a league's game, so the client can
 * compute speed tiers: Champions uses Stat Points (up to 32 in a stat), Scarlet/Violet uses EVs.
 */
class SpeedStatSystem
{
    public const StatPoints = 'sp';

    public const EffortValues = 'ev';

    public static function forLeague(?League $league): string
    {
        return $league?->pokemon_game === PokemonGame::Champions || str_starts_with((string) $league?->regulation, 'champions')
            ? self::StatPoints
            : self::EffortValues;
    }
}
