<?php

namespace App\Enums;

enum PokemonGame: string
{
    case ScarletViolet = 'scarlet_violet';
    case Champions = 'champions';
    case ChampionsRegMb = 'champions_reg_mb';
    case ChampionsRegMc = 'champions_reg_mc';
    case ChampionsRegMd = 'champions_reg_md';

    public function label(): string
    {
        return match ($this) {
            self::ScarletViolet => 'Pokémon Scarlet & Violet',
            self::Champions => 'Pokémon Champions (Reg MA)',
            self::ChampionsRegMb => 'Pokémon Champions (Reg MB)',
            self::ChampionsRegMc => 'Pokémon Champions (Reg MC)',
            self::ChampionsRegMd => 'Pokémon Champions (Reg MD)',
        };
    }

    /**
     * Whether this game is available for league creation.
     */
    public function isAvailable(): bool
    {
        return match ($this) {
            self::ScarletViolet => true,
            self::Champions => true,
            self::ChampionsRegMb => true,
            self::ChampionsRegMc => true,
            self::ChampionsRegMd => true,
        };
    }

    public function versionGroupSlug(): string
    {
        return match ($this) {
            self::ScarletViolet => 'scarlet-violet',
            self::Champions => 'champions-reg-ma',
            self::ChampionsRegMb => 'champions-reg-mb',
            self::ChampionsRegMc => 'champions-reg-mc',
            self::ChampionsRegMd => 'champions-reg-md',
        };
    }

    public function generation(): int
    {
        return match ($this) {
            self::ScarletViolet => 9,
            self::Champions => 9,
            self::ChampionsRegMb => 9,
            self::ChampionsRegMc => 9,
            self::ChampionsRegMd => 9,
        };
    }

    /**
     * @return array<int, self>
     */
    public static function forGeneration(int $generation): array
    {
        return array_values(array_filter(
            self::cases(),
            fn (self $game) => $game->generation() === $generation
        ));
    }
}
