<script setup lang="ts">
import CommissionerSubNav from '@/components/league/CommissionerSubNav.vue';
import LeagueSectionNav, { type LeagueSection } from '@/components/league/LeagueSectionNav.vue';
import TeamForm from '@/components/team/TeamForm.vue';
import AppLayout from '@/layouts/AppLayout.vue';
import { type BreadcrumbItem } from '@/types';
import { Head, usePage } from '@inertiajs/vue3';
import { AlertTriangle } from 'lucide-vue-next';
import { computed } from 'vue';

export type LeagueDetailSection = LeagueSection;

// League status constants
const LEAGUE_STATUS_REGISTRATION = 2;

interface League {
    id: number;
    name: string;
    logo?: string;
    draft_date: string;
    set_start_date: string;
    league_owner: number;
    require_showdown_username?: boolean;
    status: number;
    playoffs_enabled: boolean;
}

interface Team {
    id: number;
    league_id: number;
    name: string;
    coach: string;
    logo: string | null;
    user_id: number;
    showdown_username?: string | null;
    set_wins: number;
    set_losses: number;
    victory_points: number;
}

interface Draft {
    id: number | null;
    round_number: number;
    pick_number: number;
    status: number;
}

interface MatchConfig {
    id: number;
    league_id: number;
    number_of_pools: number;
    frequency_type: number;
    frequency_value: number;
    status: number;
    require_replays_before_results: boolean;
    auto_complete_set_from_replays: boolean;
}

const props = defineProps<{
    league: League;
    section: LeagueDetailSection;
    teams: Team[];
    draft: Draft | null;
    adminFlag: boolean | number;
    matchConfig: MatchConfig | null;
}>();

const page = usePage();
const user = page.props.auth.user as { id?: number; name?: string; showdown_username?: string | null } | null;
const coachexists = props.teams.some((team) => team.user_id === user?.id);
const userTeam = props.teams.find((team) => team.user_id === user?.id) ?? null;

const showdownRequired = computed(() => !!props.league.require_showdown_username);
const userHasShowdown = computed(() => {
    const teamVal = userTeam?.showdown_username?.trim();
    const profileVal = user?.showdown_username?.trim();
    return !!(teamVal || profileVal);
});
const needsShowdownWarning = computed(() => showdownRequired.value && coachexists && !userHasShowdown.value);

/** Newest published rules version; joining asks the coach to confirm they read it. */
const rulesVersion = computed(() => (page.props.leagueRulesVersion as number | null | undefined) ?? null);

const isAdmin = computed(() => props.adminFlag === true || props.adminFlag === 1);

const draftCompleted = computed(() => props.draft !== null && props.draft.status === 0);

const SECTION_LABELS: Partial<Record<LeagueDetailSection, string>> = {
    team: coachexists ? 'My team' : 'Teams',
    draft: 'Draft',
    rosters: 'Rosters',
    schedule: 'Matches',
    pokemon: 'Pokémon',
    stats: 'Stats',
    trades: 'Trades',
    rules: 'Rules',
    commissioner: 'Commissioner',
};

/** Short label and colour for the league's current phase, keyed by LeagueStatus value. */
const PHASES: Record<number, { label: string; class: string }> = {
    0: { label: 'Cancelled', class: 'bg-red-500/15 text-red-700 dark:bg-red-500/20 dark:text-red-300' },
    1: { label: 'Completed', class: 'bg-emerald-500/15 text-emerald-700 dark:bg-emerald-500/20 dark:text-emerald-300' },
    2: { label: 'Registration', class: 'bg-sky-500/15 text-sky-800 dark:bg-sky-500/20 dark:text-sky-200' },
    3: { label: 'Preseason', class: 'bg-amber-500/15 text-amber-800 dark:bg-amber-500/20 dark:text-amber-200' },
    4: { label: 'Regular season', class: 'bg-indigo-500/15 text-indigo-800 dark:bg-indigo-500/20 dark:text-indigo-200' },
    5: { label: 'Playoffs', class: 'bg-violet-500/15 text-violet-800 dark:bg-violet-500/20 dark:text-violet-200' },
};

const phase = computed(() => PHASES[props.league.status] ?? null);

const breadcrumbs = computed<BreadcrumbItem[]>(() => {
    const trail: BreadcrumbItem[] = [
        { title: 'Leagues', href: '/leagues' },
        { title: props.league.name, href: `/leagues/${props.league.id}` },
    ];
    const label = SECTION_LABELS[props.section];

    if (label) {
        trail.push({ title: label, href: page.url });
    }

    return trail;
});
</script>

<template>
    <AppLayout :breadcrumbs="breadcrumbs">
        <Head :title="props.league.name" />
        <div class="mx-auto w-full max-w-screen-2xl px-4 pt-4 pb-24 sm:px-6 md:pb-10 lg:px-8">
            <!-- Showdown username required notice -->
            <div
                v-if="needsShowdownWarning"
                class="mb-4 flex items-start gap-3 rounded-lg border border-amber-300 bg-amber-50 px-4 py-3 text-sm text-amber-900 dark:border-amber-700/60 dark:bg-amber-950/40 dark:text-amber-200"
            >
                <AlertTriangle class="mt-0.5 size-4 shrink-0 text-amber-600 dark:text-amber-400" />
                <div class="flex-1">
                    <p class="font-medium">Showdown username required</p>
                    <p class="text-amber-800 dark:text-amber-300">
                        This league requires all coaches to have a Pokémon Showdown username. Add yours via the
                        <strong>Edit Team</strong> button to participate in matches.
                    </p>
                </div>
            </div>

            <div class="overflow-hidden rounded-2xl border border-border/80 bg-card/70 shadow-sm backdrop-blur-sm">
                <div class="h-1 bg-brand-gradient" aria-hidden="true" />
                <div class="flex items-center justify-between gap-3 p-3 sm:gap-4 sm:p-5">
                    <div class="flex min-w-0 items-center gap-3 sm:gap-4">
                        <div
                            class="flex size-12 shrink-0 items-center justify-center overflow-hidden rounded-xl bg-gradient-to-br from-primary/25 via-violet-500/15 to-sky-500/10 ring-1 ring-border sm:size-16"
                        >
                            <img v-if="props.league.logo" :src="props.league.logo" alt="" class="size-full object-contain p-1" />
                            <span v-else class="font-display text-xl font-bold text-primary/70 sm:text-2xl" aria-hidden="true">
                                {{ props.league.name.charAt(0).toUpperCase() }}
                            </span>
                        </div>
                        <div class="flex min-w-0 flex-col gap-1.5">
                            <h1 class="line-clamp-2 text-xl leading-tight font-bold sm:text-3xl">{{ props.league.name }}</h1>
                            <span v-if="phase" class="w-fit rounded-full px-2.5 py-0.5 text-xs font-semibold whitespace-nowrap" :class="phase.class">
                                {{ phase.label }}
                            </span>
                        </div>
                    </div>
                    <div class="shrink-0">
                        <TeamForm
                            v-if="!coachexists && props.league.status === LEAGUE_STATUS_REGISTRATION"
                            :league_id="props.league.id"
                            command="create"
                            :user_team="null"
                            :rules-version="rulesVersion"
                        />
                        <TeamForm
                            v-if="coachexists"
                            :league_id="props.league.id"
                            command="edit"
                            :user_team="userTeam"
                            :initial-open="needsShowdownWarning"
                        />
                    </div>
                </div>
            </div>
            <LeagueSectionNav
                class="mt-4"
                :league-id="props.league.id"
                :section="props.section"
                :is-admin="isAdmin"
                :draft-completed="draftCompleted"
                :has-team="coachexists"
            />
            <div v-if="props.section === 'commissioner'" class="grid min-h-[200px] w-full gap-6 pt-6 md:grid-cols-[12rem_minmax(0,1fr)] lg:gap-8">
                <CommissionerSubNav :league="props.league" class="md:sticky md:top-4 md:self-start" />
                <div class="min-w-0">
                    <slot />
                </div>
            </div>
            <div v-else class="min-h-[200px] w-full pt-6">
                <slot />
            </div>
        </div>
    </AppLayout>
</template>
