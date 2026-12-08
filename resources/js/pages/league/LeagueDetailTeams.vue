<script setup lang="ts">
import BlobBackground from '@/components/BlobBackground.vue';
import EmptyState from '@/components/EmptyState.vue';
import PageHeader from '@/components/PageHeader.vue';
import type { LeagueDetailSection } from '@/components/league/LeagueDetailLayout.vue';
import LeagueDetailLayout from '@/components/league/LeagueDetailLayout.vue';
import RosterCard from '@/components/roster/RosterCard.vue';
import RosterRow from '@/components/roster/RosterRow.vue';
import type { RosterEntry, RosterTeam } from '@/components/roster/rosterTypes';
import { Input } from '@/components/ui/input';
import { Head, usePage } from '@inertiajs/vue3';
import { useLocalStorage } from '@vueuse/core';
import { LayoutGrid, List, Search, Users } from 'lucide-vue-next';
import { computed, ref } from 'vue';

interface League {
    id: number;
    name: string;
    logo?: string;
    draft_date: string;
    set_start_date: string;
    league_owner: number;
    status: number;
    playoffs_enabled: boolean;
}

interface Team {
    id: number;
    league_id: number;
    name: string;
    coach: string;
    logo: string | null;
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
}

const props = defineProps<{
    league: League;
    section: LeagueDetailSection;
    teams: Team[];
    draft: Draft | null;
    adminFlag: boolean | number;
    matchConfig: MatchConfig | null;
    rosterTeams: RosterTeam[];
    draftPoints?: number | null;
}>();

const currentUserId = computed(() => (usePage().props.auth?.user as { id?: number } | null)?.id ?? null);

type SortMode = 'standing' | 'name';
type ViewMode = 'cards' | 'list';

const sortMode = useLocalStorage<SortMode>('rosters.sort', 'standing');
const viewMode = useLocalStorage<ViewMode>('rosters.view', 'cards');
const search = ref('');

const teamCount = computed(() => props.rosterTeams.length);
const teamCountLabel = computed(() => (teamCount.value === 1 ? '1 team' : `${teamCount.value} teams`));

/** Standing order matches the playoff seeding: victory points, then set wins, then fewest losses. */
const rankByTeamId = computed(() => {
    const ordered = [...props.rosterTeams].sort(
        (a, b) => b.victory_points - a.victory_points || b.set_wins - a.set_wins || a.set_losses - b.set_losses || a.id - b.id,
    );

    return new Map(ordered.map((team, index) => [team.id, index + 1]));
});

const normalizedSearch = computed(() => search.value.trim().toLowerCase().replace(/\s+/g, '-'));
const isSearching = computed(() => normalizedSearch.value.length > 0);

const entries = computed<RosterEntry[]>(() => {
    const list = props.rosterTeams.map((team) => {
        const matchedPokemonIds = isSearching.value
            ? team.pokemon.filter((mon) => mon.name.toLowerCase().includes(normalizedSearch.value)).map((mon) => mon.id)
            : [];

        return {
            team,
            rank: rankByTeamId.value.get(team.id) ?? 0,
            isMine: currentUserId.value !== null && team.user_id === currentUserId.value,
            matchedPokemonIds,
            isMatch: !isSearching.value || matchedPokemonIds.length > 0,
        };
    });

    return list.sort((a, b) => {
        if (a.isMine !== b.isMine) {
            return a.isMine ? -1 : 1;
        }

        return sortMode.value === 'name' ? a.team.name.localeCompare(b.team.name) : a.rank - b.rank;
    });
});

const matchingTeamCount = computed(() => entries.value.filter((entry) => entry.matchedPokemonIds.length > 0).length);

const searchSummary = computed(() => {
    if (!isSearching.value) {
        return null;
    }

    if (matchingTeamCount.value === 0) {
        return 'No team has a Pokémon matching that name.';
    }

    const names = entries.value
        .filter((entry) => entry.matchedPokemonIds.length > 0)
        .map((entry) => entry.team.name)
        .join(', ');

    return `On ${names}.`;
});

const segmentClass = (active: boolean): string =>
    active ? 'bg-background text-foreground shadow-sm' : 'text-muted-foreground hover:text-foreground';
</script>

<template>
    <LeagueDetailLayout :league="league" section="rosters" :teams="teams" :draft="draft" :adminFlag="adminFlag" :matchConfig="matchConfig">
        <Head :title="`Rosters · ${league.name}`" />

        <div class="relative">
            <BlobBackground>
                <div class="absolute -top-20 right-0 h-72 w-72 rounded-full bg-dragontype/12 blur-3xl dark:bg-dragontype/18" />
                <div class="absolute top-1/4 -left-24 h-64 w-64 rounded-full bg-watertype/12 blur-3xl dark:bg-watertype/18" />
                <div class="absolute bottom-0 left-1/3 h-48 w-64 rounded-full bg-steeltype/10 blur-3xl dark:bg-steeltype/15" />
            </BlobBackground>

            <div class="relative z-10 flex flex-col gap-5">
                <PageHeader as="h2" eyebrow="Rosters" title="Teams" :icon="Users">
                    {{ teamCountLabel }}<template v-if="draftPoints"> · {{ draftPoints }} draft points each</template>
                </PageHeader>

                <EmptyState
                    v-if="teamCount === 0"
                    :icon="Users"
                    title="No teams in this league yet"
                    description="After coaches register, each team shows up here with their drafted Pokémon."
                />

                <template v-else>
                    <div class="flex flex-col gap-2 sm:flex-row sm:items-center">
                        <div class="relative sm:max-w-xs sm:flex-1">
                            <Search
                                class="pointer-events-none absolute top-1/2 left-2.5 size-4 -translate-y-1/2 text-muted-foreground"
                                aria-hidden="true"
                            />
                            <Input v-model="search" type="search" placeholder="Find a Pokémon" class="pl-8" aria-label="Find a Pokémon on a roster" />
                        </div>
                        <div class="flex items-center gap-2 sm:ml-auto">
                            <div class="inline-flex rounded-lg bg-muted p-0.5 text-xs font-medium" role="group" aria-label="Sort teams">
                                <button
                                    type="button"
                                    class="rounded-md px-2.5 py-1.5 transition-colors"
                                    :class="segmentClass(sortMode === 'standing')"
                                    :aria-pressed="sortMode === 'standing'"
                                    @click="sortMode = 'standing'"
                                >
                                    Standing
                                </button>
                                <button
                                    type="button"
                                    class="rounded-md px-2.5 py-1.5 transition-colors"
                                    :class="segmentClass(sortMode === 'name')"
                                    :aria-pressed="sortMode === 'name'"
                                    @click="sortMode = 'name'"
                                >
                                    Name
                                </button>
                            </div>
                            <div class="inline-flex rounded-lg bg-muted p-0.5" role="group" aria-label="Layout">
                                <button
                                    type="button"
                                    class="rounded-md p-1.5 transition-colors"
                                    :class="segmentClass(viewMode === 'cards')"
                                    :aria-pressed="viewMode === 'cards'"
                                    aria-label="Cards"
                                    title="Cards"
                                    @click="viewMode = 'cards'"
                                >
                                    <LayoutGrid class="size-4" aria-hidden="true" />
                                </button>
                                <button
                                    type="button"
                                    class="rounded-md p-1.5 transition-colors"
                                    :class="segmentClass(viewMode === 'list')"
                                    :aria-pressed="viewMode === 'list'"
                                    aria-label="Compact list"
                                    title="Compact list"
                                    @click="viewMode = 'list'"
                                >
                                    <List class="size-4" aria-hidden="true" />
                                </button>
                            </div>
                        </div>
                    </div>

                    <p v-if="searchSummary" class="-mt-2 text-sm text-muted-foreground" aria-live="polite">{{ searchSummary }}</p>

                    <div v-if="viewMode === 'cards'" class="grid grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-3">
                        <RosterCard
                            v-for="entry in entries"
                            :key="entry.team.id"
                            :entry="entry"
                            :draft-points="draftPoints ?? null"
                            :is-searching="isSearching"
                        />
                    </div>
                    <div v-else class="divide-y divide-border overflow-hidden rounded-xl border border-border/80 bg-card shadow-sm">
                        <RosterRow
                            v-for="entry in entries"
                            :key="entry.team.id"
                            :entry="entry"
                            :draft-points="draftPoints ?? null"
                            :is-searching="isSearching"
                        />
                    </div>
                </template>
            </div>
        </div>
    </LeagueDetailLayout>
</template>
