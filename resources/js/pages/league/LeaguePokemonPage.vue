<script setup lang="ts">
import EmptyState from '@/components/EmptyState.vue';
import PageHeader from '@/components/PageHeader.vue';
import type { LeagueDetailSection } from '@/components/league/LeagueDetailLayout.vue';
import LeagueDetailLayout from '@/components/league/LeagueDetailLayout.vue';
import PokemonCard from '@/components/pokemon/PokemonCard.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Head, Link } from '@inertiajs/vue3';
import { ArrowDownWideNarrow, Ban, PawPrint, Search } from 'lucide-vue-next';
import { computed, ref, watch } from 'vue';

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

interface PoolPokemon {
    id: number;
    pokedex_id: number;
    name: string;
    sprite_url: string;
    type1: string;
    type2: string;
    cost: number;
    banned: boolean;
    is_drafted: number;
    drafted_by_team_id: number | null;
    drafted_by_team_name: string | null;
}

const props = defineProps<{
    league: League;
    section: LeagueDetailSection;
    teams: Team[];
    draft: Draft | null;
    adminFlag: boolean | number;
    matchConfig: MatchConfig | null;
    pool: PoolPokemon[];
}>();

type StatusFilter = 'available' | 'drafted' | 'banned' | 'all';
type SortMode = 'cost-desc' | 'cost-asc' | 'name';

/** How many cards to render at a time; the pool can run to several hundred. */
const PAGE_SIZE = 96;

const status = ref<StatusFilter>('available');
const search = ref('');
const typeFilter = ref('');
const minCost = ref<number | ''>('');
const maxCost = ref<number | ''>('');
const sortMode = ref<SortMode>('cost-desc');
const visibleCount = ref(PAGE_SIZE);

function statusOf(mon: PoolPokemon): Exclude<StatusFilter, 'all'> {
    if (mon.banned) {
        return 'banned';
    }

    return mon.is_drafted ? 'drafted' : 'available';
}

const counts = computed(() => {
    const result = { available: 0, drafted: 0, banned: 0, all: props.pool.length };

    for (const mon of props.pool) {
        result[statusOf(mon)]++;
    }

    return result;
});

const statusTabs = computed(() => [
    { value: 'available' as const, label: 'Available', count: counts.value.available },
    { value: 'drafted' as const, label: 'Drafted', count: counts.value.drafted },
    { value: 'banned' as const, label: 'Banned', count: counts.value.banned },
    { value: 'all' as const, label: 'All', count: counts.value.all },
]);

const types = computed(() =>
    [...new Set(props.pool.flatMap((mon) => [mon.type1, mon.type2]).filter((type) => Boolean(type) && type !== '-'))].sort(),
);

const filtered = computed(() => {
    const query = search.value.trim().toLowerCase().replace(/\s+/g, '-');
    const min = minCost.value === '' ? null : Number(minCost.value);
    const max = maxCost.value === '' ? null : Number(maxCost.value);

    const list = props.pool.filter(
        (mon) =>
            (status.value === 'all' || statusOf(mon) === status.value) &&
            (query === '' ||
                mon.name.toLowerCase().includes(query) ||
                (mon.drafted_by_team_name ?? '').toLowerCase().includes(search.value.trim().toLowerCase())) &&
            (typeFilter.value === '' || mon.type1 === typeFilter.value || mon.type2 === typeFilter.value) &&
            (min === null || mon.cost >= min) &&
            (max === null || mon.cost <= max),
    );

    return [...list].sort((a, b) => {
        if (sortMode.value === 'name') {
            return a.name.localeCompare(b.name);
        }

        const byCost = sortMode.value === 'cost-desc' ? b.cost - a.cost : a.cost - b.cost;

        return byCost || a.name.localeCompare(b.name);
    });
});

watch([status, search, typeFilter, minCost, maxCost, sortMode], () => {
    visibleCount.value = PAGE_SIZE;
});

const visible = computed(() => filtered.value.slice(0, visibleCount.value));

/** Cost-tier sections when sorting by cost; a single unlabelled section when sorting by name. */
const sections = computed(() => {
    if (sortMode.value === 'name') {
        return [{ key: 'all', label: null as string | null, total: filtered.value.length, mons: visible.value }];
    }

    const totals = new Map<number, number>();

    for (const mon of filtered.value) {
        totals.set(mon.cost, (totals.get(mon.cost) ?? 0) + 1);
    }

    const groups: { key: string; label: string | null; total: number; mons: PoolPokemon[] }[] = [];

    for (const mon of visible.value) {
        const last = groups[groups.length - 1];

        if (last && last.key === String(mon.cost)) {
            last.mons.push(mon);
        } else {
            groups.push({ key: String(mon.cost), label: `${mon.cost} pts`, total: totals.get(mon.cost) ?? 0, mons: [mon] });
        }
    }

    return groups;
});

const hasFilters = computed(() => search.value !== '' || typeFilter.value !== '' || minCost.value !== '' || maxCost.value !== '');

function clearFilters(): void {
    search.value = '';
    typeFilter.value = '';
    minCost.value = '';
    maxCost.value = '';
}

const selectClass = 'h-9 rounded-md border border-input bg-background px-2 text-sm capitalize focus:ring-2 focus:ring-ring focus:outline-none';
</script>

<template>
    <LeagueDetailLayout :league="league" section="pokemon" :teams="teams" :draft="draft" :adminFlag="adminFlag" :matchConfig="matchConfig">
        <Head :title="`Pokémon · ${league.name}`" />

        <div class="flex flex-col gap-5">
            <PageHeader as="h2" eyebrow="Pokémon" title="Pokémon pool" :icon="PawPrint">
                {{ counts.available }} available · {{ counts.drafted }} drafted<template v-if="counts.banned > 0">
                    · {{ counts.banned }} banned</template
                >
            </PageHeader>

            <div class="-mx-4 overflow-x-auto px-4 sm:mx-0 sm:px-0">
                <div class="inline-flex rounded-lg bg-muted p-0.5 text-sm font-medium" role="tablist" aria-label="Pokémon status">
                    <button
                        v-for="tab in statusTabs"
                        :key="tab.value"
                        type="button"
                        role="tab"
                        class="flex items-center gap-1.5 rounded-md px-3 py-1.5 whitespace-nowrap transition-colors"
                        :class="status === tab.value ? 'bg-background text-foreground shadow-sm' : 'text-muted-foreground hover:text-foreground'"
                        :aria-selected="status === tab.value"
                        @click="status = tab.value"
                    >
                        {{ tab.label }}
                        <span class="text-xs text-muted-foreground tabular-nums">{{ tab.count }}</span>
                    </button>
                </div>
            </div>

            <div class="flex flex-wrap items-center gap-2">
                <div class="relative w-full sm:w-64">
                    <Search class="pointer-events-none absolute top-1/2 left-2.5 size-4 -translate-y-1/2 text-muted-foreground" aria-hidden="true" />
                    <Input
                        v-model="search"
                        type="search"
                        :placeholder="status === 'drafted' ? 'Pokémon or team' : 'Search Pokémon'"
                        class="pl-8"
                        aria-label="Search Pokémon"
                    />
                </div>
                <select v-model="typeFilter" :class="selectClass" aria-label="Filter by type">
                    <option value="">All types</option>
                    <option v-for="type in types" :key="type" :value="type">{{ type }}</option>
                </select>
                <div class="flex items-center gap-1">
                    <Input v-model.number="minCost" type="number" min="0" placeholder="Min" class="h-9 w-20" aria-label="Minimum cost" />
                    <span class="text-muted-foreground" aria-hidden="true">–</span>
                    <Input v-model.number="maxCost" type="number" min="0" placeholder="Max" class="h-9 w-20" aria-label="Maximum cost" />
                </div>
                <label class="flex items-center gap-1.5 text-sm text-muted-foreground sm:ml-auto">
                    <ArrowDownWideNarrow class="size-4" aria-hidden="true" />
                    <span class="sr-only">Sort</span>
                    <select v-model="sortMode" :class="selectClass" class="normal-case">
                        <option value="cost-desc">Cost: high to low</option>
                        <option value="cost-asc">Cost: low to high</option>
                        <option value="name">Name</option>
                    </select>
                </label>
                <Button v-if="hasFilters" variant="ghost" size="sm" @click="clearFilters">Clear</Button>
            </div>

            <EmptyState v-if="filtered.length === 0" :icon="PawPrint" :title="hasFilters ? 'No Pokémon match those filters' : 'Nothing here yet'" />

            <section v-for="group in sections" :key="group.key" class="flex flex-col gap-2">
                <h3 v-if="group.label" class="flex items-baseline gap-2 font-display text-sm font-semibold">
                    {{ group.label }}
                    <span class="text-xs font-normal text-muted-foreground">{{ group.total }} Pokémon</span>
                </h3>
                <div class="grid grid-cols-2 gap-3 sm:grid-cols-3 md:grid-cols-4 lg:grid-cols-5 xl:grid-cols-6">
                    <Link
                        v-for="mon in group.mons"
                        :key="mon.id"
                        :href="route('pokedex.show', mon.pokedex_id)"
                        class="relative block rounded-xl transition-opacity outline-none hover:opacity-90 focus-visible:ring-2 focus-visible:ring-ring"
                        :class="mon.banned ? 'opacity-50 grayscale' : ''"
                    >
                        <PokemonCard :pokemon="mon" />
                        <span
                            v-if="mon.drafted_by_team_name"
                            class="absolute inset-x-2 bottom-8 truncate rounded-md bg-background/85 px-2 py-0.5 text-center text-[11px] font-medium shadow-sm backdrop-blur"
                            :title="`Drafted by ${mon.drafted_by_team_name}`"
                        >
                            {{ mon.drafted_by_team_name }}
                        </span>
                        <span
                            v-else-if="mon.banned"
                            class="absolute inset-x-2 bottom-8 flex items-center justify-center gap-1 rounded-md bg-background/85 px-2 py-0.5 text-[11px] font-medium shadow-sm backdrop-blur"
                        >
                            <Ban class="size-3" aria-hidden="true" /> Banned
                        </span>
                    </Link>
                </div>
            </section>

            <div v-if="visible.length < filtered.length" class="flex flex-col items-center gap-1">
                <Button variant="outline" @click="visibleCount += PAGE_SIZE">Show more</Button>
                <p class="text-xs text-muted-foreground">Showing {{ visible.length }} of {{ filtered.length }}</p>
            </div>
        </div>
    </LeagueDetailLayout>
</template>
