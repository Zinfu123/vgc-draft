<script setup lang="ts">
import PageHeader from '@/components/PageHeader.vue';
import { Input } from '@/components/ui/input';
import AppLayout from '@/layouts/AppLayout.vue';
import { type BreadcrumbItem } from '@/types';
import { Head, Link } from '@inertiajs/vue3';
import { ChevronDown, Crown } from 'lucide-vue-next';
import { computed, ref } from 'vue';

interface CoachRow {
    user_id: number;
    name: string;
    avatar_url: string | null;
    seasons: number;
    titles: number;
    set_wins: number;
    set_losses: number;
    game_wins: number;
    game_losses: number;
    kills: number;
    faints: number;
    set_win_rate: number | null;
    game_win_rate: number | null;
}

const props = defineProps<{ coaches: CoachRow[] }>();

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Home', href: '/dashboard' },
    { title: 'Coach records', href: '/coaches' },
];

type SortKey = 'set_wins' | 'set_win_rate' | 'game_win_rate' | 'titles' | 'seasons' | 'kills' | 'differential';
const sortKey = ref<SortKey>('titles');
const search = ref('');

const columns: { key: SortKey; label: string; title: string }[] = [
    { key: 'seasons', label: 'Seasons', title: 'Leagues played' },
    { key: 'titles', label: 'Titles', title: 'League championships' },
    { key: 'set_wins', label: 'Sets', title: 'Set record (W–L)' },
    { key: 'set_win_rate', label: 'Set %', title: 'Set win rate' },
    { key: 'game_win_rate', label: 'Game %', title: 'Game win rate' },
    { key: 'kills', label: 'KOs', title: 'Knockouts from replays' },
    { key: 'differential', label: '+/-', title: 'Knockouts minus faints' },
];

function sortValue(row: CoachRow, key: SortKey): number {
    if (key === 'differential') {
        return row.kills - row.faints;
    }

    return row[key] ?? -1;
}

function compareRows(a: CoachRow, b: CoachRow): number {
    const bySelected = sortValue(b, sortKey.value) - sortValue(a, sortKey.value);

    return bySelected || b.set_wins - a.set_wins || sortValue(b, 'set_win_rate') - sortValue(a, 'set_win_rate');
}

const rows = computed(() => {
    const term = search.value.trim().toLowerCase();

    return props.coaches
        .filter((row) => !term || row.name.toLowerCase().includes(term))
        .slice()
        .sort(compareRows);
});

function pct(value: number | null): string {
    return value === null ? '—' : `${value}%`;
}
</script>

<template>
    <AppLayout :breadcrumbs="breadcrumbs">
        <Head title="Coach records" />

        <div class="mx-auto w-full max-w-6xl px-4 py-8 sm:px-6 lg:px-8">
            <PageHeader class="mb-6" eyebrow="Reference" title="Coach records">
                Career records across every league on the site: regular-season sets and games, titles, and knockouts from submitted replays.
            </PageHeader>

            <Input v-model="search" type="search" placeholder="Search coaches" aria-label="Search coaches" class="mb-4 max-w-xs" />

            <p v-if="rows.length === 0" class="text-sm text-muted-foreground">No coaches yet.</p>
            <div v-else class="-mx-4 overflow-x-auto sm:mx-0 sm:rounded-xl sm:border">
                <table class="w-full min-w-[40rem] text-sm tabular-nums">
                    <thead class="bg-muted/50 text-xs text-muted-foreground">
                        <tr>
                            <th scope="col" class="w-10 px-3 py-2 text-left font-medium">#</th>
                            <th scope="col" class="px-2 py-2 text-left font-medium">Coach</th>
                            <th v-for="col in columns" :key="col.key" scope="col" class="px-2 py-2 text-right font-medium" :title="col.title">
                                <button
                                    type="button"
                                    class="inline-flex items-center gap-0.5 hover:text-foreground"
                                    :class="sortKey === col.key ? 'text-foreground' : ''"
                                    :aria-pressed="sortKey === col.key"
                                    @click="sortKey = col.key"
                                >
                                    {{ col.label }}
                                    <ChevronDown v-if="sortKey === col.key" class="size-3" />
                                </button>
                            </th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="(row, i) in rows" :key="row.user_id" class="border-t">
                            <td class="px-3 py-2 text-muted-foreground">{{ i + 1 }}</td>
                            <td class="px-2 py-2">
                                <Link :href="route('coaches.show', row.user_id)" class="flex items-center gap-2 font-medium hover:underline">
                                    <img v-if="row.avatar_url" :src="row.avatar_url" alt="" class="size-7 rounded-full object-cover" loading="lazy" />
                                    <span v-else class="flex size-7 items-center justify-center rounded-full bg-muted text-xs font-semibold">{{
                                        row.name.slice(0, 1).toUpperCase()
                                    }}</span>
                                    <span class="truncate">{{ row.name }}</span>
                                </Link>
                            </td>
                            <td class="px-2 py-2 text-right">{{ row.seasons }}</td>
                            <td class="px-2 py-2 text-right">
                                <span v-if="row.titles" class="inline-flex items-center gap-0.5 font-semibold text-amber-600 dark:text-amber-400"
                                    ><Crown class="size-3.5" /> {{ row.titles }}</span
                                >
                                <span v-else class="text-muted-foreground">0</span>
                            </td>
                            <td class="px-2 py-2 text-right font-semibold">{{ row.set_wins }}–{{ row.set_losses }}</td>
                            <td class="px-2 py-2 text-right">{{ pct(row.set_win_rate) }}</td>
                            <td class="px-2 py-2 text-right">{{ pct(row.game_win_rate) }}</td>
                            <td class="px-2 py-2 text-right">{{ row.kills }}</td>
                            <td
                                class="px-2 py-2 text-right"
                                :class="
                                    row.kills - row.faints > 0
                                        ? 'text-emerald-600 dark:text-emerald-400'
                                        : row.kills - row.faints < 0
                                          ? 'text-red-600 dark:text-red-400'
                                          : ''
                                "
                            >
                                {{ row.kills - row.faints > 0 ? '+' : '' }}{{ row.kills - row.faints }}
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>
    </AppLayout>
</template>
