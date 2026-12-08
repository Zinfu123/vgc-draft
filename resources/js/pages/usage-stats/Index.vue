<script setup lang="ts">
import PageHeader from '@/components/PageHeader.vue';
import { Input } from '@/components/ui/input';
import AppLayout from '@/layouts/AppLayout.vue';
import { type BreadcrumbItem } from '@/types';
import { Head, Link, router } from '@inertiajs/vue3';
import { ChevronDown, ChevronUp, ChevronsUpDown, Search } from 'lucide-vue-next';
import { computed, ref } from 'vue';

interface StatRow {
    pokedex_id: number;
    name: string | null;
    nationaldex_id: number | null;
    sprite_url: string | null;
    draft_pick_count: number;
    draft_ban_count: number;
    match_bring_count: number;
    game_wins: number;
    game_losses: number;
    ko_count: number;
    pick_rate: number;
    ban_rate: number;
    bring_rate: number;
    game_win_rate: number | null;
}

interface Charts {
    top_pick_labels: string[];
    top_pick_values: number[];
    top_ban_labels: string[];
    top_ban_values: number[];
    top_bring_labels: string[];
    top_bring_values: number[];
    top_win_labels: string[];
    top_win_values: number[];
    top_ko_labels: string[];
    top_ko_values: number[];
}

interface RegulationOption {
    slug: string;
    name: string;
}

const props = defineProps<{
    filters: { regulation: string };
    regulations: RegulationOption[];
    meta: {
        total_picks: number;
        total_bans: number;
        total_bring_units: number;
        rebuilt_at: string | null;
    };
    rows: StatRow[];
    charts: Charts;
}>();

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Home', href: '/dashboard' },
    { title: 'Usage stats', href: '/usage-stats' },
];

// — Filters —
const regulationName = computed(() => props.regulations.find((r) => r.slug === props.filters.regulation)?.name ?? null);
const loadingRegulation = ref<string | null>(null);

function setRegulation(slug: string): void {
    if (slug === props.filters.regulation) {
        return;
    }
    loadingRegulation.value = slug;
    router.get(route('usage-stats.index'), slug ? { regulation: slug } : {}, {
        preserveScroll: true,
        preserveState: true,
        onFinish: () => (loadingRegulation.value = null),
    });
}

const search = ref('');

function showHref(pokedexId: number): string {
    return route(
        'usage-stats.show',
        props.filters.regulation ? { pokedex_id: pokedexId, regulation: props.filters.regulation } : { pokedex_id: pokedexId },
    );
}

// — Sorting —
type SortKey = keyof StatRow;
const sortKey = ref<SortKey>('draft_pick_count');
const sortDir = ref<'asc' | 'desc'>('desc');

function setSort(key: SortKey): void {
    if (sortKey.value === key) {
        sortDir.value = sortDir.value === 'desc' ? 'asc' : 'desc';
    } else {
        sortKey.value = key;
        sortDir.value = 'desc';
    }
}

const sortedRows = computed(() => {
    const q = search.value.trim().toLowerCase();
    const rows = q ? props.rows.filter((r) => (r.name ?? '').toLowerCase().includes(q)) : props.rows;

    return [...rows].sort((a, b) => {
        const av = a[sortKey.value] ?? -Infinity;
        const bv = b[sortKey.value] ?? -Infinity;
        if (av === bv) return 0;
        const cmp = av < bv ? -1 : 1;
        return sortDir.value === 'asc' ? cmp : -cmp;
    });
});

// — Charts —
function barWidth(values: number[], i: number): string {
    const v = values[i] ?? 0;
    const max = Math.max(...values, 0.0001);
    return `${Math.min(100, (v / max) * 100)}%`;
}

const charts = computed(() => [
    {
        title: 'Top pick rate',
        key: 'pick',
        labels: props.charts.top_pick_labels,
        values: props.charts.top_pick_values,
        unit: '%',
        color: 'bg-primary',
    },
    {
        title: 'Top ban rate',
        key: 'ban',
        labels: props.charts.top_ban_labels,
        values: props.charts.top_ban_values,
        unit: '%',
        color: 'bg-amber-500 dark:bg-amber-400',
    },
    {
        title: 'Top bring rate',
        key: 'bring',
        labels: props.charts.top_bring_labels,
        values: props.charts.top_bring_values,
        unit: '%',
        color: 'bg-emerald-600 dark:bg-emerald-500',
    },
    {
        title: 'Game win % (min 5 games)',
        key: 'win',
        labels: props.charts.top_win_labels,
        values: props.charts.top_win_values,
        unit: '%',
        color: 'bg-violet-600 dark:bg-violet-500',
    },
    {
        title: 'Most knockouts',
        key: 'ko',
        labels: props.charts.top_ko_labels,
        values: props.charts.top_ko_values,
        unit: '',
        color: 'bg-rose-500 dark:bg-rose-400',
    },
]);

// — Table columns —
const columns: { label: string; key: SortKey; format?: (r: StatRow) => string }[] = [
    { label: 'Pokémon', key: 'name' },
    { label: 'Picks', key: 'draft_pick_count' },
    { label: 'Pick %', key: 'pick_rate', format: (r) => (r.pick_rate * 100).toFixed(2) },
    { label: 'Bans', key: 'draft_ban_count' },
    { label: 'Ban %', key: 'ban_rate', format: (r) => (r.ban_rate * 100).toFixed(2) },
    { label: 'Bring', key: 'match_bring_count' },
    { label: 'Bring %', key: 'bring_rate', format: (r) => (r.bring_rate * 100).toFixed(2) },
    { label: 'W', key: 'game_wins' },
    { label: 'L', key: 'game_losses' },
    { label: 'Win %', key: 'game_win_rate', format: (r) => (r.game_win_rate !== null ? (r.game_win_rate * 100).toFixed(1) : '—') },
    { label: 'KOs', key: 'ko_count' },
];
</script>

<template>
    <AppLayout :breadcrumbs="breadcrumbs">
        <Head title="Usage stats" />

        <div class="mx-auto w-full max-w-7xl px-4 py-8 sm:px-6 lg:px-8">
            <!-- Header -->
            <PageHeader class="mb-6" eyebrow="Reference" title="Pokémon usage stats">
                Pick, ban, bring, and game performance
                <template v-if="regulationName">in leagues played on {{ regulationName }}.</template>
                <template v-else>across all league matches.</template>
                <span v-if="meta.rebuilt_at" class="block">Last rebuilt: {{ new Date(meta.rebuilt_at).toLocaleString() }}</span>
            </PageHeader>

            <!-- Filter bar -->
            <div class="mb-6 flex flex-col gap-3 rounded-xl border border-border bg-card p-3 sm:p-4 md:flex-row md:items-center">
                <div class="min-w-0 flex-1">
                    <p class="mb-1.5 text-xs font-medium tracking-wider text-muted-foreground uppercase">Regulation</p>
                    <div role="radiogroup" aria-label="Regulation" class="-mx-1 flex gap-1.5 overflow-x-auto px-1 pb-0.5">
                        <button
                            v-for="option in [{ slug: '', name: 'All leagues' }, ...regulations]"
                            :key="option.slug"
                            type="button"
                            role="radio"
                            :aria-checked="filters.regulation === option.slug"
                            class="shrink-0 rounded-full border px-3 py-1.5 text-sm font-medium whitespace-nowrap transition-colors"
                            :class="
                                filters.regulation === option.slug
                                    ? 'border-primary bg-primary text-primary-foreground'
                                    : 'border-border bg-background text-muted-foreground hover:text-foreground'
                            "
                            :disabled="loadingRegulation !== null"
                            @click="setRegulation(option.slug)"
                        >
                            {{ option.name }}
                        </button>
                    </div>
                </div>
                <div class="relative md:w-64">
                    <Search class="pointer-events-none absolute top-1/2 left-2.5 size-4 -translate-y-1/2 text-muted-foreground" />
                    <Input
                        v-model="search"
                        type="search"
                        placeholder="Find a Pokémon in the table"
                        class="pl-8"
                        aria-label="Find a Pokémon in the table"
                    />
                </div>
            </div>

            <!-- Summary cards -->
            <div class="mb-10 grid gap-4 sm:grid-cols-3">
                <div class="rounded-xl border border-border bg-card p-5">
                    <p class="text-xs font-medium tracking-wider text-muted-foreground uppercase">Total draft picks</p>
                    <p class="mt-1 text-3xl font-bold tabular-nums">{{ meta.total_picks.toLocaleString() }}</p>
                </div>
                <div class="rounded-xl border border-border bg-card p-5">
                    <p class="text-xs font-medium tracking-wider text-muted-foreground uppercase">Total bans</p>
                    <p class="mt-1 text-3xl font-bold tabular-nums">{{ meta.total_bans.toLocaleString() }}</p>
                </div>
                <div class="rounded-xl border border-border bg-card p-5">
                    <p class="text-xs font-medium tracking-wider text-muted-foreground uppercase">Bring appearances</p>
                    <p class="mt-1 text-3xl font-bold tabular-nums">{{ meta.total_bring_units.toLocaleString() }}</p>
                </div>
            </div>

            <!-- Charts: 2-col grid, KO chart full width if present -->
            <div class="mb-10 grid gap-6 sm:grid-cols-2">
                <div
                    v-for="chart in charts"
                    :key="chart.key"
                    class="rounded-xl border border-border bg-card p-5"
                    :class="{ 'sm:col-span-2': chart.key === 'ko' && charts[4].labels.length === 0 ? false : chart.key === 'ko' }"
                >
                    <h2 class="mb-4 text-sm font-semibold">{{ chart.title }}</h2>
                    <div v-if="chart.labels.length === 0" class="text-sm text-muted-foreground italic">No data yet</div>
                    <div v-else class="flex flex-col gap-2">
                        <div v-for="(label, i) in chart.labels" :key="i" class="flex items-center gap-2 text-sm">
                            <span class="w-28 shrink-0 truncate" :title="label">{{ label }}</span>
                            <div class="h-2 min-w-0 flex-1 rounded-full bg-muted">
                                <div class="h-2 rounded-full transition-all" :class="chart.color" :style="{ width: barWidth(chart.values, i) }" />
                            </div>
                            <span class="w-14 shrink-0 text-right text-xs text-muted-foreground tabular-nums">
                                {{ chart.values[i] }}{{ chart.unit }}
                            </span>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Table -->
            <div class="rounded-xl border border-border bg-card">
                <div class="border-b border-border px-5 py-4">
                    <h2 class="font-semibold">All Pokémon <span class="text-sm font-normal text-muted-foreground">(top 500 by picks)</span></h2>
                    <p class="mt-0.5 text-xs text-muted-foreground">Click any column header to sort.</p>
                </div>
                <div class="overflow-x-auto">
                    <table class="w-full text-left text-sm">
                        <thead class="border-b border-border">
                            <tr>
                                <th
                                    v-for="col in columns"
                                    :key="col.key"
                                    class="cursor-pointer px-3 py-2.5 text-xs font-medium whitespace-nowrap text-muted-foreground transition-colors select-none hover:text-foreground"
                                    @click="setSort(col.key)"
                                >
                                    <div class="flex items-center gap-1">
                                        {{ col.label }}
                                        <ChevronUp v-if="sortKey === col.key && sortDir === 'asc'" class="size-3" />
                                        <ChevronDown v-else-if="sortKey === col.key && sortDir === 'desc'" class="size-3" />
                                        <ChevronsUpDown v-else class="size-3 text-muted-foreground/50" />
                                    </div>
                                </th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-border">
                            <tr v-for="r in sortedRows" :key="r.pokedex_id" class="transition-colors hover:bg-muted/40">
                                <!-- Pokémon name + sprite -->
                                <td class="px-3 py-2">
                                    <div class="flex items-center gap-2">
                                        <img
                                            v-if="r.sprite_url"
                                            :src="r.sprite_url"
                                            :alt="r.name ?? ''"
                                            class="h-8 w-8 shrink-0 object-contain"
                                            loading="lazy"
                                        />
                                        <div v-else class="h-8 w-8 shrink-0" />
                                        <Link
                                            :href="showHref(r.pokedex_id)"
                                            class="font-medium whitespace-nowrap hover:text-primary hover:underline"
                                            >{{ r.name ?? '—' }}</Link
                                        >
                                    </div>
                                </td>
                                <!-- Picks -->
                                <td class="px-3 py-2 tabular-nums">{{ r.draft_pick_count }}</td>
                                <!-- Pick % -->
                                <td class="px-3 py-2 text-muted-foreground tabular-nums">{{ (r.pick_rate * 100).toFixed(2) }}</td>
                                <!-- Bans -->
                                <td class="px-3 py-2 tabular-nums">{{ r.draft_ban_count }}</td>
                                <!-- Ban % -->
                                <td class="px-3 py-2 text-muted-foreground tabular-nums">{{ (r.ban_rate * 100).toFixed(2) }}</td>
                                <!-- Bring -->
                                <td class="px-3 py-2 tabular-nums">{{ r.match_bring_count }}</td>
                                <!-- Bring % -->
                                <td class="px-3 py-2 text-muted-foreground tabular-nums">{{ (r.bring_rate * 100).toFixed(2) }}</td>
                                <!-- W -->
                                <td class="px-3 py-2 text-green-700 tabular-nums dark:text-green-400">{{ r.game_wins }}</td>
                                <!-- L -->
                                <td class="px-3 py-2 text-destructive tabular-nums">{{ r.game_losses }}</td>
                                <!-- Win % -->
                                <td class="px-3 py-2 font-medium tabular-nums">
                                    {{ r.game_win_rate !== null ? (r.game_win_rate * 100).toFixed(1) + '%' : '—' }}
                                </td>
                                <!-- KOs -->
                                <td class="px-3 py-2 tabular-nums">
                                    <span v-if="r.ko_count > 0" class="font-medium text-rose-600 dark:text-rose-400">{{ r.ko_count }}</span>
                                    <span v-else class="text-muted-foreground">0</span>
                                </td>
                            </tr>
                            <tr v-if="sortedRows.length === 0">
                                <td :colspan="columns.length" class="px-3 py-8 text-center text-sm text-muted-foreground">
                                    No data yet. Run the usage stats rebuild to populate.
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </AppLayout>
</template>
