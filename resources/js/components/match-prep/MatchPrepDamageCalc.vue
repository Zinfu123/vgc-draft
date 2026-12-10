<script setup lang="ts">
import type { DraftMon } from '@/components/match-prep/matchPrepTypes';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { loadNcpEngine, type NcpEngine } from '@/lib/ncpEngine';
import type { SpeedStatSystem } from '@/lib/speedTiers';
import { TYPE_ORDER } from '@/lib/typeEffectiveness';
import { ArrowLeftRight, NotebookPen } from 'lucide-vue-next';
import { computed, onMounted, reactive, ref, shallowRef, useId, watch } from 'vue';

interface LearnsetMove {
    move_name: string;
    damage_class?: string | null;
    power?: number | null;
}

interface AbilityRow {
    ability_display: string;
    ability_name: string;
}

interface SpeciesData {
    moves: string[];
    abilities: string[];
}

const props = defineProps<{
    myRoster: DraftMon[];
    theirRoster: DraftMon[];
    system: SpeedStatSystem;
    regulationSlug: string | null;
}>();

const emit = defineEmits<{
    /** A calc line the coach wants in their notes, with the pairing (yours, theirs). */
    addNote: [payload: { myLeaguePokemonId: number; opponentLeaguePokemonId: number; text: string }];
}>();

const NATURES = [
    'Hardy',
    'Lonely',
    'Brave',
    'Adamant',
    'Naughty',
    'Bold',
    'Relaxed',
    'Impish',
    'Lax',
    'Timid',
    'Hasty',
    'Jolly',
    'Naive',
    'Modest',
    'Mild',
    'Quiet',
    'Rash',
    'Calm',
    'Gentle',
    'Sassy',
    'Careful',
];

const isChampions = computed(() => props.system === 'sp');
const maxInvest = computed(() => (isChampions.value ? 32 : 252));
const investLabel = computed(() => (isChampions.value ? 'SP' : 'EVs'));

/** Prefix for element ids; match prep renders one calculator per round. */
const uid = useId();

const engine = shallowRef<NcpEngine | null>(null);
const loadError = ref<string | null>(null);

onMounted(async () => {
    try {
        engine.value = await loadNcpEngine();
    } catch {
        loadError.value = 'The calculator failed to load. Refresh the page to try again.';
    }
});

const engineGen = computed(() => (isChampions.value ? 10 : 9));

const itemOptions = computed<string[]>(() => engine.value?.ncpLists(engineGen.value).items ?? []);

// Pairing: attacker and defender are league_pokemon ids; attackerMine says which side attacks.
const attackerMine = ref(true);
const myId = ref<number | null>(props.myRoster[0]?.league_pokemon_id ?? null);
const theirId = ref<number | null>(props.theirRoster[0]?.league_pokemon_id ?? null);

const myMon = computed(() => props.myRoster.find((m) => m.league_pokemon_id === myId.value) ?? null);
const theirMon = computed(() => props.theirRoster.find((m) => m.league_pokemon_id === theirId.value) ?? null);
const attacker = computed(() => (attackerMine.value ? myMon.value : theirMon.value));
const defender = computed(() => (attackerMine.value ? theirMon.value : myMon.value));

const attackerSet = reactive({ move: '', nature: 'Hardy', invest: 252, item: '', ability: '', tera: '', boost: 0 });
const defenderSet = reactive({ hp: 0, defInvest: 0, nature: 'Hardy', item: '', ability: '', tera: '' });
const field = reactive({ weather: '', terrain: '', helpingHand: false, screen: false, crit: false, spread: true });

watch(
    maxInvest,
    (max) => {
        attackerSet.invest = max;
    },
    { immediate: true },
);

// Learnsets and abilities from the league's regulation, loaded per species and cached.
const speciesCache = reactive(new Map<number, SpeciesData>());
async function loadSpecies(mon: DraftMon | null): Promise<void> {
    const dexId = mon?.pokedex_id;
    if (!dexId || speciesCache.has(dexId)) {
        return;
    }
    const url =
        route('team-coverage.learnset', { pokedex: dexId }) + (props.regulationSlug ? `?game=${encodeURIComponent(props.regulationSlug)}` : '');
    try {
        const res = await fetch(url, { credentials: 'same-origin', headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' } });
        if (!res.ok) {
            return;
        }
        const body = (await res.json()) as { learnset?: LearnsetMove[]; abilities?: AbilityRow[] };
        speciesCache.set(dexId, {
            moves: [
                ...new Set(
                    (body.learnset ?? []).filter((m) => m.damage_class && m.damage_class !== 'status' && (m.power ?? 0) > 0).map((m) => m.move_name),
                ),
            ].sort((a, b) => a.localeCompare(b)),
            abilities: (body.abilities ?? []).map((a) => a.ability_display || a.ability_name),
        });
    } catch {
        // Leave the species uncached; the move list stays empty and the coach can still type a move.
    }
}

const attackerData = computed(() => (attacker.value?.pokedex_id ? (speciesCache.get(attacker.value.pokedex_id) ?? null) : null));
const defenderData = computed(() => (defender.value?.pokedex_id ? (speciesCache.get(defender.value.pokedex_id) ?? null) : null));

watch(
    attacker,
    async (mon) => {
        await loadSpecies(mon);
        const data = attackerData.value;
        if (data && !data.moves.includes(attackerSet.move)) {
            attackerSet.move = data.moves[0] ?? '';
        }
        attackerSet.ability = data?.abilities[0] ?? '';
        attackerSet.item = '';
        attackerSet.tera = '';
    },
    { immediate: true },
);

watch(
    defender,
    async (mon) => {
        await loadSpecies(mon);
        defenderSet.ability = defenderData.value?.abilities[0] ?? '';
        defenderSet.item = '';
        defenderSet.tera = '';
    },
    { immediate: true },
);

function swapSides(): void {
    attackerMine.value = !attackerMine.value;
}

function speciesCandidates(mon: DraftMon): string[] {
    return [mon.showdown_id ?? '', mon.species_label].filter((name) => name !== '');
}

interface CalcOutput {
    desc: string;
    min: number;
    max: number;
}

const result = computed<CalcOutput | { error: string } | null>(() => {
    const ncp = engine.value;
    if (!ncp || !attacker.value || !defender.value || !attackerSet.move) {
        return null;
    }

    try {
        // The engine applies whichever of Atk/SpA and Def/SpD the move uses, so invest in both.
        const out = ncp.ncpCalculate({
            gen: engineGen.value,
            move: attackerSet.move,
            attacker: {
                species: speciesCandidates(attacker.value),
                nature: attackerSet.nature,
                ability: attackerSet.ability,
                item: attackerSet.item,
                tera: isChampions.value ? '' : attackerSet.tera,
                invest: { at: attackerSet.invest, sa: attackerSet.invest },
                boosts: { at: attackerSet.boost, sa: attackerSet.boost },
            },
            defender: {
                species: speciesCandidates(defender.value),
                nature: defenderSet.nature,
                ability: defenderSet.ability,
                item: defenderSet.item,
                tera: isChampions.value ? '' : defenderSet.tera,
                invest: { hp: defenderSet.hp, df: defenderSet.defInvest, sd: defenderSet.defInvest },
            },
            field: {
                doubles: field.spread,
                weather: field.weather,
                terrain: field.terrain,
                helpingHand: field.helpingHand,
                screen: field.screen,
                crit: field.crit,
            },
        });

        return { desc: out.text, min: out.minPercent, max: out.maxPercent };
    } catch (e) {
        return { error: e instanceof Error ? e.message : 'This matchup could not be calculated.' };
    }
});

function addToNotes(): void {
    if (!result.value || 'error' in result.value || myId.value === null || theirId.value === null) {
        return;
    }
    emit('addNote', { myLeaguePokemonId: myId.value, opponentLeaguePokemonId: theirId.value, text: result.value.desc });
}

const selectClass = 'h-9 w-full rounded-md border border-input bg-background px-2 text-sm shadow-xs';
const smallLabel = 'mb-1 block text-xs text-muted-foreground';
</script>

<template>
    <section class="space-y-3 rounded-xl border bg-card p-3 sm:p-4" :aria-labelledby="`${uid}-heading`">
        <div>
            <h3 :id="`${uid}-heading`" class="text-sm font-semibold">Damage calculator</h3>
            <p class="text-xs text-muted-foreground">
                Level 50 doubles, using Smogon's calc{{ isChampions ? ' with Champions Stat Points' : '' }}. Moves and abilities come from the
                league's regulation.
            </p>
        </div>

        <p v-if="loadError" class="text-sm text-destructive">{{ loadError }}</p>
        <p v-else-if="myRoster.length === 0 || theirRoster.length === 0" class="text-sm text-muted-foreground">Both teams need drafted Pokémon.</p>
        <template v-else>
            <div class="grid grid-cols-[1fr_auto_1fr] items-end gap-2">
                <div>
                    <Label :class="smallLabel" :for="`${uid}-calc-left`">{{ attackerMine ? 'Your attacker' : 'Your defender' }}</Label>
                    <select :id="`${uid}-calc-left`" v-model.number="myId" :class="selectClass">
                        <option v-for="mon in myRoster" :key="mon.league_pokemon_id" :value="mon.league_pokemon_id">{{ mon.species_label }}</option>
                    </select>
                </div>
                <Button
                    type="button"
                    variant="outline"
                    size="icon"
                    class="size-9"
                    :aria-label="attackerMine ? 'Switch to their attack' : 'Switch to your attack'"
                    :title="attackerMine ? 'You attack. Tap to calc their attack instead.' : 'They attack. Tap to calc your attack instead.'"
                    @click="swapSides"
                >
                    <ArrowLeftRight class="size-4" />
                </Button>
                <div>
                    <Label :class="smallLabel" :for="`${uid}-calc-right`">{{ attackerMine ? 'Their defender' : 'Their attacker' }}</Label>
                    <select :id="`${uid}-calc-right`" v-model.number="theirId" :class="selectClass">
                        <option v-for="mon in theirRoster" :key="mon.league_pokemon_id" :value="mon.league_pokemon_id">
                            {{ mon.species_label }}
                        </option>
                    </select>
                </div>
            </div>

            <div class="grid gap-3 md:grid-cols-2">
                <fieldset class="space-y-2 rounded-lg bg-muted/30 p-2.5">
                    <legend class="px-1 text-xs font-semibold">Attacker: {{ attacker?.species_label }}</legend>
                    <div>
                        <Label :class="smallLabel" :for="`${uid}-calc-move`">Move</Label>
                        <Input :id="`${uid}-calc-move`" v-model="attackerSet.move" :list="`${uid}-calc-move-options`" placeholder="Type a move" />
                        <datalist :id="`${uid}-calc-move-options`">
                            <option v-for="m in attackerData?.moves ?? []" :key="m" :value="m" />
                        </datalist>
                    </div>
                    <div class="grid grid-cols-2 gap-2">
                        <div>
                            <Label :class="smallLabel" :for="`${uid}-calc-a-nature`">Nature</Label>
                            <select :id="`${uid}-calc-a-nature`" v-model="attackerSet.nature" :class="selectClass">
                                <option v-for="n in NATURES" :key="n" :value="n">{{ n }}</option>
                            </select>
                        </div>
                        <div>
                            <Label :class="smallLabel" :for="`${uid}-calc-a-invest`">Attack {{ investLabel }}</Label>
                            <Input :id="`${uid}-calc-a-invest`" v-model.number="attackerSet.invest" type="number" min="0" :max="maxInvest" />
                        </div>
                        <div>
                            <Label :class="smallLabel" :for="`${uid}-calc-a-ability`">Ability</Label>
                            <select :id="`${uid}-calc-a-ability`" v-model="attackerSet.ability" :class="selectClass">
                                <option value="">None</option>
                                <option v-for="a in attackerData?.abilities ?? []" :key="a" :value="a">{{ a }}</option>
                            </select>
                        </div>
                        <div>
                            <Label :class="smallLabel" :for="`${uid}-calc-a-item`">Item</Label>
                            <select :id="`${uid}-calc-a-item`" v-model="attackerSet.item" :class="selectClass">
                                <option value="">None</option>
                                <option v-for="i in itemOptions" :key="i" :value="i">{{ i }}</option>
                            </select>
                        </div>
                        <div>
                            <Label :class="smallLabel" :for="`${uid}-calc-a-boost`">Boost</Label>
                            <select :id="`${uid}-calc-a-boost`" v-model.number="attackerSet.boost" :class="selectClass">
                                <option v-for="b in [-2, -1, 0, 1, 2]" :key="b" :value="b">{{ b > 0 ? `+${b}` : b }}</option>
                            </select>
                        </div>
                        <div v-if="!isChampions">
                            <Label :class="smallLabel" :for="`${uid}-calc-a-tera`">Tera</Label>
                            <select :id="`${uid}-calc-a-tera`" v-model="attackerSet.tera" :class="selectClass">
                                <option value="">Not terastallized</option>
                                <option v-for="t in TYPE_ORDER" :key="t" :value="t">{{ t }}</option>
                            </select>
                        </div>
                    </div>
                </fieldset>

                <fieldset class="space-y-2 rounded-lg bg-muted/30 p-2.5">
                    <legend class="px-1 text-xs font-semibold">Defender: {{ defender?.species_label }}</legend>
                    <div class="grid grid-cols-2 gap-2">
                        <div>
                            <Label :class="smallLabel" :for="`${uid}-calc-d-hp`">HP {{ investLabel }}</Label>
                            <Input :id="`${uid}-calc-d-hp`" v-model.number="defenderSet.hp" type="number" min="0" :max="maxInvest" />
                        </div>
                        <div>
                            <Label :class="smallLabel" :for="`${uid}-calc-d-def`">Defense {{ investLabel }}</Label>
                            <Input :id="`${uid}-calc-d-def`" v-model.number="defenderSet.defInvest" type="number" min="0" :max="maxInvest" />
                        </div>
                        <div>
                            <Label :class="smallLabel" :for="`${uid}-calc-d-nature`">Nature</Label>
                            <select :id="`${uid}-calc-d-nature`" v-model="defenderSet.nature" :class="selectClass">
                                <option v-for="n in NATURES" :key="n" :value="n">{{ n }}</option>
                            </select>
                        </div>
                        <div>
                            <Label :class="smallLabel" :for="`${uid}-calc-d-ability`">Ability</Label>
                            <select :id="`${uid}-calc-d-ability`" v-model="defenderSet.ability" :class="selectClass">
                                <option value="">None</option>
                                <option v-for="a in defenderData?.abilities ?? []" :key="a" :value="a">{{ a }}</option>
                            </select>
                        </div>
                        <div>
                            <Label :class="smallLabel" :for="`${uid}-calc-d-item`">Item</Label>
                            <select :id="`${uid}-calc-d-item`" v-model="defenderSet.item" :class="selectClass">
                                <option value="">None</option>
                                <option v-for="i in itemOptions" :key="i" :value="i">{{ i }}</option>
                            </select>
                        </div>
                        <div v-if="!isChampions">
                            <Label :class="smallLabel" :for="`${uid}-calc-d-tera`">Tera</Label>
                            <select :id="`${uid}-calc-d-tera`" v-model="defenderSet.tera" :class="selectClass">
                                <option value="">Not terastallized</option>
                                <option v-for="t in TYPE_ORDER" :key="t" :value="t">{{ t }}</option>
                            </select>
                        </div>
                    </div>
                    <p class="text-xs text-muted-foreground">Defense {{ investLabel }} go into Def or Sp. Def to match the move.</p>
                </fieldset>
            </div>

            <div class="flex flex-wrap items-center gap-x-4 gap-y-2 text-xs">
                <select v-model="field.weather" class="h-8 rounded-md border border-input bg-background px-2" aria-label="Weather">
                    <option value="">No weather</option>
                    <option v-for="w in ['Sun', 'Rain', 'Sand', 'Snow']" :key="w" :value="w">{{ w }}</option>
                </select>
                <select v-model="field.terrain" class="h-8 rounded-md border border-input bg-background px-2" aria-label="Terrain">
                    <option value="">No terrain</option>
                    <option v-for="t in ['Electric', 'Grassy', 'Psychic', 'Misty']" :key="t" :value="t">{{ t }} Terrain</option>
                </select>
                <label class="flex items-center gap-1.5"
                    ><input v-model="field.spread" type="checkbox" class="size-3.5 accent-primary" /> Doubles (spread)</label
                >
                <label class="flex items-center gap-1.5"
                    ><input v-model="field.helpingHand" type="checkbox" class="size-3.5 accent-primary" /> Helping Hand</label
                >
                <label class="flex items-center gap-1.5"
                    ><input v-model="field.screen" type="checkbox" class="size-3.5 accent-primary" /> Screen up</label
                >
                <label class="flex items-center gap-1.5"
                    ><input v-model="field.crit" type="checkbox" class="size-3.5 accent-primary" /> Critical hit</label
                >
            </div>

            <div class="rounded-lg border bg-background p-2.5" aria-live="polite">
                <p v-if="!engine" class="text-sm text-muted-foreground">Loading calculator…</p>
                <p v-else-if="!result" class="text-sm text-muted-foreground">Pick a move to see the damage.</p>
                <p v-else-if="'error' in result" class="text-sm text-destructive">{{ result.error }}</p>
                <template v-else>
                    <p class="font-display text-lg font-semibold tabular-nums">{{ result.min }} – {{ result.max }}%</p>
                    <div class="relative mt-1 h-2 overflow-hidden rounded-full bg-muted">
                        <div class="absolute inset-y-0 left-0 bg-primary/40" :style="{ width: `${Math.min(100, result.max)}%` }" />
                        <div class="absolute inset-y-0 left-0 bg-primary" :style="{ width: `${Math.min(100, result.min)}%` }" />
                    </div>
                    <p class="mt-2 text-xs break-words text-muted-foreground">{{ result.desc }}</p>
                    <Button type="button" variant="secondary" size="sm" class="mt-2 gap-1.5" @click="addToNotes">
                        <NotebookPen class="size-4" /> Add to calc notes
                    </Button>
                </template>
            </div>
        </template>
    </section>
</template>
