/**
 * Shapes of the draft room page props (pages/draft/DraftDetail.vue) that are
 * shared with the draft room components.
 */

export interface DraftTeamSummary {
    id: number;
    name: string;
    logo: string | null;
    draft_points: number;
}

export interface DraftRoomConfig {
    ban_enabled: boolean;
    bans_per_user: number;
    minimum_cost_to_ban: number;
    draft_points: number;
    minimum_drafts: number;
    pick_timer_enabled?: boolean;
    pick_timer_seconds?: number | null;
    quiet_hours_enabled?: boolean;
    quiet_hours_start?: string | null;
    quiet_hours_end?: string | null;
    quiet_hours_timezone?: string | null;
    draft_date?: string | null;
    draft_start_at?: string | null;
}

export interface DraftRoomDraft {
    id: number | null;
    round_number: number;
    pick_number: number;
    status: number;
    current_deadline_at?: string | null;
    paused_at?: string | null;
    paused_remaining_seconds?: number | null;
}

export interface DraftBoardPokemon {
    id: number;
    name: string;
    sprite_url: string;
    type1: string;
    type2: string;
    cost: number;
    banned: number | boolean;
    is_drafted: number | boolean;
    drafted_by_team_id: number | null;
    drafted_by_team_name: string | null;
}

export interface DraftOrderItem {
    id: number;
    pick_number: number;
    round_number: number;
    status: number;
    team: DraftTeamSummary | null;
}

export interface BanOrderItem {
    id: number;
    ban_number: number;
    round_number: number;
    status: number;
    is_last_ban: number;
    team: DraftTeamSummary | null;
}

export type DraftTeamWithCoach = (DraftTeamSummary & { coach?: string | null }) | null;

export interface CurrentPicker {
    id: number;
    pick_number: number;
    round_number: number;
    team: DraftTeamWithCoach;
}

export interface CurrentBanner {
    id: number;
    ban_number: number;
    round_number: number;
    team: DraftTeamWithCoach;
}

export interface LastPick {
    id: number;
    round_number: number;
    pick_number: number;
    created_at?: string | null;
    team: DraftTeamSummary | null;
    league_pokemon: {
        id: number;
        name: string;
        cost: number;
        pokemon: {
            id: number;
            name: string;
            sprite_url: string;
            type1: string;
            type2: string;
        };
    };
}

export interface LastBan {
    id: number;
    round_number: number;
    created_at?: string | null;
    updated_at?: string | null;
    team: DraftTeamSummary | null;
    pokedex: {
        id: number;
        name: string;
        sprite_url: string;
        type1: string;
        type2: string;
    } | null;
}

export interface LastSkip {
    id: number;
    round_number: number;
    pick_number: number;
    skipped_at: string | null;
    team: DraftTeamWithCoach;
}

export interface LastBanSkip {
    id: number;
    round_number: number;
    ban_number: number;
    skipped_at: string | null;
    team: DraftTeamWithCoach;
}

export type LatestDraftAction =
    | { kind: 'pick'; at: number; data: LastPick }
    | { kind: 'ban'; at: number; data: LastBan }
    | { kind: 'draft_skip'; at: number; data: LastSkip }
    | { kind: 'ban_skip'; at: number; data: LastBanSkip };
