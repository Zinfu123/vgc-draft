<script setup lang="ts">
import CoverageDefensiveTable from '@/components/coverage/CoverageDefensiveTable.vue';
import CoverageMatchupGrid from '@/components/coverage/CoverageMatchupGrid.vue';
import CoverageSummary from '@/components/coverage/CoverageSummary.vue';
import CoverageTeamPanel from '@/components/coverage/CoverageTeamPanel.vue';
import {
    type CoverageSlot,
    displayName,
    emptySlot,
    filledSlots,
    type LearnsetRow,
    type LoadedRoster,
    type MoveIdTuple,
    moveKey,
    type MyTeamRow,
    type PokedexHit,
    type RosterMon,
    type Side,
    type VersionGroupRow,
} from '@/components/coverage/coverageTypes';
import EmptyState from '@/components/EmptyState.vue';
import PageHeader from '@/components/PageHeader.vue';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';
import AppLayout from '@/layouts/AppLayout.vue';
import { TYPE_ORDER } from '@/lib/typeEffectiveness';
import { type BreadcrumbItem } from '@/types';
import { Head } from '@inertiajs/vue3';
import { Shield } from 'lucide-vue-next';
import { computed, onMounted, ref, watch } from 'vue';

const STORAGE_KEY = 'vgc-team-coverage-planner-v1';

const props = defineProps<{
    versionGroups: VersionGroupRow[];
    defaultVersionSlug: string;
    typeOrder: string[];
    myTeams: MyTeamRow[];
}>();

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Home', href: '/dashboard' },
    { title: 'Team coverage', href: '/team-coverage' },
];

const typeOptions = computed(() => (props.typeOrder.length ? props.typeOrder : [...TYPE_ORDER]));

const selectedVersionSlug = ref(props.defaultVersionSlug);
const allySlots = ref<CoverageSlot[]>(Array.from({ length: 6 }, emptySlot));
const enemySlots = ref<CoverageSlot[]>(Array.from({ length: 6 }, emptySlot));
const myTeamId = ref<number | ''>('');
const opponentId = ref<number | ''>('');
const myRoster = ref<LoadedRoster | null>(null);
const opponentRoster = ref<LoadedRoster | null>(null);
const loadingSide = ref<Side | null>(null);
const activeAlly = ref<number | null>(null);
const activeEnemy = ref<number | null>(null);
const view = ref<'defense' | 'offense' | 'threats'>('defense');
const restoring = ref(true);

const selectedTeam = computed(() => props.myTeams.find((t) => t.id === myTeamId.value) ?? null);
const opponentOptions = computed(() => selectedTeam.value?.opponents ?? []);

const team = computed(() => filledSlots(allySlots.value));
const opponents = computed(() => filledSlots(enemySlots.value));

function slotsFor(side: Side) {
    return side === 'ally' ? allySlots : enemySlots;
}

async function jsonGet<T>(url: string): Promise<T | null> {
    const res = await fetch(url, {
        credentials: 'same-origin',
        headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
    });

    return res.ok ? ((await res.json()) as T) : null;
}

/** Loads the learnset for the current version; keeps picked moves that still exist there. */
async function loadLearnset(side: Side, index: number): Promise<void> {
    const slot = slotsFor(side).value[index];
    const dexId = slot.pokedexId;
    if (!dexId) {
        return;
    }
    slot.loadingLearnset = true;
    try {
        const body = await jsonGet<{ learnset: LearnsetRow[]; game: { type1: string | null; type2: string | null } | null }>(
            route('team-coverage.learnset', { pokedex: dexId }) + '?game=' + encodeURIComponent(selectedVersionSlug.value),
        );
        const current = slotsFor(side).value[index];
        if (!body || current.pokedexId !== dexId) {
            return;
        }
        if (body.game?.type1) {
            current.type1 = body.game.type1;
            current.type2 = body.game.type2 ?? '';
        }
        current.learnset = Array.isArray(body.learnset) ? body.learnset : [];
        const known = new Set(current.learnset.map(moveKey));
        current.moveIds = current.moveIds.map((id) => (id !== null && known.has(id) ? id : null)) as MoveIdTuple;
    } finally {
        slotsFor(side).value[index].loadingLearnset = false;
    }
}

function fillSlot(side: Side, index: number, mon: { pokedexId: number; name: string; spriteUrl: string | null; type1: string; type2: string }): void {
    const slot = emptySlot();
    slot.pokedexId = mon.pokedexId;
    slot.label = displayName(mon.name);
    slot.spriteUrl = mon.spriteUrl;
    slot.type1 = mon.type1;
    slot.type2 = mon.type2;
    slotsFor(side).value[index] = slot;
    void loadLearnset(side, index);
}

function onPick(side: Side, index: number, hit: PokedexHit): void {
    fillSlot(side, index, { pokedexId: hit.id, name: hit.name, spriteUrl: hit.sprite_url, type1: hit.type1, type2: hit.type2 ?? '' });
}

function onRemove(side: Side, index: number): void {
    slotsFor(side).value[index] = emptySlot();
}

function onTera(side: Side, index: number, type: string): void {
    slotsFor(side).value[index].teraType = type;
}

function onToggleMove(index: number, key: string): void {
    const slot = allySlots.value[index];
    const at = slot.moveIds.indexOf(key);
    if (at >= 0) {
        slot.moveIds[at] = null;

        return;
    }
    const free = slot.moveIds.indexOf(null);
    if (free >= 0) {
        slot.moveIds[free] = key;
    }
}

function onToggleRoster(side: Side, mon: RosterMon): void {
    if (mon.pokedex_id === null) {
        return;
    }
    const slots = slotsFor(side).value;
    const existing = slots.findIndex((s) => s.pokedexId === mon.pokedex_id);
    if (existing >= 0) {
        slots[existing] = emptySlot();

        return;
    }
    const free = slots.findIndex((s) => s.pokedexId === null);
    if (free >= 0) {
        fillSlot(side, free, {
            pokedexId: mon.pokedex_id,
            name: mon.name,
            spriteUrl: mon.sprite_url,
            type1: mon.type1 ?? '',
            type2: mon.type2 ?? '',
        });
    }
}

interface RosterResponse {
    team_id: number;
    team_name?: string;
    version_group_slug: string;
    slots: RosterMon[];
}

/** Loads a drafted roster into the tray; fills the slots with the first six when `fill` is true. */
async function loadRoster(side: Side, teamId: number, fill: boolean): Promise<void> {
    loadingSide.value = side;
    try {
        const body = await jsonGet<RosterResponse>(route('team-coverage.roster', { team: teamId }));
        if (!body) {
            return;
        }
        const loaded: LoadedRoster = { teamId, teamName: body.team_name ?? '', mons: body.slots.filter((s) => s.pokedex_id !== null) };
        if (side === 'ally') {
            myRoster.value = loaded;
            if (body.version_group_slug) {
                selectedVersionSlug.value = body.version_group_slug;
            }
        } else {
            opponentRoster.value = loaded;
        }
        if (fill) {
            const slots = slotsFor(side);
            slots.value = Array.from({ length: 6 }, emptySlot);
            loaded.mons
                .slice(0, 6)
                .forEach((mon, i) =>
                    fillSlot(side, i, {
                        pokedexId: mon.pokedex_id!,
                        name: mon.name,
                        spriteUrl: mon.sprite_url,
                        type1: mon.type1 ?? '',
                        type2: mon.type2 ?? '',
                    }),
                );
        }
    } finally {
        loadingSide.value = null;
    }
}

function onMyTeamChange(): void {
    opponentId.value = '';
    opponentRoster.value = null;
    activeAlly.value = null;
    if (myTeamId.value === '') {
        myRoster.value = null;

        return;
    }
    void loadRoster('ally', myTeamId.value, true);
}

function onOpponentChange(): void {
    activeEnemy.value = null;
    if (opponentId.value === '') {
        opponentRoster.value = null;

        return;
    }
    view.value = 'offense';
    void loadRoster('enemy', opponentId.value, true);
}

function clearAll(): void {
    allySlots.value = Array.from({ length: 6 }, emptySlot);
    enemySlots.value = Array.from({ length: 6 }, emptySlot);
    myTeamId.value = '';
    opponentId.value = '';
    myRoster.value = null;
    opponentRoster.value = null;
    activeAlly.value = null;
    activeEnemy.value = null;
}

interface PersistedSlot {
    pokedexId: number | null;
    label: string;
    spriteUrl: string | null;
    type1: string;
    type2: string;
    teraType: string;
    moveIds?: MoveIdTuple;
}

interface PersistShape {
    v: 1;
    versionSlug: string;
    myTeamId?: number | '';
    opponentId?: number | '';
    ally: PersistedSlot[];
    enemy: PersistedSlot[];
}

function toPersisted(s: CoverageSlot): PersistedSlot {
    return {
        pokedexId: s.pokedexId,
        label: s.label,
        spriteUrl: s.spriteUrl,
        type1: s.type1,
        type2: s.type2,
        teraType: s.teraType,
        moveIds: [...s.moveIds] as MoveIdTuple,
    };
}

function persist(): void {
    const data: PersistShape = {
        v: 1,
        versionSlug: selectedVersionSlug.value,
        myTeamId: myTeamId.value,
        opponentId: opponentId.value,
        ally: allySlots.value.map(toPersisted),
        enemy: enemySlots.value.map(toPersisted),
    };
    try {
        localStorage.setItem(STORAGE_KEY, JSON.stringify(data));
    } catch {
        /* storage full or blocked */
    }
}

function fromPersisted(p: PersistedSlot | undefined): CoverageSlot {
    const slot = emptySlot();
    if (!p?.pokedexId) {
        return slot;
    }
    slot.pokedexId = p.pokedexId;
    slot.label = displayName(p.label ?? '');
    slot.spriteUrl = p.spriteUrl ?? null;
    slot.type1 = p.type1 ?? '';
    slot.type2 = p.type2 ?? '';
    slot.teraType = p.teraType ?? '';
    slot.moveIds = p.moveIds ?? [null, null, null, null];

    return slot;
}

function readStored(): PersistShape | null {
    try {
        const raw = localStorage.getItem(STORAGE_KEY);
        const data = raw ? (JSON.parse(raw) as PersistShape) : null;

        return data && data.v === 1 && Array.isArray(data.ally) && Array.isArray(data.enemy) ? data : null;
    } catch {
        return null;
    }
}

function isMyTeam(id: number): boolean {
    return props.myTeams.some((t) => t.id === id);
}

function isOpponentOf(teamId: number, id: number): boolean {
    return props.myTeams.find((t) => t.id === teamId)?.opponents.some((o) => o.id === id) ?? false;
}

/** `?team=` and `?opponent=` (from Match prep) win over the saved planner. */
async function restore(): Promise<void> {
    const params = new URLSearchParams(window.location.search);
    const linkedTeam = Number(params.get('team'));
    const linkedOpponent = Number(params.get('opponent'));

    if (linkedTeam && isMyTeam(linkedTeam)) {
        myTeamId.value = linkedTeam;
        await loadRoster('ally', linkedTeam, true);
        if (linkedOpponent && isOpponentOf(linkedTeam, linkedOpponent)) {
            opponentId.value = linkedOpponent;
            view.value = 'offense';
            await loadRoster('enemy', linkedOpponent, true);
        }

        return;
    }

    const data = readStored();
    if (!data) {
        return;
    }
    if (data.versionSlug && props.versionGroups.some((g) => g.slug === data.versionSlug)) {
        selectedVersionSlug.value = data.versionSlug;
    }
    allySlots.value = Array.from({ length: 6 }, (_, i) => fromPersisted(data.ally[i]));
    enemySlots.value = Array.from({ length: 6 }, (_, i) => fromPersisted(data.enemy[i]));

    if (typeof data.myTeamId === 'number' && isMyTeam(data.myTeamId)) {
        myTeamId.value = data.myTeamId;
        void loadRoster('ally', data.myTeamId, false);
        if (typeof data.opponentId === 'number' && isOpponentOf(data.myTeamId, data.opponentId)) {
            opponentId.value = data.opponentId;
            void loadRoster('enemy', data.opponentId, false);
        }
    }

    for (let i = 0; i < 6; i++) {
        void loadLearnset('ally', i);
        void loadLearnset('enemy', i);
    }
}

let persistTimer: ReturnType<typeof setTimeout> | null = null;
watch(
    [selectedVersionSlug, allySlots, enemySlots, myTeamId, opponentId],
    () => {
        if (restoring.value) {
            return;
        }
        if (persistTimer) {
            clearTimeout(persistTimer);
        }
        persistTimer = setTimeout(persist, 400);
    },
    { deep: true },
);

watch(selectedVersionSlug, (next, prev) => {
    if (restoring.value || next === prev) {
        return;
    }
    for (let i = 0; i < 6; i++) {
        void loadLearnset('ally', i);
        void loadLearnset('enemy', i);
    }
});

onMounted(async () => {
    try {
        await restore();
    } finally {
        restoring.value = false;
    }
});

const views = computed(() => [
    { key: 'defense' as const, label: 'Defensive chart' },
    { key: 'offense' as const, label: 'Your hits on them' },
    { key: 'threats' as const, label: 'Their hits on you' },
]);

const selectClass = 'h-10 w-full rounded-md border border-input bg-background px-2 text-sm text-foreground shadow-xs disabled:opacity-50 md:h-9';
</script>

<template>
    <Head title="Team coverage" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <div class="mx-auto w-full max-w-6xl min-w-0 space-y-5 p-4 pb-12 md:p-6">
            <PageHeader eyebrow="Reference" title="Team coverage">
                See how your six hold up against every attacking type and against your next opponent. For exact damage, use the
                <a
                    href="https://nerd-of-now.github.io/NCP-VGC-Damage-Calculator/"
                    class="text-primary underline-offset-4 hover:underline"
                    target="_blank"
                    rel="noopener noreferrer"
                    >NCP VGC Damage Calculator</a
                >.
            </PageHeader>

            <div class="grid gap-3 rounded-xl border bg-card p-3 sm:grid-cols-2 sm:p-4 lg:grid-cols-[1fr_1fr_14rem_auto] lg:items-end">
                <div class="min-w-0 space-y-1.5">
                    <Label for="coverage-my-team">Your team</Label>
                    <select id="coverage-my-team" v-model="myTeamId" :class="selectClass" :disabled="myTeams.length === 0" @change="onMyTeamChange">
                        <option value="" class="bg-background text-foreground">{{ myTeams.length ? 'Pick by hand' : 'No league teams yet' }}</option>
                        <option v-for="t in myTeams" :key="t.id" :value="t.id" class="bg-background text-foreground">
                            {{ t.name }} · {{ t.league_name }}
                        </option>
                    </select>
                </div>
                <div class="min-w-0 space-y-1.5">
                    <Label for="coverage-opponent">Opponent</Label>
                    <select id="coverage-opponent" v-model="opponentId" :class="selectClass" :disabled="!selectedTeam" @change="onOpponentChange">
                        <option value="" class="bg-background text-foreground">{{ selectedTeam ? 'Pick by hand' : 'Choose your team first' }}</option>
                        <option v-for="o in opponentOptions" :key="o.id" :value="o.id" class="bg-background text-foreground">{{ o.name }}</option>
                    </select>
                </div>
                <div class="min-w-0 space-y-1.5">
                    <Label for="coverage-version">Game version</Label>
                    <select id="coverage-version" v-model="selectedVersionSlug" :class="selectClass">
                        <option v-for="g in versionGroups" :key="g.slug" :value="g.slug" class="bg-background text-foreground">{{ g.name }}</option>
                    </select>
                </div>
                <Button type="button" variant="outline" class="sm:col-span-2 lg:col-span-1" @click="clearAll">Clear all</Button>
            </div>

            <CoverageSummary v-if="team.length" :team="team" :opponents="opponents" :type-options="typeOptions" />

            <div class="grid gap-6 lg:grid-cols-2">
                <CoverageTeamPanel
                    title="Your team"
                    hint="Tap a slot to search, set a Tera type or pick moves."
                    side="ally"
                    :slots="allySlots"
                    :roster="myRoster"
                    :roster-loading="loadingSide === 'ally'"
                    :active-index="activeAlly"
                    :type-options="typeOptions"
                    @select="(i) => (activeAlly = i)"
                    @toggle-roster="(mon) => onToggleRoster('ally', mon)"
                    @pick="(i, hit) => onPick('ally', i, hit)"
                    @tera="(i, t) => onTera('ally', i, t)"
                    @toggle-move="onToggleMove"
                    @remove="(i) => onRemove('ally', i)"
                />
                <CoverageTeamPanel
                    title="Opponent"
                    hint="Optional. Pick their team above or add Pokémon by hand."
                    side="enemy"
                    :slots="enemySlots"
                    :roster="opponentRoster"
                    :roster-loading="loadingSide === 'enemy'"
                    :active-index="activeEnemy"
                    :type-options="typeOptions"
                    @select="(i) => (activeEnemy = i)"
                    @toggle-roster="(mon) => onToggleRoster('enemy', mon)"
                    @pick="(i, hit) => onPick('enemy', i, hit)"
                    @tera="(i, t) => onTera('enemy', i, t)"
                    @remove="(i) => onRemove('enemy', i)"
                />
            </div>

            <section class="space-y-3 rounded-xl border bg-card p-3 sm:p-4">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <div role="tablist" aria-label="Coverage charts" class="inline-flex rounded-lg bg-muted p-0.5">
                        <button
                            v-for="v in views"
                            :key="v.key"
                            type="button"
                            role="tab"
                            :aria-selected="view === v.key"
                            class="rounded-md px-2.5 py-1.5 text-xs font-medium transition-colors sm:text-sm"
                            :class="view === v.key ? 'bg-background text-foreground shadow-sm' : 'text-muted-foreground hover:text-foreground'"
                            @click="view = v.key"
                        >
                            {{ v.label }}
                        </button>
                    </div>
                    <p class="text-[11px] text-muted-foreground">
                        <template v-if="view === 'defense'">How hard each attacking type hits each of your Pokémon.</template>
                        <template v-else>Best hit from picked moves, or from the Pokémon's own types when no moves are picked.</template>
                    </p>
                </div>

                <EmptyState
                    v-if="team.length === 0"
                    :icon="Shield"
                    title="Add your team"
                    description="Pick your league team above, or tap a slot to add Pokémon by hand."
                />
                <CoverageDefensiveTable v-else-if="view === 'defense'" :team="team" :type-options="typeOptions" />
                <EmptyState
                    v-else-if="opponents.length === 0"
                    :icon="Shield"
                    title="Add the opponent"
                    description="Pick their team above, or tap an opponent slot to add Pokémon by hand."
                />
                <CoverageMatchupGrid v-else-if="view === 'offense'" :attackers="team" :defenders="opponents" :defending="false" />
                <CoverageMatchupGrid v-else :attackers="opponents" :defenders="team" :defending="true" />
            </section>
        </div>
    </AppLayout>
</template>
