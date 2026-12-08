import { multiplier, normalizeTypeName } from '@/lib/typeEffectiveness';

export interface VersionGroupRow {
    id: number;
    slug: string;
    name: string;
    generation: number;
    sort_order: number;
}

export interface OpponentRow {
    id: number;
    name: string;
}

export interface MyTeamRow {
    id: number;
    name: string;
    league_id: number;
    league_name: string;
    opponents: OpponentRow[];
}

export interface LearnsetRow {
    move_id?: number | null;
    move_slug?: string | null;
    move_name: string;
    method?: string | null;
    level?: number | null;
    type_slug?: string | null;
    damage_class?: string | null;
    power?: number | null;
    accuracy?: number | null;
    ailment_name?: string | null;
}

export interface PokedexHit {
    id: number;
    name: string;
    sprite_url: string;
    type1: string;
    type2: string | null;
}

/** One Pokémon from a drafted league roster (team-coverage.roster). */
export interface RosterMon {
    pokedex_id: number | null;
    name: string;
    sprite_url: string | null;
    type1: string | null;
    type2: string | null;
    cost?: number;
}

export interface LoadedRoster {
    teamId: number;
    teamName: string;
    mons: RosterMon[];
}

export type Side = 'ally' | 'enemy';

export type MoveIdTuple = [string | null, string | null, string | null, string | null];

export interface CoverageSlot {
    pokedexId: number | null;
    label: string;
    spriteUrl: string | null;
    type1: string;
    type2: string;
    teraType: string;
    learnset: LearnsetRow[];
    moveIds: MoveIdTuple;
    loadingLearnset: boolean;
}

export function emptySlot(): CoverageSlot {
    return {
        pokedexId: null,
        label: '',
        spriteUrl: null,
        type1: '',
        type2: '',
        teraType: '',
        learnset: [],
        moveIds: [null, null, null, null],
        loadingLearnset: false,
    };
}

export function moveKey(row: LearnsetRow): string {
    return row.move_slug ?? (row.move_id != null ? String(row.move_id) : row.move_name);
}

/** "iron-bundle" → "Iron-Bundle", "ninetales-alola" → "Ninetales-Alola". */
export function displayName(name: string): string {
    return name
        .split('-')
        .map((part) => (part ? part.charAt(0).toUpperCase() + part.slice(1) : part))
        .join('-');
}

export function typeStyle(type: string | null | undefined): Record<string, string> {
    const normalized = type ? normalizeTypeName(type) : null;

    return normalized ? { backgroundColor: `var(--${normalized.toLowerCase()}type)` } : {};
}

/** Damaging moves, with same-type (STAB) moves first, then by power. */
export function damagingMoves(slot: CoverageSlot): LearnsetRow[] {
    const ownTypes = new Set([slot.type1, slot.type2, slot.teraType].map((t) => normalizeTypeName(t ?? '')).filter(Boolean));

    return slot.learnset
        .filter((r) => (r.damage_class === 'physical' || r.damage_class === 'special') && r.type_slug && normalizeTypeName(String(r.type_slug)))
        .filter((r, i, all) => all.findIndex((o) => moveKey(o) === moveKey(r)) === i)
        .sort((a, b) => {
            const aStab = ownTypes.has(normalizeTypeName(String(a.type_slug))) ? 1 : 0;
            const bStab = ownTypes.has(normalizeTypeName(String(b.type_slug))) ? 1 : 0;

            return bStab - aStab || (b.power ?? 0) - (a.power ?? 0) || a.move_name.localeCompare(b.move_name);
        });
}

export interface Attack {
    label: string;
    type: string;
    isStab: boolean;
}

/** The chosen moves, or the Pokémon's own types (STAB) when no moves are picked yet. */
export function attacksFor(slot: CoverageSlot): Attack[] {
    const picked: Attack[] = [];
    for (const id of slot.moveIds) {
        if (id === null) {
            continue;
        }
        const move = slot.learnset.find((r) => moveKey(r) === id);
        const type = move?.type_slug ? normalizeTypeName(String(move.type_slug)) : null;
        if (move && type) {
            picked.push({ label: move.move_name, type, isStab: false });
        }
    }
    if (picked.length > 0) {
        return picked;
    }

    return [slot.type1, slot.type2, slot.teraType]
        .map((t) => normalizeTypeName(t ?? ''))
        .filter((t, i, all): t is NonNullable<typeof t> => t !== null && all.indexOf(t) === i)
        .map((type) => ({ label: `${type} STAB`, type, isStab: true }));
}

export interface BestHit {
    mult: number;
    attack: Attack | null;
}

export function bestHit(attacker: CoverageSlot, defender: CoverageSlot): BestHit {
    let best: BestHit = { mult: -1, attack: null };
    for (const attack of attacksFor(attacker)) {
        const mult = multiplier(attack.type, defender.type1, defender.type2 || null, defender.teraType || null);
        if (mult > best.mult) {
            best = { mult, attack };
        }
    }

    return best.attack ? best : { mult: 1, attack: null };
}

export function filledSlots(slots: CoverageSlot[]): CoverageSlot[] {
    return slots.filter((s) => s.pokedexId !== null && s.type1.trim() !== '');
}

export type CellKind = 'neutral' | 'weak2' | 'weak4' | 'resistHalf' | 'resistQuarter' | 'immune';

export function cellKind(mult: number): CellKind {
    if (mult === 0) {
        return 'immune';
    }
    if (mult >= 4) {
        return 'weak4';
    }
    if (mult > 1) {
        return 'weak2';
    }
    if (mult <= 0.25) {
        return 'resistQuarter';
    }
    if (mult < 1) {
        return 'resistHalf';
    }

    return 'neutral';
}

export function multLabel(mult: number): string {
    if (mult === 0) {
        return '0';
    }
    if (mult === 0.25) {
        return '¼';
    }
    if (mult === 0.5) {
        return '½';
    }

    return `${mult}×`;
}

/** Tailwind classes for a multiplier cell, from the defender's point of view when `defending` is true. */
export function cellClass(mult: number, defending: boolean): string {
    const kind = cellKind(mult);
    const good = defending ? ['resistHalf', 'resistQuarter', 'immune'] : ['weak2', 'weak4'];
    const strong = kind === 'weak4' || kind === 'resistQuarter' || kind === 'immune';
    if (kind === 'neutral') {
        return 'text-muted-foreground/40';
    }
    if (good.includes(kind)) {
        return strong ? 'bg-emerald-600 text-white dark:bg-emerald-500' : 'bg-emerald-500/15 text-emerald-700 dark:text-emerald-300';
    }

    return strong ? 'bg-red-600 text-white dark:bg-red-500' : 'bg-red-500/15 text-red-700 dark:text-red-300';
}
