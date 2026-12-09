<script setup lang="ts">
import CoverageDefensiveTable from '@/components/coverage/CoverageDefensiveTable.vue';
import { type CoverageSlot } from '@/components/coverage/coverageTypes';
import TypeChip from '@/components/coverage/TypeChip.vue';
import LeagueDetailLayout from '@/components/league/LeagueDetailLayout.vue';
import MatchPrepSpeedTiers from '@/components/match-prep/MatchPrepSpeedTiers.vue';
import MatchPrepSupportGrid from '@/components/match-prep/MatchPrepSupportGrid.vue';
import type { DraftMon } from '@/components/match-prep/matchPrepTypes';
import PageHeader from '@/components/PageHeader.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { onPokemonSpriteError, resolvePokemonSprite } from '@/lib/pokemonSprite';
import type { SpeedStatSystem } from '@/lib/speedTiers';
import { TYPE_ORDER } from '@/lib/typeEffectiveness';
import { cn } from '@/lib/utils';
import { type AppPageProps } from '@/types';
import { Head, router, useForm, usePage } from '@inertiajs/vue3';
import { ListPlus, Minus, Plus, Save, Trash2 } from 'lucide-vue-next';
import { computed, ref, watch } from 'vue';

type PoolStatus = 'available' | 'mine' | 'taken' | 'banned';

interface PlannerMon extends DraftMon {
    status: PoolStatus;
}

interface Plan {
    id: number;
    name: string;
    league_pokemon_ids: number[];
    notes: string | null;
    updated_at: string | null;
}

const props = defineProps<{
    leagueShell: InstanceType<typeof LeagueDetailLayout>['$props'];
    team_id: number;
    pool: PlannerMon[];
    budget: { points: number; minimum_picks: number; maximum_picks: number | null };
    plans: Plan[];
    max_plans: number;
    speed_stat_system: SpeedStatSystem;
    selected_plan_id: number | null;
}>();

const page = usePage<AppPageProps>();
const flashSuccess = computed(() => page.props.flash?.success ?? null);

const monById = computed(() => new Map(props.pool.map((m) => [m.league_pokemon_id, m])));
const myDraftedIds = computed(() => props.pool.filter((m) => m.status === 'mine').map((m) => m.league_pokemon_id));

/** The plan being edited; null while drafting a new, unsaved plan. */
const activePlanId = ref<number | null>(null);

const form = useForm({
    name: '',
    league_pokemon_ids: [] as number[],
    notes: '' as string | null,
});

function loadPlan(plan: Plan | null): void {
    activePlanId.value = plan?.id ?? null;
    form.defaults({
        name: plan?.name ?? `Plan ${props.plans.length + 1}`,
        league_pokemon_ids: plan ? [...plan.league_pokemon_ids] : [...myDraftedIds.value],
        notes: plan?.notes ?? '',
    });
    form.reset();
    form.clearErrors();
    confirmingDelete.value = false;
}

const confirmingDelete = ref(false);

function initialPlan(): Plan | null {
    return props.plans.find((p) => p.id === props.selected_plan_id) ?? props.plans[0] ?? null;
}

loadPlan(initialPlan());

watch(
    () => props.plans,
    () => {
        const current = props.plans.find((p) => p.id === (props.selected_plan_id ?? activePlanId.value));
        if (current) {
            loadPlan(current);
        } else if (activePlanId.value !== null) {
            loadPlan(props.plans[0] ?? null);
        }
    },
);

function onPlanChange(event: Event): void {
    const value = (event.target as HTMLSelectElement).value;
    loadPlan(value === 'new' ? null : (props.plans.find((p) => p.id === Number(value)) ?? null));
}

const planMons = computed<PlannerMon[]>(() =>
    form.league_pokemon_ids.map((id) => monById.value.get(id)).filter((m): m is PlannerMon => m !== undefined),
);
const pointsUsed = computed(() => planMons.value.reduce((sum, m) => sum + m.cost, 0));
const pointsLeft = computed(() => props.budget.points - pointsUsed.value);
const overBudget = computed(() => props.budget.points > 0 && pointsLeft.value < 0);
const unavailableInPlan = computed(() => planMons.value.filter((m) => m.status === 'taken' || m.status === 'banned'));
const picksLabel = computed(() => {
    const { minimum_picks: min, maximum_picks: max } = props.budget;
    if (max !== null && max > 0) {
        return min > 0 && min !== max ? `${min}–${max} picks` : `${max} picks`;
    }

    return min > 0 ? `at least ${min} picks` : null;
});

function inPlan(mon: PlannerMon): boolean {
    return form.league_pokemon_ids.includes(mon.league_pokemon_id);
}

function togglePlanMon(mon: PlannerMon): void {
    if (inPlan(mon)) {
        form.league_pokemon_ids = form.league_pokemon_ids.filter((id) => id !== mon.league_pokemon_id);
    } else if (mon.status === 'available' || mon.status === 'mine') {
        form.league_pokemon_ids = [...form.league_pokemon_ids, mon.league_pokemon_id];
    }
}

// Pool browser filters
const search = ref('');
const typeFilter = ref('');
const affordableOnly = ref(false);
const showUnavailable = ref(false);

const filteredPool = computed(() => {
    const term = search.value.trim().toLowerCase();

    return props.pool.filter((mon) => {
        if (!showUnavailable.value && (mon.status === 'taken' || mon.status === 'banned')) {
            return false;
        }
        if (term && !mon.species_label.toLowerCase().includes(term) && !(mon.nickname_label ?? '').toLowerCase().includes(term)) {
            return false;
        }
        if (typeFilter.value && mon.type1 !== typeFilter.value && mon.type2 !== typeFilter.value) {
            return false;
        }
        if (affordableOnly.value && !inPlan(mon) && props.budget.points > 0 && mon.cost > pointsLeft.value) {
            return false;
        }

        return true;
    });
});

const coverageSlots = computed<CoverageSlot[]>(() =>
    planMons.value
        .filter((m) => m.type1)
        .map((m) => ({
            pokedexId: null,
            label: m.species_label,
            spriteUrl: m.sprite_url,
            type1: m.type1 ?? '',
            type2: m.type2 && m.type2 !== '-' ? m.type2 : '',
            teraType: '',
            learnset: [],
            moveIds: [null, null, null, null],
            loadingLearnset: false,
        })),
);

function save(asNew: boolean): void {
    const options = { preserveScroll: true };
    if (activePlanId.value === null || asNew) {
        form.transform((data) => ({ ...data, name: asNew && activePlanId.value !== null ? `${data.name} (copy)`.slice(0, 60) : data.name })).post(
            route('leagues.draft-planner.store', { league: props.leagueShell.league.id }),
            options,
        );
    } else {
        form.transform((data) => data).put(
            route('leagues.draft-planner.update', { league: props.leagueShell.league.id, plan: activePlanId.value }),
            options,
        );
    }
}

function deletePlan(): void {
    if (activePlanId.value === null) {
        return;
    }
    if (!confirmingDelete.value) {
        confirmingDelete.value = true;

        return;
    }
    router.delete(route('leagues.draft-planner.destroy', { league: props.leagueShell.league.id, plan: activePlanId.value }), {
        preserveScroll: true,
        onSuccess: () => loadPlan(props.plans[0] ?? null),
    });
}

const copying = ref(false);
function copyToWishlist(): void {
    if (activePlanId.value === null) {
        return;
    }
    router.post(
        route('leagues.draft-planner.wishlist', { league: props.leagueShell.league.id, plan: activePlanId.value }),
        {},
        { preserveScroll: true, onStart: () => (copying.value = true), onFinish: () => (copying.value = false) },
    );
}

const selectClass = 'h-10 w-full rounded-md border border-input bg-background px-2 text-sm shadow-xs md:h-9';
const textareaClass = cn(
    'flex min-h-[4rem] w-full rounded-md border border-input bg-background px-3 py-2 text-sm shadow-xs outline-none placeholder:text-muted-foreground dark:bg-input/30',
    'focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50',
);

const statusLabel: Record<PoolStatus, string | null> = { available: null, mine: 'Drafted', taken: 'Taken', banned: 'Banned' };
</script>

<template>
    <LeagueDetailLayout v-bind="{ ...leagueShell, section: 'draft' }">
        <Head :title="`Draft planner · ${leagueShell.league.name}`" />

        <div class="space-y-4 pb-20 md:pb-6">
            <PageHeader as="h2" eyebrow="Prepare" title="Draft planner">
                Build "what if" rosters from this league's pool and check budget, type coverage, speed and support before you pick. Plans are private
                to you.
            </PageHeader>

            <div
                v-if="flashSuccess"
                class="rounded-lg border border-green-200 bg-green-50 px-4 py-3 text-sm text-green-800 dark:border-green-800 dark:bg-green-950/40 dark:text-green-300"
                role="status"
            >
                {{ flashSuccess }}
            </div>

            <div class="grid gap-4 lg:grid-cols-[minmax(0,3fr)_minmax(0,2fr)]">
                <!-- Pool browser -->
                <section class="min-w-0 rounded-xl border bg-card p-3 sm:p-4" aria-labelledby="planner-pool">
                    <h3 id="planner-pool" class="text-sm font-semibold">League pool</h3>
                    <div class="mt-2 grid gap-2 sm:grid-cols-[minmax(0,1fr)_10rem]">
                        <Input v-model="search" type="search" placeholder="Search Pokémon" aria-label="Search Pokémon" />
                        <select v-model="typeFilter" :class="selectClass" aria-label="Filter by type">
                            <option value="">All types</option>
                            <option v-for="t in TYPE_ORDER" :key="t" :value="t">{{ t }}</option>
                        </select>
                    </div>
                    <div class="mt-2 flex flex-wrap gap-x-4 gap-y-1 text-xs text-muted-foreground">
                        <label class="flex items-center gap-1.5"
                            ><input v-model="affordableOnly" type="checkbox" class="size-3.5 accent-primary" /> Only what I can afford</label
                        >
                        <label class="flex items-center gap-1.5"
                            ><input v-model="showUnavailable" type="checkbox" class="size-3.5 accent-primary" /> Show taken and banned</label
                        >
                    </div>

                    <p v-if="filteredPool.length === 0" class="mt-4 text-sm text-muted-foreground">No Pokémon match these filters.</p>
                    <ul v-else class="mt-3 max-h-[32rem] space-y-1 overflow-y-auto pr-1">
                        <li
                            v-for="mon in filteredPool"
                            :key="mon.league_pokemon_id"
                            class="flex items-center gap-2 rounded-lg p-1.5"
                            :class="inPlan(mon) ? 'bg-primary/10' : 'bg-muted/40'"
                        >
                            <img
                                :src="resolvePokemonSprite({ name: mon.species_label.toLowerCase(), sprite_url: mon.sprite_url })"
                                :alt="mon.species_label"
                                class="size-9 shrink-0 object-contain"
                                loading="lazy"
                                @error="onPokemonSpriteError($event, mon.species_label)"
                            />
                            <div class="min-w-0 flex-1">
                                <p class="flex items-center gap-1.5 truncate text-sm font-medium">
                                    {{ mon.species_label }}
                                    <span
                                        v-if="statusLabel[mon.status]"
                                        class="rounded px-1 text-[0.65rem] font-semibold uppercase"
                                        :class="mon.status === 'mine' ? 'bg-primary/15 text-primary' : 'bg-muted text-muted-foreground'"
                                        >{{ statusLabel[mon.status] }}</span
                                    >
                                </p>
                                <p class="flex flex-wrap items-center gap-0.5 text-xs text-muted-foreground">
                                    <TypeChip v-if="mon.type1" :type="mon.type1" />
                                    <TypeChip v-if="mon.type2 && mon.type2 !== '-'" :type="mon.type2" />
                                    <span v-if="mon.base_speed" class="ml-1 tabular-nums">Spe {{ mon.base_speed }}</span>
                                </p>
                            </div>
                            <span class="shrink-0 text-sm font-semibold tabular-nums">{{ mon.cost }}</span>
                            <Button
                                type="button"
                                size="icon"
                                :variant="inPlan(mon) ? 'secondary' : 'outline'"
                                class="size-9 shrink-0"
                                :disabled="!inPlan(mon) && (mon.status === 'taken' || mon.status === 'banned')"
                                :aria-label="inPlan(mon) ? `Remove ${mon.species_label} from plan` : `Add ${mon.species_label} to plan`"
                                @click="togglePlanMon(mon)"
                            >
                                <Minus v-if="inPlan(mon)" class="size-4" />
                                <Plus v-else class="size-4" />
                            </Button>
                        </li>
                    </ul>
                </section>

                <!-- Plan -->
                <section class="min-w-0 space-y-3 rounded-xl border bg-card p-3 sm:p-4" aria-labelledby="planner-plan">
                    <div class="flex items-end gap-2">
                        <div class="min-w-0 flex-1 space-y-1">
                            <Label for="planner-select" class="text-xs text-muted-foreground">Plan</Label>
                            <select id="planner-select" :class="selectClass" :value="activePlanId ?? 'new'" @change="onPlanChange">
                                <option v-for="p in plans" :key="p.id" :value="p.id">{{ p.name }}</option>
                                <option v-if="plans.length < max_plans" value="new">+ New plan</option>
                            </select>
                        </div>
                    </div>
                    <div class="space-y-1">
                        <Label for="planner-name" class="text-xs text-muted-foreground">Name</Label>
                        <Input id="planner-name" v-model="form.name" maxlength="60" />
                        <p v-if="form.errors.name" class="text-xs text-destructive">{{ form.errors.name }}</p>
                    </div>

                    <div id="planner-plan" class="rounded-lg bg-muted/40 p-2.5">
                        <div class="flex flex-wrap items-baseline justify-between gap-2 text-sm">
                            <span>
                                <span class="font-semibold tabular-nums" :class="overBudget ? 'text-destructive' : ''">{{ pointsUsed }}</span>
                                <span v-if="budget.points > 0" class="text-muted-foreground tabular-nums"> / {{ budget.points }} pts</span>
                                <span v-else class="text-muted-foreground"> pts</span>
                            </span>
                            <span class="text-xs text-muted-foreground tabular-nums">
                                {{ planMons.length }} Pokémon<template v-if="picksLabel"> · {{ picksLabel }}</template>
                            </span>
                        </div>
                        <div v-if="budget.points > 0" class="mt-1.5 h-2 overflow-hidden rounded-full bg-muted">
                            <div
                                class="h-full rounded-full transition-all"
                                :class="overBudget ? 'bg-destructive' : 'bg-primary'"
                                :style="{ width: `${Math.min(100, (pointsUsed / budget.points) * 100)}%` }"
                            />
                        </div>
                        <p v-if="budget.points > 0" class="mt-1 text-xs" :class="overBudget ? 'text-destructive' : 'text-muted-foreground'">
                            {{ overBudget ? `${-pointsLeft} pts over budget` : `${pointsLeft} pts left` }}
                        </p>
                    </div>

                    <p v-if="planMons.length === 0" class="text-sm text-muted-foreground">Add Pokémon from the pool to start this plan.</p>
                    <ul v-else class="space-y-1">
                        <li v-for="mon in planMons" :key="mon.league_pokemon_id" class="flex items-center gap-2 rounded-lg bg-muted/40 p-1">
                            <img
                                :src="resolvePokemonSprite({ name: mon.species_label.toLowerCase(), sprite_url: mon.sprite_url })"
                                :alt="mon.species_label"
                                class="size-8 shrink-0 object-contain"
                                loading="lazy"
                                @error="onPokemonSpriteError($event, mon.species_label)"
                            />
                            <span class="min-w-0 flex-1 truncate text-sm">{{ mon.species_label }}</span>
                            <span
                                v-if="mon.status === 'taken' || mon.status === 'banned'"
                                class="rounded bg-destructive/10 px-1 text-[0.65rem] font-semibold text-destructive uppercase"
                                >{{ statusLabel[mon.status] }}</span
                            >
                            <span class="text-sm font-semibold tabular-nums">{{ mon.cost }}</span>
                            <Button
                                type="button"
                                variant="ghost"
                                size="icon"
                                class="size-8"
                                :aria-label="`Remove ${mon.species_label}`"
                                @click="togglePlanMon(mon)"
                            >
                                <Minus class="size-4" />
                            </Button>
                        </li>
                    </ul>
                    <p v-if="unavailableInPlan.length" class="text-xs text-destructive">
                        {{ unavailableInPlan.length === 1 ? '1 Pokémon in this plan is' : `${unavailableInPlan.length} Pokémon in this plan are` }}
                        no longer available.
                    </p>
                    <p v-if="form.errors.league_pokemon_ids" class="text-xs text-destructive">{{ form.errors.league_pokemon_ids }}</p>

                    <div class="space-y-1">
                        <Label for="planner-notes" class="text-xs text-muted-foreground">Notes</Label>
                        <textarea
                            id="planner-notes"
                            v-model="form.notes"
                            :class="textareaClass"
                            rows="3"
                            maxlength="2000"
                            placeholder="Backup picks, who to target early…"
                        />
                    </div>

                    <div class="flex flex-wrap gap-2">
                        <Button
                            type="button"
                            class="gap-1.5"
                            :disabled="form.processing || (activePlanId !== null && !form.isDirty)"
                            @click="save(false)"
                        >
                            <Save class="size-4" /> {{ activePlanId === null ? 'Save plan' : 'Save changes' }}
                        </Button>
                        <Button
                            v-if="activePlanId !== null && plans.length < max_plans"
                            type="button"
                            variant="outline"
                            :disabled="form.processing"
                            @click="save(true)"
                            >Save as copy</Button
                        >
                        <Button
                            v-if="activePlanId !== null"
                            type="button"
                            variant="outline"
                            class="gap-1.5"
                            :disabled="copying || form.isDirty"
                            :title="form.isDirty ? 'Save your changes first' : 'Add this plan\'s available Pokémon to your draft wishlist'"
                            @click="copyToWishlist"
                        >
                            <ListPlus class="size-4" /> Add to wishlist
                        </Button>
                        <Button v-if="activePlanId !== null" type="button" variant="ghost" class="gap-1.5 text-destructive" @click="deletePlan">
                            <Trash2 class="size-4" /> {{ confirmingDelete ? 'Confirm delete' : 'Delete' }}
                        </Button>
                    </div>
                    <p v-if="form.isDirty && activePlanId !== null" class="text-xs text-amber-600 dark:text-amber-400">Unsaved changes</p>
                </section>
            </div>

            <template v-if="planMons.length">
                <section class="rounded-xl border bg-card p-3 sm:p-4" aria-labelledby="planner-coverage">
                    <h3 id="planner-coverage" class="mb-2 text-sm font-semibold">Defensive type chart</h3>
                    <CoverageDefensiveTable :team="coverageSlots" :type-options="[...TYPE_ORDER]" />
                </section>
                <div class="grid gap-4 xl:grid-cols-[minmax(0,3fr)_minmax(0,2fr)]">
                    <MatchPrepSpeedTiers :my-roster="planMons" :their-roster="[]" :system="speed_stat_system" />
                    <MatchPrepSupportGrid :my-roster="planMons" :their-roster="[]" />
                </div>
            </template>
        </div>
    </LeagueDetailLayout>
</template>
