<script setup lang="ts">
import TeamLogo from '@/components/league/TeamLogo.vue';
import { Button } from '@/components/ui/button';
import { useForm } from '@inertiajs/vue3';
import { ChevronDown, ChevronUp, GripVertical, Lock, LockOpen, Shuffle, Undo2 } from 'lucide-vue-next';
import { computed, ref, watch } from 'vue';

export interface PickOrderTeam {
    id: number;
    name: string;
    coach: string;
    logo?: string | null;
    pick_position: number;
    pick_position_locked?: boolean | number | null;
}

interface Row {
    team: PickOrderTeam;
    locked: boolean;
}

const props = defineProps<{
    leagueId: number;
    teams: PickOrderTeam[];
}>();

function rowsFromTeams(teams: PickOrderTeam[]): Row[] {
    return [...teams]
        .sort((a, b) => (a.pick_position ?? 0) - (b.pick_position ?? 0) || a.id - b.id)
        .map((team) => ({ team, locked: Boolean(team.pick_position_locked) }));
}

const rows = ref<Row[]>(rowsFromTeams(props.teams));

watch(
    () => props.teams,
    (teams) => {
        rows.value = rowsFromTeams(teams);
    },
    { deep: true },
);

const savedKey = computed(() =>
    rowsFromTeams(props.teams)
        .map((r) => `${r.team.id}:${r.locked ? 1 : 0}`)
        .join(','),
);
const currentKey = computed(() => rows.value.map((r) => `${r.team.id}:${r.locked ? 1 : 0}`).join(','));
const isDirty = computed(() => savedKey.value !== currentKey.value);
const lockedCount = computed(() => rows.value.filter((r) => r.locked).length);
const movableCount = computed(() => rows.value.length - lockedCount.value);

/** Slot indexes not held by a locked team, in order. */
function openSlots(list: Row[]): number[] {
    return list.flatMap((r, i) => (r.locked ? [] : [i]));
}

/** Rebuilds the list with the unlocked rows placed into the open slots in the given order. */
function fillOpenSlots(list: Row[], unlockedInOrder: Row[]): Row[] {
    const next = [...list];
    openSlots(list).forEach((slot, i) => {
        next[slot] = unlockedInOrder[i];
    });

    return next;
}

/** Moves an unlocked team from one slot to another; locked teams stay where they are. */
function moveTeam(fromSlot: number, toSlot: number): void {
    const list = rows.value;
    if (list[fromSlot]?.locked || list[toSlot]?.locked || fromSlot === toSlot) {
        return;
    }
    const slots = openSlots(list);
    const unlocked = slots.map((s) => list[s]);
    const from = slots.indexOf(fromSlot);
    const to = slots.indexOf(toSlot);
    const [moved] = unlocked.splice(from, 1);
    unlocked.splice(to, 0, moved);
    rows.value = fillOpenSlots(list, unlocked);
}

/** Moves a team to the next open slot up or down, skipping locked spots. */
function step(slot: number, direction: -1 | 1): void {
    const slots = openSlots(rows.value);
    const target = slots[slots.indexOf(slot) + direction];
    if (target !== undefined) {
        moveTeam(slot, target);
    }
}

function canStep(slot: number, direction: -1 | 1): boolean {
    if (rows.value[slot]?.locked) {
        return false;
    }
    const slots = openSlots(rows.value);

    return slots[slots.indexOf(slot) + direction] !== undefined;
}

function toggleLock(slot: number): void {
    rows.value = rows.value.map((r, i) => (i === slot ? { ...r, locked: !r.locked } : r));
}

function randomInt(maxExclusive: number): number {
    const buffer = new Uint32Array(1);
    crypto.getRandomValues(buffer);

    return buffer[0] % maxExclusive;
}

function randomizeUnlocked(): void {
    const list = rows.value;
    const unlocked = openSlots(list).map((s) => list[s]);
    for (let i = unlocked.length - 1; i > 0; i--) {
        const j = randomInt(i + 1);
        [unlocked[i], unlocked[j]] = [unlocked[j], unlocked[i]];
    }
    rows.value = fillOpenSlots(list, unlocked);
}

function resetChanges(): void {
    rows.value = rowsFromTeams(props.teams);
}

let dragSlot: number | null = null;

function onDragStart(slot: number, event: DragEvent): void {
    if (rows.value[slot]?.locked) {
        event.preventDefault();

        return;
    }
    dragSlot = slot;
}

function onDrop(slot: number): void {
    if (dragSlot !== null) {
        moveTeam(dragSlot, slot);
    }
    dragSlot = null;
}

const form = useForm({ team_ids: [] as number[], locked_team_ids: [] as number[] });

function save(): void {
    form.team_ids = rows.value.map((r) => r.team.id);
    form.locked_team_ids = rows.value.filter((r) => r.locked).map((r) => r.team.id);
    form.patch(route('leagues.admin.draft-pick-order.update', { league: props.leagueId }), {
        preserveScroll: true,
    });
}
</script>

<template>
    <div class="flex max-w-xl flex-col gap-3">
        <div class="flex flex-wrap items-center gap-2">
            <Button type="button" variant="outline" size="sm" :disabled="movableCount < 2" @click="randomizeUnlocked">
                <Shuffle class="size-4" />
                Randomize {{ lockedCount > 0 ? 'unlocked teams' : 'order' }}
            </Button>
            <Button v-if="isDirty" type="button" variant="ghost" size="sm" @click="resetChanges">
                <Undo2 class="size-4" />
                Undo changes
            </Button>
        </div>
        <p class="text-xs text-muted-foreground">
            Drag or use the arrows to reorder. Lock a team to keep its pick spot when you randomize or when new teams join. New teams take the first
            open pick.
        </p>

        <ol class="divide-y divide-border overflow-hidden rounded-lg border border-border bg-card shadow-sm">
            <li
                v-for="(row, index) in rows"
                :key="row.team.id"
                :draggable="!row.locked"
                class="flex items-center gap-2 px-2 py-2 text-sm transition-colors sm:gap-3 sm:px-3"
                :class="row.locked ? 'bg-muted/40' : 'cursor-grab hover:bg-muted/30 active:cursor-grabbing'"
                @dragstart="onDragStart(index, $event)"
                @dragover.prevent
                @drop="onDrop(index)"
            >
                <span class="w-6 shrink-0 text-center font-mono text-xs font-semibold text-muted-foreground">{{ index + 1 }}</span>
                <GripVertical class="hidden size-4 shrink-0 text-muted-foreground/50 sm:block" :class="row.locked ? 'invisible' : ''" />
                <TeamLogo :name="row.team.name" :logo="row.team.logo ?? null" size-class="size-7" class="shrink-0" />
                <div class="min-w-0 flex-1">
                    <p class="truncate font-medium text-foreground">{{ row.team.name }}</p>
                    <p class="truncate text-xs text-muted-foreground">{{ row.team.coach }}</p>
                </div>
                <div class="flex shrink-0 items-center">
                    <Button
                        type="button"
                        variant="ghost"
                        size="icon"
                        class="size-8"
                        :aria-label="`Move ${row.team.name} up`"
                        :disabled="!canStep(index, -1)"
                        @click="step(index, -1)"
                    >
                        <ChevronUp class="size-4" />
                    </Button>
                    <Button
                        type="button"
                        variant="ghost"
                        size="icon"
                        class="size-8"
                        :aria-label="`Move ${row.team.name} down`"
                        :disabled="!canStep(index, 1)"
                        @click="step(index, 1)"
                    >
                        <ChevronDown class="size-4" />
                    </Button>
                    <Button
                        type="button"
                        variant="ghost"
                        size="icon"
                        class="size-8"
                        :class="row.locked ? 'text-primary' : 'text-muted-foreground'"
                        :aria-pressed="row.locked"
                        :aria-label="row.locked ? `Unlock pick ${index + 1} for ${row.team.name}` : `Lock pick ${index + 1} for ${row.team.name}`"
                        :title="row.locked ? 'Locked: stays at this pick' : 'Lock this pick spot'"
                        @click="toggleLock(index)"
                    >
                        <Lock v-if="row.locked" class="size-4" />
                        <LockOpen v-else class="size-4" />
                    </Button>
                </div>
            </li>
        </ol>

        <p v-if="form.errors.team_ids" class="text-sm text-destructive">{{ form.errors.team_ids }}</p>
        <p v-if="form.errors.locked_team_ids" class="text-sm text-destructive">{{ form.errors.locked_team_ids }}</p>
        <div class="flex items-center gap-3">
            <Button type="button" :disabled="form.processing || rows.length === 0 || !isDirty" @click="save">Save pick order</Button>
            <span v-if="isDirty" class="text-xs text-amber-600 dark:text-amber-400">Unsaved changes</span>
            <span v-else-if="form.recentlySuccessful" class="text-xs text-muted-foreground">Saved</span>
        </div>
    </div>
</template>
