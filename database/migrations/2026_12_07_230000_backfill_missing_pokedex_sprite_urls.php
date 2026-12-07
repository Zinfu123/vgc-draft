<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Fills pokedex.sprite_url for formes the coloured HOME sprite set does not
 * have: Champions Megas (inserted with a null sprite_url) point at their
 * PokeAPI HOME render, and type/cosmetic formes (Silvally memories,
 * Spiky-eared Pichu, Partner Eevee) reuse their base species sprite.
 *
 * Keep in sync with resources/js/lib/pokemonSprite.ts.
 */
return new class extends Migration
{
    private const POKEAPI_HOME_BASE = 'https://raw.githubusercontent.com/PokeAPI/sprites/master/sprites/pokemon/other/home/';

    private const COLOURED_HOME_BASE = 'https://raw.githubusercontent.com/Autumnchi/coloured-home-sprites/main/';

    /**
     * @return array<string, int>
     */
    private function pokeApiHomeIds(): array
    {
        return [
            'absol-mega-z' => 10307,
            'barbaracle-mega' => 10298,
            'baxcalibur-mega' => 10325,
            'chandelure-mega' => 10291,
            'chesnaught-mega' => 10292,
            'chimecho-mega' => 10306,
            'clefable-mega' => 10278,
            'crabominable-mega' => 10315,
            'delphox-mega' => 10293,
            'dragalge-mega' => 10299,
            'dragonite-mega' => 10281,
            'drampa-mega' => 10302,
            'eelektross-mega' => 10290,
            'emboar-mega' => 10286,
            'excadrill-mega' => 10287,
            'falinks-mega' => 10303,
            'feraligatr-mega' => 10283,
            'floette-eternal-mega' => 10296,
            'froslass-mega' => 10285,
            'garchomp-mega-z' => 10309,
            'glimmora-mega' => 10321,
            'golisopod-mega' => 10316,
            'golurk-mega' => 10313,
            'greninja-bond' => 10116,
            'greninja-mega' => 10294,
            'hawlucha-mega' => 10300,
            'heatran-mega' => 10311,
            'lucario-mega-z' => 10310,
            'malamar-mega' => 10297,
            'meganium-mega' => 10282,
            'meowstic-mega' => 10314,
            'pyroar-mega' => 10295,
            'raichu-mega-x' => 10304,
            'raichu-mega-y' => 10305,
            'scolipede-mega' => 10288,
            'scovillain-mega' => 10320,
            'scrafty-mega' => 10289,
            'skarmory-mega' => 10284,
            'staraptor-mega' => 10308,
            'starmie-mega' => 10280,
            'tatsugiri-curly-mega' => 10322,
            'victreebel-mega' => 10279,
        ];
    }

    /**
     * @return array<string, string>
     */
    private function baseSpeciesSprites(): array
    {
        $map = [
            'eevee-starter' => 'eevee',
            'pichu-spiky-eared' => 'pichu',
        ];

        foreach (['bug', 'dark', 'dragon', 'electric', 'fairy', 'fighting', 'fire', 'flying', 'ghost', 'grass', 'ground', 'ice', 'poison', 'psychic', 'rock', 'steel', 'water'] as $type) {
            $map["silvally-{$type}"] = 'silvally';
        }

        return $map;
    }

    public function up(): void
    {
        foreach ($this->pokeApiHomeIds() as $name => $pokeApiId) {
            DB::table('pokedex')->where('name', $name)->update([
                'sprite_url' => self::POKEAPI_HOME_BASE.$pokeApiId.'.png',
            ]);
        }

        foreach ($this->baseSpeciesSprites() as $name => $baseSpecies) {
            DB::table('pokedex')->where('name', $name)->update([
                'sprite_url' => self::COLOURED_HOME_BASE.$baseSpecies.'.png',
            ]);
        }
    }

    public function down(): void
    {
        DB::table('pokedex')
            ->whereIn('name', array_keys($this->pokeApiHomeIds()))
            ->update(['sprite_url' => null]);

        foreach (array_keys($this->baseSpeciesSprites()) as $name) {
            DB::table('pokedex')->where('name', $name)->update([
                'sprite_url' => self::COLOURED_HOME_BASE.$name.'.png',
            ]);
        }
    }
};
