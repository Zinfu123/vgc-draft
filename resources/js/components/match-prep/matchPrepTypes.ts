export interface DraftMon {
    league_pokemon_id: number;
    pokedex_id?: number | null;
    /** Showdown species id in the league's regulation (for the damage calculator). */
    showdown_id?: string | null;
    species_label: string;
    nickname_label: string | null;
    sprite_url: string | null;
    type1: string | null;
    type2: string | null;
    cost: number;
    /** Base Speed in the league's regulation, when known. */
    base_speed?: number | null;
    /** Support tags (see SUPPORT_TAGS in lib/speedTiers). */
    support?: string[];
}

export interface MatchPrepCalcPayload {
    my_league_pokemon_id: number | null;
    opponent_league_pokemon_id: number | null;
    body: string;
    legacy_title?: string;
}

export interface MatchPrepNotePayload {
    id: number | null;
    bring_six_slots: (number | null)[];
    plan_1_slots: (number | null)[];
    plan_2_slots: (number | null)[];
    plan_3_slots: (number | null)[];
    plan_1_notes: string;
    plan_2_notes: string;
    plan_3_notes: string;
    calcs: MatchPrepCalcPayload[];
    share_enabled: boolean;
    share_uuid: string | null;
}

export interface MatchRow {
    my_team_id: number;
    set: {
        id: number;
        round: number;
        team1_id: number;
        team2_id: number;
        team1_score: number | null;
        team2_score: number | null;
        winner_id: number | null;
        replay1: string | null;
        replay2: string | null;
        replay3: string | null;
    };
    opponent: {
        team_id: number;
        name: string;
        logo: string | null;
        roster: DraftMon[];
    };
    my_roster: DraftMon[];
    note: MatchPrepNotePayload;
}

export function isPlayed(row: MatchRow): boolean {
    return row.set.winner_id !== null;
}

export function myScore(row: MatchRow): number | null {
    return row.set.team1_id === row.my_team_id ? row.set.team1_score : row.set.team2_score;
}

export function theirScore(row: MatchRow): number | null {
    return row.set.team1_id === row.my_team_id ? row.set.team2_score : row.set.team1_score;
}

export function resultLabel(row: MatchRow): 'Win' | 'Loss' | null {
    if (row.set.winner_id === null) {
        return null;
    }

    return row.set.winner_id === row.my_team_id ? 'Win' : 'Loss';
}
