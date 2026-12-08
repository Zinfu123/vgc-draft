import homeSpriteKeys from '@/lib/pokemonHomeSprites.json';

const POKEAPI_HOME_BASE = 'https://raw.githubusercontent.com/PokeAPI/sprites/master/sprites/pokemon/other/home/';
const COLOURED_HOME_BASE = 'https://raw.githubusercontent.com/Autumnchi/coloured-home-sprites/main/';

/**
 * Pokedex name to PokeAPI HOME sprite file (pokemon id, or "{dex}-{form}" for
 * formes PokeAPI models as a form only, e.g. "493-bug" for Arceus-Bug).
 * Also read by the pokedex sprite_url backfill migration.
 */
const HOME_SPRITE_KEYS: Record<string, string> = homeSpriteKeys;

const FALLBACK_STEP_ATTRIBUTE = 'data-sprite-fallback';

function homeSpriteUrl(key: string): string | null {
    const spriteKey = HOME_SPRITE_KEYS[key];

    return spriteKey ? `${POKEAPI_HOME_BASE}${spriteKey}.png` : null;
}

/**
 * HOME render URL for a pokedex name (e.g. "crabominable-mega").
 * Names not in the map yet (a brand new forme) use the coloured HOME set by name.
 */
export function pokemonSpriteUrl(name: string | null | undefined): string {
    const key = (name ?? '').toLowerCase();

    return homeSpriteUrl(key) ?? `${COLOURED_HOME_BASE}${key}.png`;
}

/**
 * Sprite URL built from the name, falling back to the stored sprite_url when there is no name.
 */
export function resolvePokemonSprite(pokemon: { name?: string | null; sprite_url?: string | null } | null | undefined): string {
    return pokemon?.name ? pokemonSpriteUrl(pokemon.name) : (pokemon?.sprite_url ?? '');
}

/**
 * `@error` handler for Pokémon sprite images: falls back to the base species
 * HOME render once (e.g. a new forme no sprite set has yet), then hides the
 * image so no card ever shows a broken-image icon.
 */
export function onPokemonSpriteError(event: Event, name?: string | null): void {
    const img = event.target as HTMLImageElement | null;

    if (!img) {
        return;
    }

    const baseUrl = homeSpriteUrl((name ?? '').toLowerCase().split('-')[0]);

    if (!img.hasAttribute(FALLBACK_STEP_ATTRIBUTE) && baseUrl && img.src !== baseUrl) {
        img.setAttribute(FALLBACK_STEP_ATTRIBUTE, 'base');
        img.src = baseUrl;

        return;
    }

    img.style.visibility = 'hidden';
}
