/**
 * Level 50 Speed math for speed tier charts.
 *
 * - `sp`: Pokémon Champions. IVs are fixed at 31 and Stat Points add one point each (max 32 in a stat).
 * - `ev`: Scarlet/Violet. 252 EVs and 31 IVs at most, 0 IVs for a minimum Trick Room set.
 */
export type SpeedStatSystem = 'sp' | 'ev';

export interface SpeedLine {
    /** Max investment with a +Speed nature. */
    fast: number;
    /** Max investment, neutral nature. */
    neutral: number;
    /** No investment, neutral nature. */
    uninvested: number;
    /** Slowest possible: no investment, -Speed nature (and 0 IVs where the game allows). */
    min: number;
}

function level50Stat(base: number, system: SpeedStatSystem, invested: boolean, iv: number, nature: number): number {
    const raw =
        system === 'sp' ? Math.floor((2 * base + iv) / 2) + 5 + (invested ? 32 : 0) : Math.floor((2 * base + iv + (invested ? 63 : 0)) / 2) + 5;

    return Math.floor(raw * nature);
}

export function speedLine(base: number, system: SpeedStatSystem): SpeedLine {
    return {
        fast: level50Stat(base, system, true, 31, 1.1),
        neutral: level50Stat(base, system, true, 31, 1),
        uninvested: level50Stat(base, system, false, 31, 1),
        min: level50Stat(base, system, false, system === 'sp' ? 31 : 0, 0.9),
    };
}

/** A +1 stage or Choice Scarf (x1.5). */
export function boosted(speed: number): number {
    return Math.floor(speed * 1.5);
}

/** Tailwind doubles Speed. */
export function tailwind(speed: number): number {
    return speed * 2;
}

export interface SupportTagInfo {
    label: string;
    hint: string;
}

/** Display text for the support tags match prep receives from the server. */
export const SUPPORT_TAGS: Record<string, SupportTagInfo> = {
    intimidate: { label: 'Intimidate', hint: 'Lowers both foes’ Attack on switch-in' },
    fake_out: { label: 'Fake Out', hint: 'First-turn flinch' },
    tailwind: { label: 'Tailwind', hint: 'Doubles its side’s Speed for 4 turns' },
    trick_room: { label: 'Trick Room', hint: 'Slower Pokémon move first for 5 turns' },
    speed_drop: { label: 'Speed drop', hint: 'Icy Wind, Electroweb, Bulldoze or Scary Face' },
    redirection: { label: 'Redirection', hint: 'Follow Me, Rage Powder, Lightning Rod or Storm Drain' },
    weather: { label: 'Weather', hint: 'Sets rain, sun, sand or snow on switch-in' },
    terrain: { label: 'Terrain', hint: 'Sets a terrain on switch-in' },
    prankster: { label: 'Prankster', hint: 'Priority status moves' },
    wide_guard: { label: 'Wide Guard', hint: 'Blocks spread moves' },
    sleep: { label: 'Sleep', hint: 'Spore, Sleep Powder, Hypnosis or Yawn' },
    helping_hand: { label: 'Helping Hand', hint: 'Boosts its partner’s attack' },
    taunt: { label: 'Taunt', hint: 'Stops status moves like Trick Room' },
};
