<script setup lang="ts">
import TypeChip from '@/components/coverage/TypeChip.vue';
import TeamLogo from '@/components/league/TeamLogo.vue';
import MatchPrepDamageCalc from '@/components/match-prep/MatchPrepDamageCalc.vue';
import MatchPrepSpeedTiers from '@/components/match-prep/MatchPrepSpeedTiers.vue';
import MatchPrepSupportGrid from '@/components/match-prep/MatchPrepSupportGrid.vue';
import {
    type DraftMon,
    type MatchPrepCalcPayload,
    type MatchPrepNotePayload,
    type MatchRow,
    myScore,
    resultLabel,
    theirScore,
} from '@/components/match-prep/matchPrepTypes';
import PrepMonToggle from '@/components/match-prep/PrepMonToggle.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { onPokemonSpriteError, resolvePokemonSprite } from '@/lib/pokemonSprite';
import type { SpeedStatSystem } from '@/lib/speedTiers';
import { cn } from '@/lib/utils';
import { Link, useForm } from '@inertiajs/vue3';
import { ExternalLink, Plus, Shield, Trash2 } from 'lucide-vue-next';
import { computed, ref, watch } from 'vue';

export type { DraftMon, MatchPrepCalcPayload, MatchPrepNotePayload, MatchRow };

const props = defineProps<{
    row: MatchRow;
    speedStatSystem: SpeedStatSystem;
    regulationSlug?: string | null;
}>();

const emit = defineEmits<{ dirty: [isDirty: boolean] }>();

const textareaClass = cn(
    'flex min-h-[5rem] w-full rounded-md border border-input bg-background px-3 py-2 text-sm shadow-xs outline-none placeholder:text-muted-foreground dark:bg-input/30',
    'focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50',
);
const selectClass = 'h-10 w-full rounded-md border border-input bg-background px-2 text-sm shadow-xs md:h-9';

type PlanNumber = 1 | 2 | 3;
type PlanSlotKey = 'plan_1_slots' | 'plan_2_slots' | 'plan_3_slots';
type PlanNotesKey = 'plan_1_notes' | 'plan_2_notes' | 'plan_3_notes';

function cloneNote(note: MatchPrepNotePayload) {
    return {
        bring_six_slots: [...note.bring_six_slots] as (number | null)[],
        plan_1_slots: [...note.plan_1_slots] as (number | null)[],
        plan_2_slots: [...note.plan_2_slots] as (number | null)[],
        plan_3_slots: [...note.plan_3_slots] as (number | null)[],
        plan_1_notes: note.plan_1_notes,
        plan_2_notes: note.plan_2_notes,
        plan_3_notes: note.plan_3_notes,
        calcs: note.calcs.map((c) => ({
            my_league_pokemon_id: c.my_league_pokemon_id,
            opponent_league_pokemon_id: c.opponent_league_pokemon_id,
            body: c.body ?? '',
            legacy_title: c.legacy_title,
        })),
    };
}

const form = useForm(cloneNote(props.row.note));

/** Reset to the saved note only when the server's copy really changed (saving another match must not wipe edits here). */
watch(
    () => JSON.stringify(props.row.note),
    () => {
        form.defaults(cloneNote(props.row.note));
        form.reset();
    },
);

watch(
    () => form.isDirty,
    (dirty) => emit('dirty', dirty),
);

const shareForm = useForm({ share_enabled: props.row.note.share_enabled, regenerate_uuid: false as boolean });

const result = computed(() => resultLabel(props.row));
const scoreline = computed(() => {
    const mine = myScore(props.row);
    const theirs = theirScore(props.row);

    return mine !== null && theirs !== null ? `${mine}–${theirs}` : null;
});
const replays = computed(() => [props.row.set.replay1, props.row.set.replay2, props.row.set.replay3].filter((r): r is string => !!r));

const bringIds = computed(() => form.bring_six_slots.filter((v): v is number => v !== null && v !== undefined));
const bringFull = computed(() => bringIds.value.length >= 6);
const bringMons = computed(() =>
    bringIds.value.map((id) => props.row.my_roster.find((m) => m.league_pokemon_id === id)).filter((m) => m !== undefined),
);

function toggleBring(mon: DraftMon): void {
    const id = mon.league_pokemon_id;
    const at = form.bring_six_slots.indexOf(id);
    if (at >= 0) {
        form.bring_six_slots[at] = null;
        for (const key of ['plan_1_slots', 'plan_2_slots', 'plan_3_slots'] as PlanSlotKey[]) {
            form[key] = form[key].map((v) => (v === id ? null : v));
        }

        return;
    }
    const free = form.bring_six_slots.indexOf(null);
    if (free >= 0) {
        form.bring_six_slots[free] = id;
    }
}

function planIds(plan: PlanNumber): number[] {
    return form[`plan_${plan}_slots` as PlanSlotKey].filter((v): v is number => v !== null && v !== undefined);
}

function togglePlan(plan: PlanNumber, mon: DraftMon): void {
    const key = `plan_${plan}_slots` as PlanSlotKey;
    const slots = form[key];
    const at = slots.indexOf(mon.league_pokemon_id);
    if (at >= 0) {
        slots[at] = null;

        return;
    }
    const free = slots.indexOf(null);
    if (free >= 0) {
        slots[free] = mon.league_pokemon_id;
    }
}

const activePlan = ref<PlanNumber>(1);
const notesKey = computed(() => `plan_${activePlan.value}_notes` as PlanNotesKey);

function addCalc(): void {
    form.calcs.push({ my_league_pokemon_id: null, opponent_league_pokemon_id: null, body: '', legacy_title: undefined });
}

function addCalcFromCalculator(payload: { myLeaguePokemonId: number; opponentLeaguePokemonId: number; text: string }): void {
    const existing = form.calcs.find(
        (c) => c.my_league_pokemon_id === payload.myLeaguePokemonId && c.opponent_league_pokemon_id === payload.opponentLeaguePokemonId,
    );
    if (existing) {
        existing.body = existing.body ? `${existing.body}\n${payload.text}` : payload.text;

        return;
    }
    form.calcs.push({
        my_league_pokemon_id: payload.myLeaguePokemonId,
        opponent_league_pokemon_id: payload.opponentLeaguePokemonId,
        body: payload.text,
        legacy_title: undefined,
    });
}

function removeCalc(i: number): void {
    form.calcs.splice(i, 1);
}

function setCalcSide(i: number, side: 'my_league_pokemon_id' | 'opponent_league_pokemon_id', raw: string): void {
    const calc = form.calcs[i];
    if (calc) {
        calc[side] = raw === '' ? null : Number(raw);
    }
}

function monLabel(mon: DraftMon): string {
    return mon.nickname_label ? `${mon.species_label} (${mon.nickname_label})` : mon.species_label;
}

function saveNote(): void {
    form.put(route('match-prep.update', props.row.set.id), {
        preserveScroll: true,
        preserveState: true,
        onSuccess: () => form.clearErrors(),
    });
}

function submitShare(enabled: boolean, regenerate: boolean): void {
    shareForm.share_enabled = enabled;
    shareForm.regenerate_uuid = regenerate;
    shareForm.post(route('match-prep.share', props.row.set.id), {
        preserveScroll: true,
        preserveState: true,
        onSuccess: () => {
            shareForm.regenerate_uuid = false;
        },
    });
}

const shareUrl = computed(() => (props.row.note.share_uuid ? `${window.location.origin}/match-prep/share/${props.row.note.share_uuid}` : ''));
const copied = ref(false);

async function copyShareUrl(): Promise<void> {
    if (!shareUrl.value) {
        return;
    }
    try {
        await navigator.clipboard.writeText(shareUrl.value);
        copied.value = true;
        setTimeout(() => (copied.value = false), 1500);
    } catch {
        /* clipboard blocked */
    }
}

const coverageHref = computed(
    () =>
        `${route('team-coverage.index')}?${new URLSearchParams({ team: String(props.row.my_team_id), opponent: String(props.row.opponent.team_id) })}`,
);
</script>

<template>
    <article class="space-y-4">
        <header class="flex flex-wrap items-center gap-3 rounded-xl border bg-card p-3 sm:p-4">
            <TeamLogo :name="row.opponent.name" :logo="row.opponent.logo" size-class="size-11" />
            <div class="min-w-0 flex-1">
                <p class="text-xs font-semibold tracking-wide text-muted-foreground uppercase">Round {{ row.set.round }}</p>
                <h2 class="truncate font-display text-lg font-semibold">vs {{ row.opponent.name }}</h2>
                <p v-if="result" class="flex flex-wrap items-center gap-x-2 text-xs">
                    <span
                        :class="
                            result === 'Win' ? 'font-semibold text-emerald-600 dark:text-emerald-400' : 'font-semibold text-red-600 dark:text-red-400'
                        "
                    >
                        {{ result }} <template v-if="scoreline">{{ scoreline }}</template>
                    </span>
                    <a
                        v-for="(url, i) in replays"
                        :key="url"
                        :href="url"
                        target="_blank"
                        rel="noopener noreferrer"
                        class="inline-flex items-center gap-0.5 text-muted-foreground hover:text-foreground"
                        >Game {{ i + 1 }} replay <ExternalLink class="size-3"
                    /></a>
                </p>
            </div>
            <div class="flex w-full gap-2 sm:w-auto">
                <Button variant="outline" size="sm" class="flex-1 gap-1.5 sm:flex-none" as-child>
                    <a :href="coverageHref"><Shield class="size-4" /> Check coverage</a>
                </Button>
                <Button variant="outline" size="sm" class="flex-1 sm:flex-none" as-child>
                    <Link :href="route('sets.show', row.set.id)">Open match</Link>
                </Button>
            </div>
        </header>

        <div class="grid gap-4 lg:grid-cols-[minmax(0,2fr)_minmax(0,3fr)]">
            <section class="min-w-0 rounded-xl border bg-card p-3 sm:p-4">
                <h3 class="text-xs font-semibold tracking-wide text-muted-foreground uppercase">Their draft</h3>
                <p v-if="row.opponent.roster.length === 0" class="mt-2 text-sm text-muted-foreground">No Pokémon drafted yet.</p>
                <ul v-else class="mt-2 grid grid-cols-2 gap-1.5 sm:grid-cols-3 lg:grid-cols-2 xl:grid-cols-3">
                    <li
                        v-for="mon in row.opponent.roster"
                        :key="mon.league_pokemon_id"
                        class="flex min-w-0 items-center gap-2 rounded-lg bg-muted/40 p-1.5"
                    >
                        <img
                            :src="resolvePokemonSprite({ name: mon.species_label.toLowerCase(), sprite_url: mon.sprite_url })"
                            :alt="mon.species_label"
                            class="size-10 shrink-0 object-contain"
                            loading="lazy"
                            @error="onPokemonSpriteError($event, mon.species_label)"
                        />
                        <div class="min-w-0">
                            <p class="truncate text-xs font-medium">{{ mon.species_label }}</p>
                            <p class="flex flex-wrap gap-0.5">
                                <TypeChip v-if="mon.type1" :type="mon.type1" />
                                <TypeChip v-if="mon.type2 && mon.type2 !== '-'" :type="mon.type2" />
                            </p>
                        </div>
                    </li>
                </ul>
            </section>

            <div class="min-w-0 space-y-4">
                <section class="rounded-xl border bg-card p-3 sm:p-4">
                    <div class="flex items-baseline justify-between gap-2">
                        <h3 class="text-sm font-semibold">Your bring 6</h3>
                        <span class="text-xs text-muted-foreground tabular-nums">{{ bringIds.length }}/6</span>
                    </div>
                    <p class="mb-2 text-xs text-muted-foreground">Tap the six you're registering. Each game below picks four of these.</p>
                    <div class="flex flex-wrap gap-1">
                        <PrepMonToggle
                            v-for="mon in row.my_roster"
                            :key="mon.league_pokemon_id"
                            :mon="mon"
                            :selected="bringIds.includes(mon.league_pokemon_id)"
                            :disabled="bringFull"
                            @toggle="toggleBring(mon)"
                        />
                    </div>
                </section>

                <section class="rounded-xl border bg-card p-3 sm:p-4">
                    <div role="tablist" aria-label="Game plans" class="mb-3 inline-flex rounded-lg bg-muted p-0.5">
                        <button
                            v-for="plan in [1, 2, 3] as const"
                            :key="plan"
                            type="button"
                            role="tab"
                            :aria-selected="activePlan === plan"
                            class="rounded-md px-3 py-1.5 text-sm font-medium transition-colors"
                            :class="activePlan === plan ? 'bg-background text-foreground shadow-sm' : 'text-muted-foreground hover:text-foreground'"
                            @click="activePlan = plan"
                        >
                            Game {{ plan }}
                            <span class="ml-0.5 text-xs text-muted-foreground tabular-nums">{{ planIds(plan).length }}/4</span>
                        </button>
                    </div>
                    <p v-if="bringMons.length === 0" class="text-sm text-muted-foreground">
                        Pick your bring 6 first, then choose four for each game.
                    </p>
                    <div v-else class="flex flex-wrap gap-1">
                        <PrepMonToggle
                            v-for="mon in bringMons"
                            :key="mon.league_pokemon_id"
                            :mon="mon"
                            size="sm"
                            :selected="planIds(activePlan).includes(mon.league_pokemon_id)"
                            :disabled="planIds(activePlan).length >= 4"
                            @toggle="togglePlan(activePlan, mon)"
                        />
                    </div>
                    <Label :for="`plan-notes-${row.set.id}`" class="mt-3 mb-1 block text-xs text-muted-foreground">Game {{ activePlan }} plan</Label>
                    <textarea
                        :id="`plan-notes-${row.set.id}`"
                        v-model="form[notesKey]"
                        :class="textareaClass"
                        rows="4"
                        placeholder="Leads, win condition, what to watch for…"
                    />
                </section>

                <section class="space-y-2 rounded-xl border bg-card p-3 sm:p-4">
                    <div class="flex items-center justify-between gap-2">
                        <h3 class="text-sm font-semibold">Damage calcs</h3>
                        <Button type="button" variant="secondary" size="sm" class="gap-1" @click="addCalc"
                            ><Plus class="size-4" /> Add matchup</Button
                        >
                    </div>
                    <p class="text-xs text-muted-foreground">
                        Pair one of yours with one of theirs and keep notes. Use the calculator below and tap "Add to calc notes" to save a result
                        here.
                    </p>
                    <div v-for="(calc, ci) in form.calcs" :key="ci" class="space-y-2 rounded-lg border bg-muted/30 p-2.5">
                        <p v-if="calc.legacy_title" class="text-xs text-muted-foreground">Older note: {{ calc.legacy_title }}</p>
                        <div class="grid grid-cols-[1fr_auto_1fr_auto] items-center gap-1.5">
                            <select
                                :class="selectClass"
                                :value="String(calc.my_league_pokemon_id ?? '')"
                                aria-label="Your Pokémon"
                                @change="setCalcSide(ci, 'my_league_pokemon_id', ($event.target as HTMLSelectElement).value)"
                            >
                                <option value="">Yours</option>
                                <option v-for="mon in row.my_roster" :key="mon.league_pokemon_id" :value="mon.league_pokemon_id">
                                    {{ monLabel(mon) }}
                                </option>
                            </select>
                            <span class="text-xs text-muted-foreground">vs</span>
                            <select
                                :class="selectClass"
                                :value="String(calc.opponent_league_pokemon_id ?? '')"
                                aria-label="Their Pokémon"
                                @change="setCalcSide(ci, 'opponent_league_pokemon_id', ($event.target as HTMLSelectElement).value)"
                            >
                                <option value="">Theirs</option>
                                <option v-for="mon in row.opponent.roster" :key="mon.league_pokemon_id" :value="mon.league_pokemon_id">
                                    {{ monLabel(mon) }}
                                </option>
                            </select>
                            <Button
                                type="button"
                                variant="ghost"
                                size="icon"
                                class="size-9 text-destructive"
                                aria-label="Remove matchup"
                                @click="removeCalc(ci)"
                            >
                                <Trash2 class="size-4" />
                            </Button>
                        </div>
                        <textarea v-model="calc.body" :class="textareaClass" rows="3" placeholder="Damage ranges, assumptions, pasted calc…" />
                    </div>
                </section>

                <section class="space-y-2 rounded-xl border bg-card p-3 sm:p-4">
                    <h3 class="text-sm font-semibold">Share</h3>
                    <p class="text-xs text-muted-foreground">Anyone with the link can view this prep sheet. They can't change it.</p>
                    <div v-if="row.note.share_enabled && row.note.share_uuid" class="flex flex-wrap items-center gap-2">
                        <Input :model-value="shareUrl" readonly class="min-w-[12rem] flex-1 font-mono text-xs" />
                        <Button type="button" variant="secondary" size="sm" @click="copyShareUrl">{{ copied ? 'Copied' : 'Copy' }}</Button>
                    </div>
                    <div class="flex flex-wrap gap-2">
                        <Button
                            v-if="!row.note.share_enabled"
                            type="button"
                            variant="secondary"
                            size="sm"
                            :disabled="shareForm.processing || row.note.id === null"
                            @click="submitShare(true, false)"
                        >
                            Turn on sharing
                        </Button>
                        <template v-else>
                            <Button type="button" variant="outline" size="sm" :disabled="shareForm.processing" @click="submitShare(false, false)">
                                Turn off sharing
                            </Button>
                            <Button type="button" variant="secondary" size="sm" :disabled="shareForm.processing" @click="submitShare(true, true)">
                                New link
                            </Button>
                        </template>
                    </div>
                    <p v-if="row.note.id === null" class="text-xs text-muted-foreground">Save your prep once to turn on sharing.</p>
                </section>
            </div>
        </div>

        <div class="grid gap-4 xl:grid-cols-[minmax(0,3fr)_minmax(0,2fr)]">
            <MatchPrepSpeedTiers :my-roster="row.my_roster" :their-roster="row.opponent.roster" :system="speedStatSystem" :bring-ids="bringIds" />
            <MatchPrepSupportGrid :my-roster="row.my_roster" :their-roster="row.opponent.roster" />
        </div>

        <MatchPrepDamageCalc
            :my-roster="row.my_roster"
            :their-roster="row.opponent.roster"
            :system="speedStatSystem"
            :regulation-slug="regulationSlug ?? null"
            @add-note="addCalcFromCalculator"
        />

        <div
            v-if="form.isDirty || form.hasErrors || form.processing || form.recentlySuccessful"
            class="sticky bottom-[calc(4.25rem+env(safe-area-inset-bottom))] z-20 flex items-center justify-end gap-3 rounded-xl border bg-card/95 p-2.5 shadow-lg backdrop-blur md:bottom-4"
        >
            <p v-if="form.hasErrors" class="mr-auto text-sm text-destructive">{{ Object.values(form.errors).flat().join(' ') }}</p>
            <p v-else-if="form.isDirty" class="mr-auto text-sm text-amber-600 dark:text-amber-400">Unsaved changes</p>
            <p v-else-if="form.recentlySuccessful" class="mr-auto text-sm text-emerald-600 dark:text-emerald-400">Saved</p>
            <Button type="button" :disabled="form.processing || !form.isDirty" @click="saveNote">{{
                form.processing ? 'Saving…' : 'Save prep'
            }}</Button>
        </div>
    </article>
</template>
