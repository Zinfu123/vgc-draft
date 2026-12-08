<?php

namespace App\Kernel\Support;

use Illuminate\Support\Str;

class ShowdownFormatHelper
{
    /**
     * Showdown uses separate species strings per form; our dex stores one row (e.g. `tatsugiri`).
     *
     * @var array<string, string>
     */
    private const SPECIES_MATCH_KEY_ALIASES = [
        'greninja-ash' => 'greninja',
        'tatsugiri-curly' => 'tatsugiri',
        'tatsugiri-droopy' => 'tatsugiri',
        'tatsugiri-stretchy' => 'tatsugiri',
        'aegislash-blade' => 'aegislash',
        'aegislash-shield' => 'aegislash',
        'meowstic-f' => 'meowstic',
        'tauros-paldea-aqua' => 'tauros-paldea-water',
        'tauros-paldea-blaze' => 'tauros-paldea-fire',
        'tauros-paldea-combat' => 'tauros-paldea',
    ];

    public static function moveSlugToDisplay(string $slug): string
    {
        return Str::title(str_replace('-', ' ', strtolower(trim($slug))));
    }

    public static function moveToSlug(string $displayOrSlug): string
    {
        return strtolower(str_replace([' ', '_'], '-', trim($displayOrSlug)));
    }

    /**
     * Normalize a move/ability/item label to a Showdown id (lowercase alphanumerics only),
     * matching the slug primary keys stored in the Showdown tables (e.g. "Sludge Bomb" -> "sludgebomb").
     */
    public static function toShowdownId(string $value): string
    {
        return preg_replace('/[^a-z0-9]/', '', strtolower(trim($value))) ?? '';
    }

    /**
     * Showdown ability labels and PokeAPI-derived titles can differ in minor words (e.g. "of" vs "Of").
     * Compare abilities using the same slug rules as moves.
     */
    public static function abilityToMatchKey(string $displayOrSlug): string
    {
        return self::moveToSlug($displayOrSlug);
    }

    /**
     * Forms that draft as their own Pokémon but used to share their base species' key.
     * Roster matching falls back to these so older pools that list only the base still match.
     *
     * @var array<string, string>
     */
    private const SPECIES_FAMILY_FALLBACKS = [
        'rotom-wash' => 'rotom',
        'rotom-heat' => 'rotom',
        'rotom-frost' => 'rotom',
        'rotom-mow' => 'rotom',
        'rotom-fan' => 'rotom',
    ];

    /**
     * Match keys to try, in order, when looking a species up on a draft roster: its own key,
     * then its base species for forms listed in SPECIES_FAMILY_FALLBACKS (e.g. Rotom-Wash, then Rotom).
     *
     * @return list<string>
     */
    public static function speciesRosterMatchKeys(string $species): array
    {
        $key = self::speciesToMatchKey($species);
        $fallback = self::SPECIES_FAMILY_FALLBACKS[$key] ?? null;

        return $fallback === null ? [$key] : [$key, $fallback];
    }

    public static function speciesToMatchKey(string $species): string
    {
        $s = str_replace(['♀', '♂', '.'], ['', '', ''], $species);
        $key = Str::slug($s, '-');

        return self::SPECIES_MATCH_KEY_ALIASES[$key] ?? $key;
    }

    /**
     * Title-case label for roster / UI (Unicode-aware).
     */
    public static function pokemonDisplayLabel(string $raw): string
    {
        $t = trim($raw);

        if ($t === '') {
            return $t;
        }

        return Str::title(Str::lower($t));
    }
}
