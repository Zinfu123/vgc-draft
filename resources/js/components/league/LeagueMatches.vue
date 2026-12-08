<script setup lang="ts">
import SetListItem, { type SetListRow } from '@/components/match/SetListItem.vue';
import { Label } from '@/components/ui/label';
import { router } from '@inertiajs/vue3';
import { ChevronDown, Swords } from 'lucide-vue-next';
import { computed, ref } from 'vue';

type SetRow = SetListRow;

type GroupedSets = Record<number, SetRow[]>;

interface TeamOption {
    id: number;
    name: string;
}

const props = defineProps<{
    leagueId: number;
    teams: TeamOption[];
    team_next: SetRow | null;
    played_sets: GroupedSets;
    upcoming_sets: GroupedSets;
    matchesFilterTeamId: number | null;
}>();

function teamIdsMatch(a: unknown, b: unknown): boolean {
    if (a === null || a === undefined || b === null || b === undefined) {
        return false;
    }

    return Number(a) === Number(b);
}

function filterGroupedSets(grouped: GroupedSets, teamId: number | null | undefined): GroupedSets {
    if (teamId == null) {
        return grouped;
    }

    const needle = Number(teamId);
    const out: GroupedSets = {};
    for (const key of Object.keys(grouped)) {
        const rows = (grouped as Record<string, SetRow[]>)[key];
        if (!rows) {
            continue;
        }
        const items = rows.filter((s) => teamIdsMatch(s.team1.id, needle) || teamIdsMatch(s.team2?.id, needle));
        if (items.length > 0) {
            out[Number(key)] = items;
        }
    }

    return out;
}

const filteredPlayedSets = computed(() => filterGroupedSets(props.played_sets, props.matchesFilterTeamId));

const filteredUpcomingSets = computed(() => filterGroupedSets(props.upcoming_sets, props.matchesFilterTeamId));

const filteredTeamName = computed(() => props.teams.find((t) => teamIdsMatch(t.id, props.matchesFilterTeamId))?.name ?? null);

const nextSetHeading = computed(() => {
    if (props.matchesFilterTeamId != null && filteredTeamName.value) {
        return `Next for ${filteredTeamName.value}`;
    }

    return 'Your next set';
});

const hasPlayedForFilter = computed(() => Object.keys(filteredPlayedSets.value).length > 0);

const hasUpcomingForFilter = computed(() => Object.keys(filteredUpcomingSets.value).length > 0);

function onTeamFilterChange(raw: string): void {
    const next = raw === '' ? undefined : Number(raw);
    if (next !== undefined && Number.isNaN(next)) {
        return;
    }

    const url = route('leagues.schedule', {
        league: props.leagueId,
        view: 'matches',
        ...(next !== undefined ? { team: next } : {}),
    });

    router.get(url, {}, { replace: true, preserveScroll: true });
}

/** Rounds shown before "Show all rounds" is pressed. */
const COLLAPSED_ROUND_COUNT = 2;

const showAllUpcoming = ref(false);
const showAllPlayed = ref(false);

function roundsOf(grouped: GroupedSets, order: 'asc' | 'desc'): { round: number; sets: SetRow[] }[] {
    return Object.keys(grouped)
        .map(Number)
        .filter((n) => !Number.isNaN(n))
        .sort((a, b) => (order === 'asc' ? a - b : b - a))
        .map((round) => ({ round, sets: grouped[round] ?? [] }));
}

const upcomingRounds = computed(() => roundsOf(filteredUpcomingSets.value, 'asc'));
const playedRounds = computed(() => roundsOf(filteredPlayedSets.value, 'desc'));

const visibleUpcomingRounds = computed(() => (showAllUpcoming.value ? upcomingRounds.value : upcomingRounds.value.slice(0, COLLAPSED_ROUND_COUNT)));
const visiblePlayedRounds = computed(() => (showAllPlayed.value ? playedRounds.value : playedRounds.value.slice(0, COLLAPSED_ROUND_COUNT)));
</script>

<template>
    <div class="flex w-full flex-col gap-6">
        <div class="flex flex-col gap-4 sm:flex-row sm:items-end sm:justify-between">
            <div class="space-y-1">
                <p class="flex items-center gap-2 text-xs font-semibold tracking-[0.2em] text-muted-foreground uppercase">
                    <Swords class="size-3.5 opacity-70" aria-hidden="true" />
                    Schedule
                </p>
                <h2 class="text-2xl font-bold tracking-tight sm:text-3xl">Matches</h2>
                <p class="text-sm text-muted-foreground">Every set by round. Pick a team to see only their matches.</p>
            </div>
            <div class="flex w-full flex-col gap-1.5 sm:max-w-xs">
                <Label for="matches-team-filter">Team</Label>
                <select
                    id="matches-team-filter"
                    class="flex h-11 min-h-11 w-full rounded-md border border-input bg-background px-3 py-2 text-base shadow-sm focus-visible:ring-1 focus-visible:ring-ring focus-visible:outline-none md:h-10 md:min-h-10 md:text-sm"
                    :value="matchesFilterTeamId != null ? String(matchesFilterTeamId) : ''"
                    @change="onTeamFilterChange(($event.target as HTMLSelectElement).value)"
                >
                    <option value="">All teams</option>
                    <option v-for="t in teams" :key="t.id" :value="String(t.id)">{{ t.name }}</option>
                </select>
            </div>
        </div>

        <section v-if="team_next" class="overflow-hidden rounded-xl border border-primary/30 bg-primary/5 shadow-sm">
            <h3 class="px-4 pt-3 text-xs font-semibold tracking-wider text-primary uppercase">
                {{ nextSetHeading }} &middot; Round {{ team_next.round }}
            </h3>
            <SetListItem :set="team_next" featured />
        </section>

        <div class="grid grid-cols-1 gap-6 lg:grid-cols-2">
            <section class="flex flex-col gap-3" aria-labelledby="sets-to-play-heading">
                <h3 id="sets-to-play-heading" class="text-lg font-bold tracking-tight">To play</h3>
                <p
                    v-if="!hasUpcomingForFilter"
                    class="rounded-xl border border-dashed border-border px-4 py-8 text-center text-sm text-muted-foreground"
                >
                    {{ matchesFilterTeamId != null ? 'No upcoming sets involve this team.' : 'No upcoming sets in this league.' }}
                </p>
                <template v-else>
                    <div
                        v-for="group in visibleUpcomingRounds"
                        :key="`up-${group.round}`"
                        class="overflow-hidden rounded-xl border border-border bg-card shadow-sm"
                    >
                        <p class="border-b border-border bg-muted/40 px-4 py-2 text-xs font-semibold tracking-wider text-muted-foreground uppercase">
                            Round {{ group.round }}
                        </p>
                        <ul role="list" class="divide-y divide-border">
                            <li v-for="row in group.sets" :key="row.id"><SetListItem :set="row" /></li>
                        </ul>
                    </div>
                    <button
                        v-if="upcomingRounds.length > COLLAPSED_ROUND_COUNT"
                        type="button"
                        class="inline-flex items-center justify-center gap-1 self-center rounded-md px-3 py-1.5 text-sm font-medium text-muted-foreground hover:text-foreground"
                        @click="showAllUpcoming = !showAllUpcoming"
                    >
                        {{ showAllUpcoming ? 'Show fewer rounds' : `Show all ${upcomingRounds.length} rounds` }}
                        <ChevronDown class="size-4 transition-transform" :class="{ 'rotate-180': showAllUpcoming }" />
                    </button>
                </template>
            </section>

            <section class="flex flex-col gap-3" aria-labelledby="sets-played-heading">
                <h3 id="sets-played-heading" class="text-lg font-bold tracking-tight">Played</h3>
                <p
                    v-if="!hasPlayedForFilter"
                    class="rounded-xl border border-dashed border-border px-4 py-8 text-center text-sm text-muted-foreground"
                >
                    {{ matchesFilterTeamId != null ? 'No played sets involve this team.' : 'No completed sets yet.' }}
                </p>
                <template v-else>
                    <div
                        v-for="group in visiblePlayedRounds"
                        :key="`played-${group.round}`"
                        class="overflow-hidden rounded-xl border border-border bg-card shadow-sm"
                    >
                        <p class="border-b border-border bg-muted/40 px-4 py-2 text-xs font-semibold tracking-wider text-muted-foreground uppercase">
                            Round {{ group.round }}
                        </p>
                        <ul role="list" class="divide-y divide-border">
                            <li v-for="row in group.sets" :key="row.id"><SetListItem :set="row" /></li>
                        </ul>
                    </div>
                    <button
                        v-if="playedRounds.length > COLLAPSED_ROUND_COUNT"
                        type="button"
                        class="inline-flex items-center justify-center gap-1 self-center rounded-md px-3 py-1.5 text-sm font-medium text-muted-foreground hover:text-foreground"
                        @click="showAllPlayed = !showAllPlayed"
                    >
                        {{ showAllPlayed ? 'Show fewer rounds' : `Show all ${playedRounds.length} rounds` }}
                        <ChevronDown class="size-4 transition-transform" :class="{ 'rotate-180': showAllPlayed }" />
                    </button>
                </template>
            </section>
        </div>
    </div>
</template>
