export interface RosterPokemon {
    id: number;
    name: string;
    cost: number;
    sprite_url: string | null;
    type1: string | null;
    type2: string | null;
}

export interface RosterTeam {
    id: number;
    league_id: number;
    user_id: number | null;
    name: string;
    logo: string | null;
    coach: string;
    coach_discord_avatar_url: string | null;
    set_wins: number;
    set_losses: number;
    victory_points: number;
    points_spent: number;
    pokemon: RosterPokemon[];
}

/** A roster team as the page shows it: standing rank, whether it is the viewer's, and which Pokémon match the search. */
export interface RosterEntry {
    team: RosterTeam;
    rank: number;
    isMine: boolean;
    /** Ids of this team's Pokémon that match the search; empty when there is no search. */
    matchedPokemonIds: number[];
    /** False when a search is active and this team has none of the matches. */
    isMatch: boolean;
}
