const COLOURED_HOME_BASE = 'https://raw.githubusercontent.com/Autumnchi/coloured-home-sprites/main/';
const POKEAPI_HOME_BASE = 'https://raw.githubusercontent.com/PokeAPI/sprites/master/sprites/pokemon/other/home/';

/**
 * Formes missing from the coloured HOME sprite set (mostly Champions Megas),
 * mapped to their PokeAPI pokemon id so the HOME render can be used instead.
 */
const POKEAPI_HOME_IDS: Record<string, number> = {
    'absol-mega-z': 10307,
    'barbaracle-mega': 10298,
    'baxcalibur-mega': 10325,
    'chandelure-mega': 10291,
    'chesnaught-mega': 10292,
    'chimecho-mega': 10306,
    'clefable-mega': 10278,
    'crabominable-mega': 10315,
    'delphox-mega': 10293,
    'dragalge-mega': 10299,
    'dragonite-mega': 10281,
    'drampa-mega': 10302,
    'eelektross-mega': 10290,
    'emboar-mega': 10286,
    'excadrill-mega': 10287,
    'falinks-mega': 10303,
    'feraligatr-mega': 10283,
    'floette-eternal-mega': 10296,
    'froslass-mega': 10285,
    'garchomp-mega-z': 10309,
    'glimmora-mega': 10321,
    'golisopod-mega': 10316,
    'golurk-mega': 10313,
    'greninja-bond': 10116,
    'greninja-mega': 10294,
    'hawlucha-mega': 10300,
    'heatran-mega': 10311,
    'lucario-mega-z': 10310,
    'malamar-mega': 10297,
    'meganium-mega': 10282,
    'meowstic-mega': 10314,
    'pyroar-mega': 10295,
    'raichu-mega-x': 10304,
    'raichu-mega-y': 10305,
    'scolipede-mega': 10288,
    'scovillain-mega': 10320,
    'scrafty-mega': 10289,
    'skarmory-mega': 10284,
    'staraptor-mega': 10308,
    'starmie-mega': 10280,
    'tatsugiri-curly-mega': 10322,
    'victreebel-mega': 10279,
};

/**
 * Cosmetic or type-only formes with no sprite of their own, drawn with their base species.
 */
const BASE_SPECIES_SPRITES: Record<string, string> = {
    'eevee-starter': 'eevee',
    'pichu-spiky-eared': 'pichu',
};

const FALLBACK_STEP_ATTRIBUTE = 'data-sprite-fallback';

/**
 * Sprite URL for a pokedex name (e.g. "crabominable-mega").
 */
export function pokemonSpriteUrl(name: string | null | undefined): string {
    const key = (name ?? '').toLowerCase();
    const pokeApiId = POKEAPI_HOME_IDS[key];

    if (pokeApiId !== undefined) {
        return `${POKEAPI_HOME_BASE}${pokeApiId}.png`;
    }

    if (key.startsWith('silvally-')) {
        return `${COLOURED_HOME_BASE}silvally.png`;
    }

    return `${COLOURED_HOME_BASE}${BASE_SPECIES_SPRITES[key] ?? key}.png`;
}

/**
 * Sprite URL built from the name, falling back to the stored sprite_url when there is no name.
 */
export function resolvePokemonSprite(pokemon: { name?: string | null; sprite_url?: string | null } | null | undefined): string {
    return pokemon?.name ? pokemonSpriteUrl(pokemon.name) : (pokemon?.sprite_url ?? '');
}

/**
 * `@error` handler for Pokémon sprite images: falls back to the base species
 * sprite once (e.g. a new forme the sprite sets do not have yet), then hides
 * the image so no card ever shows a broken-image icon.
 */
export function onPokemonSpriteError(event: Event, name?: string | null): void {
    const img = event.target as HTMLImageElement | null;

    if (!img) {
        return;
    }

    const baseSpecies = (name ?? '').toLowerCase().split('-')[0];
    const baseUrl = baseSpecies ? `${COLOURED_HOME_BASE}${baseSpecies}.png` : '';

    if (!img.hasAttribute(FALLBACK_STEP_ATTRIBUTE) && baseUrl && img.src !== baseUrl) {
        img.setAttribute(FALLBACK_STEP_ATTRIBUTE, 'base');
        img.src = baseUrl;

        return;
    }

    img.style.visibility = 'hidden';
}
