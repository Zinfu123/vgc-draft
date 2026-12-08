<script setup lang="ts">
import EmptyState from '@/components/EmptyState.vue';
import PageHeader from '@/components/PageHeader.vue';
import type { LeagueDetailSection } from '@/components/league/LeagueDetailLayout.vue';
import LeagueDetailLayout from '@/components/league/LeagueDetailLayout.vue';
import TradeConfirmDialog from '@/components/trade/TradeConfirmDialog.vue';
import TradeHistoryItem from '@/components/trade/TradeHistoryItem.vue';
import TradePokemonTile from '@/components/trade/TradePokemonTile.vue';
import TradeRequestCard from '@/components/trade/TradeRequestCard.vue';
import TradeSwap from '@/components/trade/TradeSwap.vue';
import {
    leaguePokemonToMon,
    tradePokemonToMon,
    type FreeAgentPokemon,
    type Trade,
    type TradeMon,
    type TradeTeam,
    type TradeWindow,
} from '@/components/trade/tradeTypes';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Head, router, useForm, usePage } from '@inertiajs/vue3';
import { AlertTriangle, ArrowLeftRight, History, Inbox, Lock, Search } from 'lucide-vue-next';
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
    teams: TradeTeam[];
    draft: Draft | null;
    adminFlag: boolean | number;
    matchConfig: MatchConfig | null;
    userTeam: TradeTeam | null;
    leagueTeams: TradeTeam[];
    trades: Trade[];
    leagueTradeHistory: Trade[];
    freeAgencyPool: FreeAgentPokemon[];
    tradeWindow?: TradeWindow;
}>();

const page = usePage();
const currentUser = page.props.auth.user as { discord_id?: string | null } | null;

const closedReason = computed(() => props.tradeWindow?.closed_reason ?? null);
const isTradingOpen = computed(() => closedReason.value === null);

const deadline = computed(() => (props.tradeWindow?.deadline_at ? new Date(props.tradeWindow.deadline_at) : null));
const deadlineLabel = computed(() =>
    deadline.value
        ? deadline.value.toLocaleString([], { weekday: 'short', month: 'short', day: 'numeric', hour: 'numeric', minute: '2-digit' })
        : 'None set',
);
const deadlineRelative = computed(() => {
    if (!deadline.value) {
        return null;
    }

    const days = Math.round((deadline.value.getTime() - Date.now()) / 86_400_000);

    if (days < 0) {
        return 'passed';
    }

    if (days === 0) {
        return 'today';
    }

    return days === 1 ? 'in 1 day' : `in ${days} days`;
});

/** Errors that belong to no single field (phase, deadline, Discord, trade response) and would otherwise go unseen. */
const generalErrors = computed(() => {
    const errors = page.props.errors as Record<string, string>;

    return [...new Set(['league_id', 'discord', 'trade'].map((key) => errors[key]).filter((message): message is string => Boolean(message)))];
});

type Builder = 'none' | 'team' | 'free-agency';
const builder = ref<Builder>('none');
const selectedTargetTeamId = ref<number | null>(null);

const tradeForm = useForm({
    target_team_id: null as number | null,
    offered_pokemon_ids: [] as number[],
    offered_draft_points: 0,
    requested_pokemon_ids: [] as number[],
});

const faForm = useForm({
    offered_pokemon_ids: [] as number[],
    requested_pokemon_ids: [] as number[],
});

function openBuilder(next: Builder): void {
    closeBuilder();
    builder.value = next;
}

function closeBuilder(): void {
    builder.value = 'none';
    tradeForm.reset();
    tradeForm.clearErrors();
    faForm.reset();
    faForm.clearErrors();
    selectedTargetTeamId.value = null;
}

function toggleId(list: number[], id: number): void {
    const index = list.indexOf(id);

    if (index === -1) {
        list.push(id);
    } else {
        list.splice(index, 1);
    }
}

const userMons = computed<TradeMon[]>(() => (props.userTeam?.pokemon ?? []).map(leaguePokemonToMon));

// ── Team trade ──────────────────────────────────────────────────────────────

const selectedTargetTeam = computed(() => props.leagueTeams.find((t) => t.id === selectedTargetTeamId.value) ?? null);
const targetMons = computed<TradeMon[]>(() => (selectedTargetTeam.value?.pokemon ?? []).map(leaguePokemonToMon));

function onTargetTeamChange(): void {
    tradeForm.target_team_id = selectedTargetTeamId.value;
    tradeForm.requested_pokemon_ids = [];
}

const teamGive = computed(() => userMons.value.filter((m) => tradeForm.offered_pokemon_ids.includes(m.id)));
const teamGet = computed(() => targetMons.value.filter((m) => tradeForm.requested_pokemon_ids.includes(m.id)));

const teamTradeValid = computed(() => {
    const offeredPoints = tradeForm.offered_draft_points ?? 0;
    const hasOffer = tradeForm.offered_pokemon_ids.length > 0 || offeredPoints > 0;
    const hasRequest = tradeForm.requested_pokemon_ids.length > 0;

    return hasOffer && hasRequest && offeredPoints <= (props.userTeam?.draft_points ?? 0);
});

function submitTrade(): void {
    tradeForm.post(route('leagues.trades.create', { league: props.league.id }), {
        preserveScroll: true,
        onSuccess: () => closeBuilder(),
    });
}

// ── Free agency ─────────────────────────────────────────────────────────────

const poolSearch = ref('');
const poolType = ref('');

const poolTypes = computed(() => [...new Set(props.freeAgencyPool.flatMap((p) => [p.type1, p.type2]).filter((t): t is string => Boolean(t)))].sort());

const filteredPool = computed<TradeMon[]>(() => {
    const query = poolSearch.value.trim().toLowerCase().replace(/\s+/g, '-');

    return props.freeAgencyPool
        .filter((p) => query === '' || p.name.toLowerCase().includes(query) || faForm.requested_pokemon_ids.includes(p.id))
        .filter(
            (p) => poolType.value === '' || p.type1 === poolType.value || p.type2 === poolType.value || faForm.requested_pokemon_ids.includes(p.id),
        )
        .map((p) => ({ id: p.id, name: p.name, sprite_url: p.sprite_url, cost: p.cost }));
});

const faGive = computed(() => userMons.value.filter((m) => faForm.offered_pokemon_ids.includes(m.id)));
const faGet = computed<TradeMon[]>(() =>
    props.freeAgencyPool
        .filter((p) => faForm.requested_pokemon_ids.includes(p.id))
        .map((p) => ({ id: p.id, name: p.name, sprite_url: p.sprite_url, cost: p.cost })),
);

const offeredCostSum = computed(() => faGive.value.reduce((sum, m) => sum + (m.cost ?? 0), 0));
const requestedPoolCostSum = computed(() => faGet.value.reduce((sum, m) => sum + (m.cost ?? 0), 0));
const faTradeTokenCost = computed(() => faForm.requested_pokemon_ids.length);
const faPointsShortfall = computed(() => Math.max(0, requestedPoolCostSum.value - offeredCostSum.value));
/** Draft points returned when the dropped Pokémon cost more than the pickups. */
const faPointsRefund = computed(() => Math.max(0, offeredCostSum.value - requestedPoolCostSum.value));
const faCanCoverShortfall = computed(() => faPointsShortfall.value === 0 || (props.userTeam?.draft_points ?? 0) >= faPointsShortfall.value);
const faHasEnoughTrades = computed(() => faTradeTokenCost.value <= (props.userTeam?.trades ?? 0));
const faTradeValid = computed(() => faForm.requested_pokemon_ids.length > 0 && faCanCoverShortfall.value && faHasEnoughTrades.value);

const faConfirmOpen = ref(false);

function submitFaTrade(): void {
    faForm.post(route('leagues.trades.free-agency', { league: props.league.id }), {
        preserveScroll: true,
        onSuccess: () => {
            faConfirmOpen.value = false;
            closeBuilder();
        },
        onError: () => {
            faConfirmOpen.value = false;
        },
    });
}

// ── Requests ────────────────────────────────────────────────────────────────

const incomingTrades = computed(() =>
    props.trades.filter((t) => t.counterparty === 'team' && t.target_team_id === props.userTeam?.id && t.status === 'pending'),
);

const outgoingTrades = computed(() =>
    props.trades.filter((t) => t.counterparty === 'team' && t.requesting_team_id === props.userTeam?.id && t.status === 'pending'),
);

const pendingCount = computed(() => incomingTrades.value.length + outgoingTrades.value.length);

const respondingTradeId = ref<number | null>(null);
const tradeToAccept = ref<Trade | null>(null);
const acceptConfirmOpen = computed({
    get: () => tradeToAccept.value !== null,
    set: (open: boolean) => {
        if (!open) {
            tradeToAccept.value = null;
        }
    },
});

const acceptGive = computed(() => (tradeToAccept.value?.requested_pokemon ?? []).map(tradePokemonToMon));
const acceptGet = computed(() => (tradeToAccept.value?.offered_pokemon ?? []).map(tradePokemonToMon));
const acceptGetPoints = computed(() => Math.max(0, -(tradeToAccept.value?.draft_points_delta ?? 0)));

function respondToTrade(trade: Trade, response: 'accepted' | 'declined' | 'cancelled'): void {
    respondingTradeId.value = trade.id;
    router.put(
        route('leagues.trades.respond', { league: props.league.id, trade: trade.id }),
        { response },
        {
            preserveScroll: true,
            onFinish: () => {
                respondingTradeId.value = null;
                tradeToAccept.value = null;
            },
        },
    );
}

// ── History ─────────────────────────────────────────────────────────────────

const historyFilter = ref<'all' | 'mine'>('all');

const filteredHistory = computed(() => {
    if (historyFilter.value === 'all' || !props.userTeam) {
        return props.leagueTradeHistory;
    }

    const teamId = props.userTeam.id;

    return props.leagueTradeHistory.filter((t) => t.requesting_team_id === teamId || t.target_team_id === teamId);
});

const historyByDay = computed(() => {
    const groups: { label: string; trades: Trade[] }[] = [];

    for (const trade of filteredHistory.value) {
        const label = new Date(trade.created_at).toLocaleDateString([], { weekday: 'short', month: 'short', day: 'numeric', year: 'numeric' });
        const last = groups[groups.length - 1];

        if (last && last.label === label) {
            last.trades.push(trade);
        } else {
            groups.push({ label, trades: [trade] });
        }
    }

    return groups;
});

const segmentClass = (active: boolean): string =>
    active ? 'bg-background text-foreground shadow-sm' : 'text-muted-foreground hover:text-foreground';

/** On phones the summary bar sits above the league bottom tab bar. */
const stickySummaryClass = 'sticky bottom-[calc(4.25rem+env(safe-area-inset-bottom))] z-20 md:static';
</script>

<template>
    <LeagueDetailLayout :league="league" section="trades" :teams="teams" :draft="draft" :adminFlag="adminFlag" :matchConfig="matchConfig">
        <Head :title="`Trades · ${league.name}`" />

        <div class="flex flex-col gap-6">
            <PageHeader as="h2" eyebrow="Trades" title="Trades" :icon="ArrowLeftRight">
                <template v-if="userTeam">Trade Pokémon with other coaches or swap with the free agency pool.</template>
                <template v-else>Every trade made in this league.</template>
                <template v-if="userTeam && isTradingOpen && builder === 'none'" #actions>
                    <Button @click="openBuilder('team')">Trade with a team</Button>
                    <Button variant="secondary" @click="openBuilder('free-agency')">Free agency</Button>
                </template>
            </PageHeader>

            <!-- Trading closed -->
            <div v-if="closedReason" class="flex items-start gap-3 rounded-xl border border-border bg-muted/40 px-4 py-3 text-sm">
                <Lock class="mt-0.5 size-4 shrink-0 text-muted-foreground" aria-hidden="true" />
                <p><span class="font-semibold">Trading is closed.</span> {{ closedReason }}</p>
            </div>

            <!-- Discord not linked -->
            <div
                v-if="userTeam && !currentUser?.discord_id"
                class="flex items-start gap-3 rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-800 dark:border-amber-800 dark:bg-amber-950/40 dark:text-amber-300"
            >
                <AlertTriangle class="mt-0.5 size-4 shrink-0" aria-hidden="true" />
                <span>
                    Connect your Discord account before you send trade requests.
                    <a :href="route('profile.edit')" class="font-semibold underline underline-offset-2 hover:no-underline">Open profile settings</a>
                </span>
            </div>

            <!-- Errors with no field of their own -->
            <div
                v-if="generalErrors.length > 0"
                class="flex items-start gap-3 rounded-xl border border-destructive/40 bg-destructive/10 px-4 py-3 text-sm text-destructive"
                role="alert"
            >
                <AlertTriangle class="mt-0.5 size-4 shrink-0" aria-hidden="true" />
                <ul class="space-y-0.5">
                    <li v-for="message in generalErrors" :key="message">{{ message }}</li>
                </ul>
            </div>

            <!-- Status strip -->
            <dl v-if="userTeam" class="grid grid-cols-3 gap-2 sm:max-w-xl">
                <div class="rounded-xl border border-border/80 bg-card px-3 py-2.5">
                    <dt class="text-[11px] font-medium tracking-wide text-muted-foreground uppercase">Trades left</dt>
                    <dd class="font-display text-xl font-semibold tabular-nums">{{ userTeam.trades }}</dd>
                </div>
                <div class="rounded-xl border border-border/80 bg-card px-3 py-2.5">
                    <dt class="text-[11px] font-medium tracking-wide text-muted-foreground uppercase">Draft points</dt>
                    <dd class="font-display text-xl font-semibold tabular-nums">{{ userTeam.draft_points }}</dd>
                </div>
                <div class="rounded-xl border border-border/80 bg-card px-3 py-2.5">
                    <dt class="text-[11px] font-medium tracking-wide text-muted-foreground uppercase">Deadline</dt>
                    <dd class="text-sm leading-tight font-semibold">
                        {{ deadlineLabel }}
                        <span v-if="deadlineRelative" class="block text-xs font-normal text-muted-foreground">{{ deadlineRelative }}</span>
                    </dd>
                </div>
            </dl>

            <!-- Team trade builder -->
            <section v-if="builder === 'team' && userTeam" class="flex flex-col gap-5 rounded-xl border border-border bg-card p-4 shadow-sm sm:p-6">
                <div class="flex items-center justify-between gap-2">
                    <h3 class="font-display text-lg font-semibold">New trade request</h3>
                    <Button variant="ghost" size="sm" @click="closeBuilder">Cancel</Button>
                </div>

                <div class="grid gap-1.5 sm:max-w-sm">
                    <label for="trade-target-team" class="text-sm font-medium">Trade with</label>
                    <select
                        id="trade-target-team"
                        v-model="selectedTargetTeamId"
                        class="rounded-md border border-input bg-background px-3 py-2 text-sm focus:ring-2 focus:ring-ring focus:outline-none"
                        @change="onTargetTeamChange"
                    >
                        <option :value="null" disabled>Choose a team…</option>
                        <option v-for="team in leagueTeams" :key="team.id" :value="team.id">
                            {{ team.name }} ({{ team.coach }}) · {{ team.trades }} trade{{ team.trades === 1 ? '' : 's' }} left
                        </option>
                    </select>
                    <p v-if="tradeForm.errors.target_team_id" class="text-sm text-destructive">{{ tradeForm.errors.target_team_id }}</p>
                </div>

                <div v-if="selectedTargetTeam" class="grid gap-6 lg:grid-cols-2">
                    <div class="flex flex-col gap-2">
                        <p class="text-sm font-medium">You give</p>
                        <p v-if="tradeForm.errors.offered_pokemon_ids" class="text-sm text-destructive">{{ tradeForm.errors.offered_pokemon_ids }}</p>
                        <div class="grid grid-cols-4 gap-1.5 sm:grid-cols-5">
                            <TradePokemonTile
                                v-for="mon in userMons"
                                :key="mon.id"
                                :mon="mon"
                                :selected="tradeForm.offered_pokemon_ids.includes(mon.id)"
                                @toggle="toggleId(tradeForm.offered_pokemon_ids, $event)"
                            />
                        </div>
                        <p v-if="userMons.length === 0" class="text-sm text-muted-foreground">No Pokémon on your team.</p>
                        <div class="mt-1 flex flex-wrap items-center gap-2">
                            <label class="text-sm font-medium" for="offered_draft_points">Add draft points</label>
                            <Input
                                id="offered_draft_points"
                                v-model.number="tradeForm.offered_draft_points"
                                type="number"
                                min="0"
                                :max="userTeam.draft_points"
                                class="w-24"
                                placeholder="0"
                            />
                            <span class="text-xs text-muted-foreground">of {{ userTeam.draft_points }}</span>
                        </div>
                        <p v-if="tradeForm.errors.offered_draft_points" class="text-sm text-destructive">
                            {{ tradeForm.errors.offered_draft_points }}
                        </p>
                    </div>

                    <div class="flex flex-col gap-2">
                        <p class="text-sm font-medium">You get from {{ selectedTargetTeam.name }}</p>
                        <p v-if="tradeForm.errors.requested_pokemon_ids" class="text-sm text-destructive">
                            {{ tradeForm.errors.requested_pokemon_ids }}
                        </p>
                        <div class="grid grid-cols-4 gap-1.5 sm:grid-cols-5">
                            <TradePokemonTile
                                v-for="mon in targetMons"
                                :key="mon.id"
                                :mon="mon"
                                :selected="tradeForm.requested_pokemon_ids.includes(mon.id)"
                                @toggle="toggleId(tradeForm.requested_pokemon_ids, $event)"
                            />
                        </div>
                        <p v-if="targetMons.length === 0" class="text-sm text-muted-foreground">No Pokémon on this team.</p>
                    </div>
                </div>

                <div
                    v-if="selectedTargetTeam"
                    :class="stickySummaryClass"
                    class="-mx-4 -mb-4 border-t border-border bg-card/95 p-4 backdrop-blur sm:-mx-6 sm:-mb-6 sm:px-6 md:rounded-b-xl"
                >
                    <TradeSwap
                        give-label="You give"
                        get-label="You get"
                        :give="teamGive"
                        :give-points="tradeForm.offered_draft_points ?? 0"
                        :get="teamGet"
                    />
                    <p v-for="message in generalErrors" :key="message" class="mt-3 text-sm text-destructive" role="alert">{{ message }}</p>
                    <div class="mt-3 flex flex-wrap items-center justify-between gap-2">
                        <p class="text-xs text-muted-foreground">
                            <template v-if="tradeForm.requested_pokemon_ids.length > 0">
                                Uses {{ tradeForm.requested_pokemon_ids.length }} of your {{ userTeam.trades }} trades if accepted.
                            </template>
                            <template v-else>Pick at least one Pokémon to get and something to give.</template>
                        </p>
                        <Button :disabled="tradeForm.processing || !teamTradeValid" @click="submitTrade">Send request</Button>
                    </div>
                </div>
            </section>

            <!-- Free agency builder -->
            <section
                v-if="builder === 'free-agency' && userTeam"
                class="flex flex-col gap-5 rounded-xl border border-border bg-card p-4 shadow-sm sm:p-6"
            >
                <div class="flex items-start justify-between gap-2">
                    <div>
                        <h3 class="font-display text-lg font-semibold">Free agency</h3>
                        <p class="mt-1 max-w-2xl text-sm text-muted-foreground">
                            Drop Pokémon back into the pool and pick up available ones. If the pickups cost more than you drop, the difference comes
                            out of your draft points. Each Pokémon you pick up uses one trade.
                        </p>
                    </div>
                    <Button variant="ghost" size="sm" @click="closeBuilder">Cancel</Button>
                </div>

                <div class="grid gap-6 lg:grid-cols-2">
                    <div class="flex flex-col gap-2">
                        <p class="text-sm font-medium">Drop</p>
                        <p v-if="faForm.errors.offered_pokemon_ids" class="text-sm text-destructive">{{ faForm.errors.offered_pokemon_ids }}</p>
                        <div class="grid grid-cols-4 gap-1.5 sm:grid-cols-5">
                            <TradePokemonTile
                                v-for="mon in userMons"
                                :key="mon.id"
                                :mon="mon"
                                :selected="faForm.offered_pokemon_ids.includes(mon.id)"
                                @toggle="toggleId(faForm.offered_pokemon_ids, $event)"
                            />
                        </div>
                    </div>

                    <div class="flex flex-col gap-2">
                        <p class="text-sm font-medium">Pick up from the pool</p>
                        <p v-if="faForm.errors.requested_pokemon_ids" class="text-sm text-destructive">{{ faForm.errors.requested_pokemon_ids }}</p>
                        <div class="flex gap-2">
                            <div class="relative flex-1">
                                <Search
                                    class="pointer-events-none absolute top-1/2 left-2.5 size-4 -translate-y-1/2 text-muted-foreground"
                                    aria-hidden="true"
                                />
                                <Input
                                    v-model="poolSearch"
                                    type="search"
                                    placeholder="Search the pool"
                                    class="pl-8"
                                    aria-label="Search the free agency pool"
                                />
                            </div>
                            <select
                                v-model="poolType"
                                class="rounded-md border border-input bg-background px-2 py-2 text-sm capitalize focus:ring-2 focus:ring-ring focus:outline-none"
                                aria-label="Filter the pool by type"
                            >
                                <option value="">All types</option>
                                <option v-for="type in poolTypes" :key="type" :value="type">{{ type }}</option>
                            </select>
                        </div>
                        <div class="grid max-h-[26rem] grid-cols-4 gap-1.5 overflow-y-auto pr-1 sm:grid-cols-5">
                            <TradePokemonTile
                                v-for="mon in filteredPool"
                                :key="mon.id"
                                :mon="mon"
                                :selected="faForm.requested_pokemon_ids.includes(mon.id)"
                                @toggle="toggleId(faForm.requested_pokemon_ids, $event)"
                            />
                        </div>
                        <p v-if="freeAgencyPool.length === 0" class="text-sm text-muted-foreground">No Pokémon left in the pool.</p>
                        <p v-else-if="filteredPool.length === 0" class="text-sm text-muted-foreground">Nothing in the pool matches.</p>
                    </div>
                </div>

                <div
                    :class="stickySummaryClass"
                    class="-mx-4 -mb-4 border-t border-border bg-card/95 p-4 backdrop-blur sm:-mx-6 sm:-mb-6 sm:px-6 md:rounded-b-xl"
                >
                    <TradeSwap
                        give-label="You drop"
                        get-label="You pick up"
                        :give="faGive"
                        :get="faGet"
                        :give-points="faPointsShortfall"
                        :get-points="faPointsRefund"
                    />
                    <p v-for="message in generalErrors" :key="message" class="mt-3 text-sm text-destructive" role="alert">{{ message }}</p>
                    <div class="mt-3 flex flex-wrap items-center justify-between gap-2">
                        <p class="text-xs text-muted-foreground">
                            Drop {{ offeredCostSum }} pts · pick up {{ requestedPoolCostSum }} pts
                            <template v-if="faPointsRefund > 0"> · {{ faPointsRefund }} draft pts back</template>
                            <template v-if="faPointsShortfall > 0 && faCanCoverShortfall"> · {{ faPointsShortfall }} draft pts spent</template>
                            <span v-else-if="!faCanCoverShortfall" class="text-destructive">
                                · needs {{ faPointsShortfall }} draft pts (you have {{ userTeam.draft_points }})</span
                            >
                            <template v-if="faTradeTokenCost > 0"> · uses {{ faTradeTokenCost }} of {{ userTeam.trades }} trades</template>
                            <span v-if="!faHasEnoughTrades" class="text-destructive"> · not enough trades left</span>
                        </p>
                        <Button :disabled="faForm.processing || !faTradeValid" @click="faConfirmOpen = true">Review trade</Button>
                    </div>
                </div>
            </section>

            <!-- Pending requests -->
            <section v-if="pendingCount > 0" class="flex flex-col gap-3">
                <h3 class="flex items-center gap-2 font-display text-lg font-semibold">
                    <Inbox class="size-4 text-primary" aria-hidden="true" />
                    Pending requests
                    <span class="rounded-full bg-primary px-2 py-0.5 text-xs font-semibold text-primary-foreground tabular-nums">{{
                        pendingCount
                    }}</span>
                </h3>
                <div class="grid gap-3 lg:grid-cols-2">
                    <TradeRequestCard
                        v-for="trade in incomingTrades"
                        :key="trade.id"
                        :trade="trade"
                        kind="incoming"
                        :busy="respondingTradeId === trade.id"
                        @accept="tradeToAccept = trade"
                        @decline="respondToTrade(trade, 'declined')"
                    />
                    <TradeRequestCard
                        v-for="trade in outgoingTrades"
                        :key="trade.id"
                        :trade="trade"
                        kind="outgoing"
                        :busy="respondingTradeId === trade.id"
                        @cancel="respondToTrade(trade, 'cancelled')"
                    />
                </div>
            </section>

            <!-- History -->
            <section class="flex flex-col gap-3">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <h3 class="flex items-center gap-2 font-display text-lg font-semibold">
                        <History class="size-4 text-primary" aria-hidden="true" />
                        Trade history
                    </h3>
                    <div
                        v-if="userTeam && leagueTradeHistory.length > 0"
                        class="inline-flex rounded-lg bg-muted p-0.5 text-xs font-medium"
                        role="group"
                        aria-label="Filter history"
                    >
                        <button
                            type="button"
                            class="rounded-md px-2.5 py-1.5 transition-colors"
                            :class="segmentClass(historyFilter === 'all')"
                            :aria-pressed="historyFilter === 'all'"
                            @click="historyFilter = 'all'"
                        >
                            All teams
                        </button>
                        <button
                            type="button"
                            class="rounded-md px-2.5 py-1.5 transition-colors"
                            :class="segmentClass(historyFilter === 'mine')"
                            :aria-pressed="historyFilter === 'mine'"
                            @click="historyFilter = 'mine'"
                        >
                            My team
                        </button>
                    </div>
                </div>

                <EmptyState
                    v-if="historyByDay.length === 0"
                    :icon="ArrowLeftRight"
                    :title="historyFilter === 'mine' ? 'You have not made any trades yet' : 'No trades yet'"
                />

                <div v-for="group in historyByDay" :key="group.label" class="flex flex-col gap-1.5">
                    <p class="text-xs font-semibold tracking-wide text-muted-foreground uppercase">{{ group.label }}</p>
                    <ul class="divide-y divide-border overflow-hidden rounded-xl border border-border/80 bg-card shadow-sm">
                        <TradeHistoryItem v-for="trade in group.trades" :key="trade.id" :trade="trade" />
                    </ul>
                </div>
            </section>

            <p v-if="!userTeam" class="text-center text-sm text-muted-foreground">
                You don't have a team in this league, so you can only browse trades.
            </p>
        </div>

        <TradeConfirmDialog
            v-model:open="acceptConfirmOpen"
            title="Accept this trade?"
            description="The Pokémon swap teams right away. This can't be undone."
            confirm-label="Accept trade"
            :give="acceptGive"
            :get="acceptGet"
            :get-points="acceptGetPoints"
            :processing="tradeToAccept !== null && respondingTradeId === tradeToAccept.id"
            @confirm="tradeToAccept && respondToTrade(tradeToAccept, 'accepted')"
        />

        <TradeConfirmDialog
            v-model:open="faConfirmOpen"
            title="Complete this free agency trade?"
            description="Dropped Pokémon go back to the pool and the pickups join your team right away. This can't be undone."
            confirm-label="Complete trade"
            :give="faGive"
            :get="faGet"
            :give-points="faPointsShortfall"
            :get-points="faPointsRefund"
            :processing="faForm.processing"
            @confirm="submitFaTrade"
        />
    </LeagueDetailLayout>
</template>
