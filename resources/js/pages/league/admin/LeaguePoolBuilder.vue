<script setup lang="ts">
import type { LeagueDetailSection } from '@/components/league/LeagueDetailLayout.vue';
import LeagueDetailLayout from '@/components/league/LeagueDetailLayout.vue';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Textarea } from '@/components/ui/textarea';
import { Head, router, usePage } from '@inertiajs/vue3';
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
    name: string;
    coach: string;
    user_id: number;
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

interface CatalogEntry {
    id: number;
    name: string;
    nationaldex_id: number;
    sprite_url: string | null;
    type1: string | null;
    type2: string | null;
    bst: number | null;
    generation: number | null;
    legal: boolean;
}

interface PoolEntry {
    pokedex_id: number;
    league_pokemon_id: number;
    cost: number;
    locked: boolean;
    locked_reason: string | null;
}

interface TemplateOption {
    id: number;
    name: string;
    rows_count: number;
    game: string | null;
}

interface LeagueOption {
    id: number;
    name: string;
    pool_count: number;
}

interface RegulationOption {
    id: number;
    slug: string;
    name: string;
    has_data: boolean;
}

interface SourceRow {
    pokedex_id: number;
    cost: number;
}

interface PasteMatch {
    line: number;
    input: string;
    pokedex_id: number;
    name: string;
    cost: number;
}

interface PasteMiss {
    line: number;
    input: string;
    reason: string;
}

type ViewFilter = 'all' | 'in_pool' | 'not_in_pool' | 'not_legal' | 'changed';
type SortKey = 'dex' | 'name' | 'cost' | 'bst';

const props = defineProps<{
    league: League;
    section: LeagueDetailSection;
    teams: Team[];
    draft: Draft | null;
    adminFlag: boolean | number;
    matchConfig: MatchConfig | null;
    catalog: CatalogEntry[];
    pool: PoolEntry[];
    editable: boolean;
    gameName: string | null;
    draftPoints: number | null;
    minimumDrafts: number | null;
    templates: TemplateOption[];
    copyableLeagues: LeagueOption[];
    regulations: RegulationOption[];
    regulation: string;
    regulationHasData: boolean;
    leagueRegulation: string | null;
}>();

const PAGE_SIZE = 100;
const TYPES = [
    'Bug',
    'Dark',
    'Dragon',
    'Electric',
    'Fairy',
    'Fighting',
    'Fire',
    'Flying',
    'Ghost',
    'Grass',
    'Ground',
    'Ice',
    'Normal',
    'Poison',
    'Psychic',
    'Rock',
    'Steel',
    'Water',
];
const selectClass =
    'h-9 rounded-md border border-input bg-background px-3 text-sm text-foreground focus:outline-none focus:ring-2 focus:ring-ring dark:bg-background';

const page = usePage();
const flashSuccess = computed(() => (page.props.flash as { success?: string } | undefined)?.success);
const saveError = computed(() => (page.props.errors as Record<string, string | undefined>)?.rows);

const savedCosts = computed<Map<number, number>>(() => new Map(props.pool.map((p) => [p.pokedex_id, p.cost])));
const lockedById = computed<Map<number, string>>(
    () => new Map(props.pool.filter((p) => p.locked).map((p) => [p.pokedex_id, p.locked_reason ?? 'Locked'])),
);
const catalogById = computed<Map<number, CatalogEntry>>(() => new Map(props.catalog.map((c) => [c.id, c])));

/** Working copy of the pool: pokedex id => cost. A Pokémon not in the map is not in the pool. */
const workingCosts = ref<Map<number, number>>(new Map());

function resetWorkingCopy(): void {
    workingCosts.value = new Map(savedCosts.value);
}

watch(() => props.pool, resetWorkingCopy, { immediate: true });

function setCost(pokedexId: number, cost: number | null): void {
    const next = new Map(workingCosts.value);
    if (cost === null) {
        if (lockedById.value.has(pokedexId)) {
            return;
        }
        next.delete(pokedexId);
    } else {
        next.set(pokedexId, Math.max(0, Math.round(cost)));
    }
    workingCosts.value = next;
}

function onCostInput(pokedexId: number, raw: string | number): void {
    const text = String(raw).trim();
    setCost(pokedexId, text === '' ? null : Number(text));
}

function isChanged(pokedexId: number): boolean {
    return workingCosts.value.get(pokedexId) !== savedCosts.value.get(pokedexId);
}

const changeSummary = computed(() => {
    let added = 0;
    let updated = 0;
    let removed = 0;
    for (const [id, cost] of workingCosts.value) {
        const saved = savedCosts.value.get(id);
        if (saved === undefined) {
            added++;
        } else if (saved !== cost) {
            updated++;
        }
    }
    for (const id of savedCosts.value.keys()) {
        if (!workingCosts.value.has(id)) {
            removed++;
        }
    }

    return { added, updated, removed, total: added + updated + removed };
});

const costBuckets = computed(() => {
    const counts = new Map<number, number>();
    for (const cost of workingCosts.value.values()) {
        counts.set(cost, (counts.get(cost) ?? 0) + 1);
    }

    return [...counts.entries()].sort((a, b) => b[0] - a[0]).map(([cost, count]) => ({ cost, count }));
});

const averageCost = computed(() => {
    if (workingCosts.value.size === 0) {
        return null;
    }
    let sum = 0;
    for (const cost of workingCosts.value.values()) {
        sum += cost;
    }

    return sum / workingCosts.value.size;
});

const budgetPerPick = computed(() => {
    if (!props.draftPoints || !props.minimumDrafts) {
        return null;
    }

    return props.draftPoints / props.minimumDrafts;
});

const search = ref('');
const typeFilter = ref('');
const generationFilter = ref<number | ''>('');
const costFilter = ref<number | ''>('');
const viewFilter = ref<ViewFilter>('all');
const sortKey = ref<SortKey>('dex');
const visibleCount = ref(PAGE_SIZE);

const generationOptions = computed(() =>
    [...new Set(props.catalog.map((c) => c.generation).filter((g): g is number => g !== null))].sort((a, b) => a - b),
);

function normalize(value: string): string {
    return value.toLowerCase().replace(/[^a-z0-9]/g, '');
}

const filteredRows = computed<CatalogEntry[]>(() => {
    const needle = normalize(search.value);
    const rows = props.catalog.filter((c) => {
        const cost = workingCosts.value.get(c.id);
        if (needle && !normalize(c.name).includes(needle)) {
            return false;
        }
        if (typeFilter.value && c.type1 !== typeFilter.value && c.type2 !== typeFilter.value) {
            return false;
        }
        if (generationFilter.value !== '' && c.generation !== generationFilter.value) {
            return false;
        }
        if (costFilter.value !== '' && cost !== costFilter.value) {
            return false;
        }
        if (viewFilter.value === 'in_pool' && cost === undefined) {
            return false;
        }
        if (viewFilter.value === 'not_in_pool' && cost !== undefined) {
            return false;
        }
        if (viewFilter.value === 'not_legal' && c.legal) {
            return false;
        }
        if (viewFilter.value === 'changed' && !isChanged(c.id)) {
            return false;
        }

        return true;
    });

    const byName = (a: CatalogEntry, b: CatalogEntry) => a.name.localeCompare(b.name);
    if (sortKey.value === 'name') {
        rows.sort(byName);
    } else if (sortKey.value === 'cost') {
        rows.sort((a, b) => (workingCosts.value.get(b.id) ?? -1) - (workingCosts.value.get(a.id) ?? -1) || byName(a, b));
    } else if (sortKey.value === 'bst') {
        rows.sort((a, b) => (b.bst ?? 0) - (a.bst ?? 0) || byName(a, b));
    }

    return rows;
});

const visibleRows = computed(() => filteredRows.value.slice(0, visibleCount.value));

watch([search, typeFilter, generationFilter, costFilter, viewFilter, sortKey], () => {
    visibleCount.value = PAGE_SIZE;
});

function filterByCost(cost: number): void {
    costFilter.value = costFilter.value === cost ? '' : cost;
}

const selected = ref<Set<number>>(new Set());
const bulkCost = ref<number | ''>('');

function toggleSelected(pokedexId: number): void {
    const next = new Set(selected.value);
    if (next.has(pokedexId)) {
        next.delete(pokedexId);
    } else {
        next.add(pokedexId);
    }
    selected.value = next;
}

const allFilteredSelected = computed(() => filteredRows.value.length > 0 && filteredRows.value.every((c) => selected.value.has(c.id)));

function toggleSelectAllFiltered(): void {
    if (allFilteredSelected.value) {
        selected.value = new Set();

        return;
    }
    selected.value = new Set(filteredRows.value.map((c) => c.id));
}

function applyBulkCost(): void {
    if (bulkCost.value === '') {
        return;
    }
    const next = new Map(workingCosts.value);
    for (const id of selected.value) {
        next.set(id, Math.max(0, Math.round(Number(bulkCost.value))));
    }
    workingCosts.value = next;
    selected.value = new Set();
}

function removeSelected(): void {
    const next = new Map(workingCosts.value);
    for (const id of selected.value) {
        if (!lockedById.value.has(id)) {
            next.delete(id);
        }
    }
    workingCosts.value = next;
    selected.value = new Set();
}

function mergeRows(rows: SourceRow[], replace: boolean): number {
    const next = replace ? new Map<number, number>() : new Map(workingCosts.value);
    if (replace) {
        for (const id of lockedById.value.keys()) {
            const keep = workingCosts.value.get(id);
            if (keep !== undefined) {
                next.set(id, keep);
            }
        }
    }
    for (const row of rows) {
        next.set(row.pokedex_id, row.cost);
    }
    workingCosts.value = next;

    return rows.length;
}

function xsrfToken(): string {
    const m = document.cookie.match(/(?:^|; )XSRF-TOKEN=([^;]*)/);

    return m ? decodeURIComponent(m[1]) : '';
}

async function requestJson<T>(url: string, init: RequestInit = {}): Promise<T> {
    const res = await fetch(url, {
        credentials: 'same-origin',
        ...init,
        headers: {
            Accept: 'application/json',
            'Content-Type': 'application/json',
            'X-Requested-With': 'XMLHttpRequest',
            'X-XSRF-TOKEN': xsrfToken(),
        },
    });
    const body = await res.json().catch(() => ({}));
    if (!res.ok) {
        const errors = (body as { errors?: Record<string, string[]> }).errors;
        const first = errors ? Object.values(errors)[0]?.[0] : undefined;
        throw new Error(first ?? (body as { message?: string }).message ?? 'Something went wrong. Try again.');
    }

    return body as T;
}

const startSource = ref('');
const startReplace = ref(true);
const startLoading = ref(false);
const startMessage = ref<string | null>(null);
const startError = ref<string | null>(null);

async function loadStartSource(): Promise<void> {
    if (!startSource.value) {
        return;
    }
    const [kind, rawId] = startSource.value.split(':');
    const id = Number(rawId);
    const url =
        kind === 'template'
            ? route('leagues.admin.pool-builder.template-source', { league: props.league.id, template: id })
            : route('leagues.admin.pool-builder.league-source', { league: props.league.id, source: id });

    startLoading.value = true;
    startError.value = null;
    startMessage.value = null;
    try {
        const { rows } = await requestJson<{ rows: SourceRow[] }>(url);
        const count = mergeRows(rows, startReplace.value);
        startMessage.value = `Loaded ${count} Pokémon. Review the grid, then save.`;
    } catch (e) {
        startError.value = (e as Error).message;
    } finally {
        startLoading.value = false;
    }
}

function clearPool(): void {
    mergeRows([], true);
}

const pasteOpen = ref(false);
const pasteText = ref('');
const pasteReplace = ref(false);
const pasteChecking = ref(false);
const pasteError = ref<string | null>(null);
const pasteResult = ref<{ matched: PasteMatch[]; unmatched: PasteMiss[]; skipped_blank: number } | null>(null);

async function onPasteFile(event: Event): Promise<void> {
    const file = (event.target as HTMLInputElement).files?.[0];
    if (!file) {
        return;
    }
    pasteText.value = await file.text();
    pasteResult.value = null;
    await checkPaste();
}

function openPaste(): void {
    pasteOpen.value = true;
    pasteResult.value = null;
    pasteError.value = null;
}

async function checkPaste(): Promise<void> {
    pasteChecking.value = true;
    pasteError.value = null;
    pasteResult.value = null;
    try {
        pasteResult.value = await requestJson(route('leagues.admin.pool-builder.parse', { league: props.league.id }), {
            method: 'POST',
            body: JSON.stringify({ text: pasteText.value }),
        });
    } catch (e) {
        pasteError.value = (e as Error).message;
    } finally {
        pasteChecking.value = false;
    }
}

function applyPaste(): void {
    if (!pasteResult.value) {
        return;
    }
    mergeRows(
        pasteResult.value.matched.map((m) => ({ pokedex_id: m.pokedex_id, cost: m.cost })),
        pasteReplace.value,
    );
    pasteOpen.value = false;
    pasteText.value = '';
    pasteResult.value = null;
    viewFilter.value = 'changed';
}

const saving = ref(false);

function savePool(): void {
    const rows = [...workingCosts.value.entries()].map(([pokedex_id, cost]) => ({ pokedex_id, cost }));
    router.put(
        route('leagues.admin.pool-builder.save', { league: props.league.id }),
        { rows },
        {
            preserveScroll: true,
            onStart: () => {
                saving.value = true;
            },
            onSuccess: () => {
                if (viewFilter.value === 'changed') {
                    viewFilter.value = 'all';
                }
            },
            onFinish: () => {
                saving.value = false;
            },
        },
    );
}

function csvCell(value: string | number | null | undefined): string {
    const text = value === null || value === undefined ? '' : String(value);

    return /[",\n]/.test(text) ? `"${text.replace(/"/g, '""')}"` : text;
}

function downloadCsv(lines: string[], suffix: string): void {
    const blob = new Blob(['\uFEFF' + lines.join('\n')], { type: 'text/csv;charset=utf-8' });
    const link = document.createElement('a');
    link.href = URL.createObjectURL(blob);
    link.download = `${props.league.name.replace(/[^a-z0-9]+/gi, '-').toLowerCase()}-${suffix}.csv`;
    link.click();
    URL.revokeObjectURL(link.href);
}

const ALL_REGULATIONS = 'all';
const selectedRegulation = ref(props.regulation);
const regulationLoading = ref(false);
const showingAllPokemon = computed(() => props.regulation === ALL_REGULATIONS || !props.regulationHasData);
const viewingOtherRegulation = computed(() => !!props.leagueRegulation && props.regulation !== props.leagueRegulation);
const leagueRegulationName = computed(() => props.regulations.find((r) => r.slug === props.leagueRegulation)?.name ?? null);
const notLegalCount = computed(() => props.catalog.filter((c) => !c.legal).length);

watch(
    () => props.regulation,
    (value) => {
        selectedRegulation.value = value;
    },
);

watch(notLegalCount, (count) => {
    if (count === 0 && viewFilter.value === 'not_legal') {
        viewFilter.value = 'all';
    }
});

function changeRegulation(): void {
    router.get(
        route('leagues.admin.pool-builder', { league: props.league.id }),
        selectedRegulation.value === props.leagueRegulation ? {} : { regulation: selectedRegulation.value },
        {
            preserveState: true,
            preserveScroll: true,
            replace: true,
            only: ['catalog', 'gameName', 'regulation', 'regulationHasData'],
            onStart: () => {
                regulationLoading.value = true;
            },
            onFinish: () => {
                regulationLoading.value = false;
            },
        },
    );
}

function downloadTemplate(): void {
    const lines = ['name,cost,type1,type2,bst,generation'];
    for (const c of props.catalog) {
        const type2 = c.type2 && c.type2 !== '-' ? c.type2 : '';
        lines.push([c.name, workingCosts.value.get(c.id) ?? '', c.type1, type2, c.bst, c.generation].map(csvCell).join(','));
    }
    downloadCsv(lines, `pool-template-${showingAllPokemon.value ? 'all-pokemon' : props.regulation}`);
}

function exportCsv(): void {
    const lines = ['name,cost'];
    const entries = [...workingCosts.value.entries()]
        .map(([id, cost]) => ({ name: catalogById.value.get(id)?.name ?? String(id), cost }))
        .sort((a, b) => b.cost - a.cost || a.name.localeCompare(b.name));
    for (const e of entries) {
        lines.push(`${csvCell(e.name)},${e.cost}`);
    }
    downloadCsv(lines, 'pool');
}

function formatTypes(c: CatalogEntry): string {
    return [c.type1, c.type2].filter((t) => t && t !== '-').join(' / ');
}

function displayName(name: string): string {
    return name
        .split('-')
        .map((part) => (part ? part[0].toUpperCase() + part.slice(1) : part))
        .join('-');
}
</script>

<template>
    <LeagueDetailLayout :league="league" section="commissioner" :teams="teams" :draft="draft" :adminFlag="adminFlag" :matchConfig="matchConfig">
        <Head :title="`Pool Builder · ${league.name}`" />

        <div class="flex flex-col gap-6 pb-24">
            <div class="border-b border-border pb-3">
                <h2 class="text-xl font-semibold">Pool Builder</h2>
                <p class="mt-0.5 text-sm text-muted-foreground">
                    {{ showingAllPokemon ? 'Every Pokémon is listed below.' : `Every Pokémon legal in ${gameName} is listed below.` }} Type a cost to
                    add a Pokémon to the pool, or clear the cost to take it out. Nothing changes until you save.
                </p>
            </div>

            <section class="flex flex-col gap-2 rounded-md border border-border p-4">
                <div class="flex flex-wrap items-center gap-3">
                    <label for="pool-builder-regulation" class="font-semibold">Regulation</label>
                    <select
                        id="pool-builder-regulation"
                        v-model="selectedRegulation"
                        :class="selectClass"
                        :disabled="regulationLoading"
                        @change="changeRegulation"
                    >
                        <option v-for="r in regulations" :key="r.slug" :value="r.slug" :disabled="!r.has_data && r.slug !== regulation">
                            {{ r.name }}{{ r.slug === leagueRegulation ? ' (this league)' : '' }}{{ r.has_data ? '' : ' (no Pokémon data)' }}
                        </option>
                        <option :value="ALL_REGULATIONS">All Pokémon (no regulation filter)</option>
                    </select>
                    <span v-if="regulationLoading" class="text-sm text-muted-foreground">Loading…</span>
                    <span v-else class="text-sm text-muted-foreground">{{ catalog.length }} Pokémon</span>
                </div>
                <p v-if="regulation !== ALL_REGULATIONS && !regulationHasData" class="text-sm text-amber-600 dark:text-amber-400" role="status">
                    The legal Pokémon for {{ gameName ?? 'this regulation' }} aren't loaded yet, so every Pokémon is shown. Pick another regulation to
                    filter the list.
                </p>
                <p v-else-if="viewingOtherRegulation && regulation !== ALL_REGULATIONS" class="text-sm text-muted-foreground" role="status">
                    This league plays {{ leagueRegulationName ?? 'a different regulation' }}. Pool Pokémon that aren't legal in {{ gameName }} are
                    still listed and marked.
                </p>
                <p v-else-if="regulation !== ALL_REGULATIONS" class="text-sm text-muted-foreground">
                    Only Pokémon legal in {{ gameName }} are listed. Pool Pokémon outside it are still listed and marked.
                </p>
            </section>
            <div v-if="!editable" class="rounded-md border border-amber-500/40 bg-amber-500/10 px-3 py-2 text-sm" role="status">
                The draft has started, so the pool is read-only now.
            </div>
            <div v-if="flashSuccess" class="rounded-md border border-border bg-muted/40 px-3 py-2 text-sm" role="status">{{ flashSuccess }}</div>
            <div v-if="saveError" class="rounded-md border border-destructive/40 bg-destructive/10 px-3 py-2 text-sm text-destructive" role="alert">
                {{ saveError }}
            </div>

            <section v-if="editable" class="flex flex-col gap-3 rounded-md border border-border p-4">
                <h3 class="font-semibold">Start from</h3>
                <div class="flex flex-wrap items-end gap-3">
                    <select v-model="startSource" :class="selectClass" aria-label="Pool to start from">
                        <option value="">Choose a template or past league…</option>
                        <optgroup v-if="templates.length" label="Templates">
                            <option v-for="t in templates" :key="`t${t.id}`" :value="`template:${t.id}`">
                                {{ t.name }} ({{ t.rows_count }}{{ t.game ? `, ${t.game}` : '' }})
                            </option>
                        </optgroup>
                        <optgroup v-if="copyableLeagues.length" label="Your other leagues">
                            <option v-for="l in copyableLeagues" :key="`l${l.id}`" :value="`league:${l.id}`">
                                {{ l.name }} ({{ l.pool_count }})
                            </option>
                        </optgroup>
                    </select>
                    <label class="flex items-center gap-2 text-sm">
                        <input v-model="startReplace" type="checkbox" class="size-4" />
                        Replace what's in the grid
                    </label>
                    <Button type="button" variant="outline" :disabled="!startSource || startLoading" @click="loadStartSource">
                        {{ startLoading ? 'Loading…' : 'Load' }}
                    </Button>
                    <Button type="button" variant="outline" @click="downloadTemplate">Download spreadsheet template</Button>
                    <Button type="button" variant="outline" @click="openPaste">Import spreadsheet</Button>
                    <Button type="button" variant="outline" :disabled="workingCosts.size === 0" @click="exportCsv">Export CSV</Button>
                    <Button type="button" variant="ghost" class="text-destructive" :disabled="workingCosts.size === 0" @click="clearPool">
                        Clear pool
                    </Button>
                </div>
                <p class="text-xs text-muted-foreground">
                    The template lists every Pokémon {{ showingAllPokemon ? '' : `legal in ${gameName} ` }}with a cost column. Fill in costs in Excel
                    or Google Sheets, leave a cost blank to keep that Pokémon out, then import the file.
                </p>
                <p v-if="startMessage" class="text-sm text-muted-foreground">{{ startMessage }}</p>
                <p v-if="startError" class="text-sm text-destructive">{{ startError }}</p>
            </section>

            <section class="flex flex-col gap-2">
                <div class="flex flex-wrap items-baseline gap-x-4 gap-y-1 text-sm">
                    <span
                        ><strong>{{ workingCosts.size }}</strong> Pokémon in pool</span
                    >
                    <span v-if="averageCost !== null" class="text-muted-foreground">Average cost {{ averageCost.toFixed(1) }}</span>
                    <span v-if="budgetPerPick !== null" class="text-muted-foreground">
                        Budget {{ draftPoints }} points over {{ minimumDrafts }} picks ≈ {{ budgetPerPick.toFixed(1) }} per pick
                    </span>
                </div>
                <div v-if="costBuckets.length" class="flex flex-wrap gap-1.5" aria-label="Pokémon per cost">
                    <button
                        v-for="b in costBuckets"
                        :key="b.cost"
                        type="button"
                        :class="[
                            'rounded-full border px-2.5 py-0.5 text-xs transition-colors',
                            costFilter === b.cost ? 'border-primary bg-primary text-primary-foreground' : 'border-border hover:bg-muted/60',
                        ]"
                        @click="filterByCost(b.cost)"
                    >
                        {{ b.cost }} pts · {{ b.count }}
                    </button>
                </div>
            </section>

            <section class="flex flex-wrap items-center gap-2">
                <Input v-model="search" type="search" placeholder="Search Pokémon" class="w-48" aria-label="Search Pokémon" />
                <select v-model="typeFilter" :class="selectClass" aria-label="Type">
                    <option value="">All types</option>
                    <option v-for="t in TYPES" :key="t" :value="t">{{ t }}</option>
                </select>
                <select v-model="generationFilter" :class="selectClass" aria-label="Generation">
                    <option value="">All gens</option>
                    <option v-for="g in generationOptions" :key="g" :value="g">Gen {{ g }}</option>
                </select>
                <select v-model="viewFilter" :class="selectClass" aria-label="Show">
                    <option value="all">All Pokémon</option>
                    <option value="in_pool">In pool</option>
                    <option value="not_in_pool">Not in pool</option>
                    <option v-if="notLegalCount > 0" value="not_legal">Not legal in {{ gameName }} ({{ notLegalCount }})</option>
                    <option value="changed">Unsaved changes</option>
                </select>
                <select v-model="sortKey" :class="selectClass" aria-label="Sort by">
                    <option value="dex">Dex order</option>
                    <option value="name">Name</option>
                    <option value="cost">Cost (high first)</option>
                    <option value="bst">Base stats (high first)</option>
                </select>
                <span class="text-sm text-muted-foreground">{{ filteredRows.length }} shown</span>
            </section>

            <section
                v-if="editable && selected.size > 0"
                class="flex flex-wrap items-center gap-2 rounded-md border border-primary/40 bg-primary/5 px-3 py-2 text-sm"
            >
                <span class="font-medium">{{ selected.size }} selected</span>
                <Input v-model.number="bulkCost" type="number" min="0" placeholder="Cost" class="w-24" aria-label="Cost for selected" />
                <Button type="button" size="sm" :disabled="bulkCost === ''" @click="applyBulkCost">Set cost</Button>
                <Button type="button" size="sm" variant="outline" @click="removeSelected">Remove from pool</Button>
                <Button type="button" size="sm" variant="ghost" @click="selected = new Set()">Clear selection</Button>
            </section>

            <div class="overflow-x-auto rounded-md border border-border">
                <table class="w-full min-w-[40rem] text-left text-sm">
                    <thead class="bg-muted/50">
                        <tr>
                            <th class="w-10 p-2">
                                <input
                                    v-if="editable"
                                    type="checkbox"
                                    class="size-4"
                                    :checked="allFilteredSelected"
                                    aria-label="Select all shown"
                                    @change="toggleSelectAllFiltered"
                                />
                            </th>
                            <th class="p-2">Pokémon</th>
                            <th class="p-2">Types</th>
                            <th class="p-2">BST</th>
                            <th class="p-2">Gen</th>
                            <th class="p-2">Cost</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr
                            v-for="row in visibleRows"
                            :key="row.id"
                            :class="[
                                'border-t border-border',
                                isChanged(row.id) ? 'bg-amber-500/10' : workingCosts.has(row.id) ? '' : 'text-muted-foreground',
                            ]"
                        >
                            <td class="p-2">
                                <input
                                    v-if="editable"
                                    type="checkbox"
                                    class="size-4"
                                    :checked="selected.has(row.id)"
                                    :aria-label="`Select ${row.name}`"
                                    @change="toggleSelected(row.id)"
                                />
                            </td>
                            <td class="p-2">
                                <div class="flex items-center gap-2">
                                    <img v-if="row.sprite_url" :src="row.sprite_url" :alt="row.name" class="size-8 shrink-0" loading="lazy" />
                                    <span>{{ displayName(row.name) }}</span>
                                    <span v-if="!row.legal" class="rounded bg-muted px-1.5 py-0.5 text-xs">Not in {{ gameName }}</span>
                                    <span v-if="lockedById.has(row.id)" class="rounded bg-muted px-1.5 py-0.5 text-xs">{{
                                        lockedById.get(row.id)
                                    }}</span>
                                </div>
                            </td>
                            <td class="p-2">{{ formatTypes(row) }}</td>
                            <td class="p-2 tabular-nums">{{ row.bst ?? '–' }}</td>
                            <td class="p-2 tabular-nums">{{ row.generation ?? '–' }}</td>
                            <td class="p-2">
                                <Input
                                    :model-value="workingCosts.get(row.id) ?? ''"
                                    type="number"
                                    min="0"
                                    placeholder="—"
                                    class="h-8 w-20"
                                    :disabled="!editable"
                                    :aria-label="`Cost for ${row.name}`"
                                    @update:model-value="(v) => onCostInput(row.id, v)"
                                />
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
            <div class="flex justify-center">
                <Button v-if="visibleRows.length < filteredRows.length" type="button" variant="outline" @click="visibleCount += PAGE_SIZE">
                    Show more ({{ filteredRows.length - visibleRows.length }} left)
                </Button>
                <p v-else-if="filteredRows.length === 0" class="text-sm text-muted-foreground">No Pokémon match these filters.</p>
            </div>

            <div
                v-if="editable && changeSummary.total > 0"
                class="fixed inset-x-0 bottom-0 z-40 border-t border-border bg-background/95 px-4 py-3 shadow-lg backdrop-blur"
            >
                <div class="mx-auto flex max-w-5xl flex-wrap items-center justify-between gap-3">
                    <span class="text-sm">
                        Unsaved: {{ changeSummary.added }} added, {{ changeSummary.updated }} cost changes, {{ changeSummary.removed }} removed
                    </span>
                    <div class="flex gap-2">
                        <Button type="button" variant="ghost" :disabled="saving" @click="resetWorkingCopy">Discard</Button>
                        <Button type="button" :disabled="saving" @click="savePool">{{ saving ? 'Saving…' : 'Save pool' }}</Button>
                    </div>
                </div>
            </div>
        </div>

        <Dialog v-model:open="pasteOpen">
            <DialogContent class="max-h-[90vh] max-w-2xl overflow-y-auto">
                <DialogHeader>
                    <DialogTitle>Import a spreadsheet</DialogTitle>
                    <DialogDescription>
                        One Pokémon per line with its cost, for example <code>Iron Hands, 15</code> or two columns copied from Google Sheets. Showdown
                        names like <code>Urshifu-Rapid-Strike</code> work too. You can also upload the filled-in template.
                    </DialogDescription>
                </DialogHeader>
                <Input type="file" accept=".csv,.tsv,.txt,text/csv" aria-label="Upload spreadsheet" @change="onPasteFile" />
                <Textarea v-model="pasteText" :rows="10" placeholder="Flutter Mane, 20&#10;Incineroar, 18&#10;Amoonguss, 12" />
                <p v-if="pasteError" class="text-sm text-destructive">{{ pasteError }}</p>
                <div v-if="pasteResult" class="flex flex-col gap-2 text-sm">
                    <p>
                        <strong>{{ pasteResult.matched.length }}</strong> matched<template v-if="pasteResult.unmatched.length"
                            >, <strong class="text-destructive">{{ pasteResult.unmatched.length }}</strong> need fixing</template
                        ><template v-if="pasteResult.skipped_blank">, {{ pasteResult.skipped_blank }} left blank</template>.
                    </p>
                    <ul v-if="pasteResult.unmatched.length" class="max-h-40 overflow-y-auto rounded-md border border-border p-2">
                        <li v-for="miss in pasteResult.unmatched" :key="miss.line">
                            Line {{ miss.line }}: <code>{{ miss.input }}</code> · {{ miss.reason }}
                        </li>
                    </ul>
                    <p v-if="pasteResult.unmatched.length" class="text-muted-foreground">
                        Fix those lines and check again, or apply the matched ones now and add the rest by hand.
                    </p>
                    <label class="flex items-center gap-2">
                        <input v-model="pasteReplace" type="checkbox" class="size-4" />
                        Replace the whole pool with this list (otherwise matched Pokémon are added or updated)
                    </label>
                </div>
                <DialogFooter class="gap-2">
                    <Button type="button" variant="outline" :disabled="!pasteText.trim() || pasteChecking" @click="checkPaste">
                        {{ pasteChecking ? 'Checking…' : 'Check' }}
                    </Button>
                    <Button type="button" :disabled="!pasteResult || pasteResult.matched.length === 0" @click="applyPaste">
                        Apply {{ pasteResult?.matched.length ?? 0 }} to grid
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    </LeagueDetailLayout>
</template>
