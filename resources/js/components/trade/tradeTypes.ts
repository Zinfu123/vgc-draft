export interface TradePokedexEntry {
    id: number;
    name: string;
    sprite_url: string | null;
}

export interface TradeLeaguePokemon {
    id: number;
    name: string;
    cost: number;
    pokemon: TradePokedexEntry | null;
}

export interface TradeTeam {
    id: number;
    name: string;
    coach: string;
    user_id: number;
    trades: number;
    draft_points: number;
    pokemon: TradeLeaguePokemon[];
}

export interface TradePokemon {
    id: number;
    league_pokemon_id: number;
    direction: 'offered' | 'requested';
    league_pokemon: TradeLeaguePokemon | null;
}

export interface Trade {
    id: number;
    status: 'pending' | 'accepted' | 'declined' | 'cancelled';
    counterparty: 'team' | 'free_agency';
    requesting_team_id: number;
    target_team_id: number | null;
    draft_points_delta: number | null;
    requesting_team: { id: number; name: string; user_id: number | null };
    target_team: { id: number; name: string; user_id: number | null } | null;
    offered_pokemon: TradePokemon[];
    requested_pokemon: TradePokemon[];
    created_at: string;
}

export interface FreeAgentPokemon {
    id: number;
    name: string;
    cost: number;
    sprite_url: string | null;
    type1?: string | null;
    type2?: string | null;
}

export interface TradeWindow {
    /** Why trades are closed right now, or null when they are open. */
    closed_reason: string | null;
    deadline_at: string | null;
}

/** A Pokémon as the trade page shows it: name, sprite and (when known) cost. */
export interface TradeMon {
    id: number;
    name: string;
    sprite_url: string | null;
    cost?: number;
}

export function tradePokemonToMon(tradePokemon: TradePokemon): TradeMon {
    return {
        id: tradePokemon.id,
        name: tradePokemon.league_pokemon?.name ?? '?',
        sprite_url: tradePokemon.league_pokemon?.pokemon?.sprite_url ?? null,
        cost: tradePokemon.league_pokemon?.cost,
    };
}

export function leaguePokemonToMon(leaguePokemon: TradeLeaguePokemon): TradeMon {
    return { id: leaguePokemon.id, name: leaguePokemon.name, sprite_url: leaguePokemon.pokemon?.sprite_url ?? null, cost: leaguePokemon.cost };
}

export function formatMonName(name: string): string {
    return name.replace(/-/g, ' ');
}
