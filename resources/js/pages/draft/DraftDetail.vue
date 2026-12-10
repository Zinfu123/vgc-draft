<script setup lang="ts">
import DraftPicksPanel from '@/components/draft/DraftPicksPanel.vue';
import DraftPlannedOrder, { type PlannedOrderTeam } from '@/components/draft/DraftPlannedOrder.vue';
import DraftPokemonActionDialog from '@/components/draft/DraftPokemonActionDialog.vue';
import DraftPokemonBoard from '@/components/draft/DraftPokemonBoard.vue';
import type {
    BanOrderItem,
    CurrentBanner,
    CurrentPicker,
    DraftRoomDraft as Draft,
    DraftRoomConfig as DraftConfig,
    DraftOrderItem as DraftOrder,
    LastBan,
    LastBanSkip,
    LastPick,
    LastSkip,
    LatestDraftAction,
    DraftBoardPokemon as Pokemon,
} from '@/components/draft/draftRoomTypes';
import DraftStatusBar from '@/components/draft/DraftStatusBar.vue';
import DraftTeamsPanel from '@/components/draft/DraftTeamsPanel.vue';
import DraftWishlistPanel, { type WishlistRowPokemon } from '@/components/draft/DraftWishlistPanel.vue';
import PokemonFilter, { type PokemonFilters } from '@/components/draft/PokemonFilter.vue';
import LeagueSectionNav from '@/components/league/LeagueSectionNav.vue';
import { Button } from '@/components/ui/button';
import { ButtonGroup } from '@/components/ui/button-group';
import Tabs from '@/components/ui/tabs/Tabs.vue';
import TabsContent from '@/components/ui/tabs/TabsContent.vue';
import TabsList from '@/components/ui/tabs/TabsList.vue';
import TabsTrigger from '@/components/ui/tabs/TabsTrigger.vue';
import { useMobileLayout } from '@/composables/useMobileLayout';
import { useQuietHours } from '@/composables/useQuietHours';
import AppLayout from '@/layouts/AppLayout.vue';
import { isReverbBroadcastClientConfigured } from '@/lib/broadcasting';
import { type BreadcrumbItem } from '@/types';
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import { useEchoPublic } from '@laravel/echo-vue';
import { ArrowUp, Heart, NotebookPen, ShieldBan, Swords } from 'lucide-vue-next';
import { computed, ref } from 'vue';

interface League {
    id: number;
    name: string;
}

interface UserTeam {
    id: number;
    admin_flag: number;
}

interface Team {
    id: number;
    name: string;
    draft_points: number;
    draft_picks: {
        id: number;
        league_pokemon: {
            id: number;
            cost: number;
            pokemon: {
                id: number;
                name: string;
                sprite_url: string;
                type1: string;
                type2: string;
            };
        };
    }[];
    logo: string | null;
    set_wins: number;
    set_losses: number;
    victory_points: number;
}

interface BanEntry {
    id: number;
    round_number: number;
    team: {
        id: number;
        name: string;
        logo: string | null;
    } | null;
    pokedex: {
        id: number;
        name: string;
        type1: string;
        type2: string;
    } | null;
}

interface Props {
    league: League;
    draftConfig: DraftConfig | null;
    teams: Team[];
    pokemon: Pokemon[];
    draft: Draft | null;
    costHeaders: number[];
    draftOrders: DraftOrder[];
    banOrders: BanOrderItem[];
    currentPicker: CurrentPicker | null;
    currentBanner: CurrentBanner | null;
    userTeam: UserTeam | null;
    canManageDraftAsAdmin?: boolean;
    lastPick: LastPick | null;
    lastBan: LastBan | null;
    lastSkip: LastSkip | null;
    lastBanSkip: LastBanSkip | null;
    allBans: BanEntry[];
    wishlist_league_pokemon_ids?: number[];
    plannedOrder?: PlannedOrderTeam[];
}

const props = withDefaults(defineProps<Props>(), {
    wishlist_league_pokemon_ids: () => [],
    plannedOrder: () => [],
});

const page = usePage();
const currentUserId = computed(() => (page.props.auth as { user?: { id: number } } | undefined)?.user?.id ?? null);

const { isMobile } = useMobileLayout();

const filters = ref<PokemonFilters>({ name: '', minCost: undefined, maxCost: undefined });
const selectedPokemon = ref<Pokemon | null>(null);
const isDialogOpen = ref(false);
const isSubmitting = ref(false);
const pickError = ref<string | null>(null);

const isBanPhase = computed(() => props.draft?.status === 2);
const isDraftPhase = computed(() => props.draft?.status === 1);

const isDraftActive = computed(() => props.draft?.status === 1 || props.draft?.status === 2);

const isPreDraft = computed(() => props.draft === null);

const plannedOrderProps = computed(() => ({
    leagueId: props.league.id,
    teams: props.plannedOrder,
    currentUserId: currentUserId.value,
    canEdit: props.canManageDraftAsAdmin === true,
    draftStartAt: props.draftConfig?.draft_start_at ?? null,
    draftDate: props.draftConfig?.draft_date ?? null,
}));

const wishlistIdSet = computed(() => new Set(props.wishlist_league_pokemon_ids));

const isWishlistStolen = (pokemon: Pokemon): boolean => {
    if (!pokemon.is_drafted) {
        return false;
    }
    if (!wishlistIdSet.value.has(pokemon.id)) {
        return false;
    }
    if (pokemon.drafted_by_team_id === null || props.userTeam === null) {
        return false;
    }

    return pokemon.drafted_by_team_id !== props.userTeam.id;
};

const wishlistPanelRows = computed((): WishlistRowPokemon[] =>
    props.wishlist_league_pokemon_ids
        .map((id) => props.pokemon.find((p) => p.id === id))
        .filter((p): p is Pokemon => p !== undefined)
        .map((p) => ({ ...p, wishlistStolen: isWishlistStolen(p) })),
);

const boardShellBorderClass = computed(() => {
    if (isPreDraft.value) {
        return 'border-gray-300 dark:border-gray-600';
    }
    if (isBanPhase.value) {
        return 'border-orange-400 dark:border-orange-600';
    }

    return 'border-blue-400 dark:border-blue-600';
});

const isMyTurnToBan = computed(() => isBanPhase.value && props.currentBanner?.team?.id === props.userTeam?.id);
const isMyTurnToPick = computed(() => isDraftPhase.value && props.currentPicker?.team?.id === props.userTeam?.id);
const isMyTurn = computed(() => isMyTurnToBan.value || isMyTurnToPick.value);

const minCostToBan = computed(() => props.draftConfig?.minimum_cost_to_ban ?? 0);

const timerEnabled = computed(() => Boolean(props.draftConfig?.pick_timer_enabled));
const isManuallyPaused = computed(() => Boolean(props.draft?.paused_at));

const { isQuietHoursActive } = useQuietHours(computed(() => props.draftConfig));

const userTeamData = computed(() => props.teams.find((t) => t.id === props.userTeam?.id) ?? null);

const minimumPicksRemaining = computed(() => {
    const minimumDrafts = props.draftConfig?.minimum_drafts ?? 0;
    const picksMade = userTeamData.value?.draft_picks.length ?? 0;
    return Math.max(0, minimumDrafts - picksMade);
});

const toMillis = (value: string | null | undefined): number => {
    if (!value) return 0;
    const t = Date.parse(value);
    return Number.isFinite(t) ? t : 0;
};

const latestAction = computed<LatestDraftAction | null>(() => {
    const candidates: LatestDraftAction[] = [];
    if (props.lastPick) {
        const at = toMillis(props.lastPick.created_at);
        if (at > 0) candidates.push({ kind: 'pick', at, data: props.lastPick });
    }
    if (props.lastBan) {
        const at = toMillis(props.lastBan.updated_at ?? props.lastBan.created_at);
        if (at > 0) candidates.push({ kind: 'ban', at, data: props.lastBan });
    }
    if (props.lastSkip) {
        const at = toMillis(props.lastSkip.skipped_at);
        if (at > 0) candidates.push({ kind: 'draft_skip', at, data: props.lastSkip });
    }
    if (props.lastBanSkip) {
        const at = toMillis(props.lastBanSkip.skipped_at);
        if (at > 0) candidates.push({ kind: 'ban_skip', at, data: props.lastBanSkip });
    }
    if (candidates.length === 0) return null;
    candidates.sort((a, b) => b.at - a.at);
    return candidates[0];
});

const applyFilters = (pokemon: Pokemon[]) =>
    pokemon.filter((p) => {
        if (filters.value.name && !p.name.toLowerCase().includes(filters.value.name.toLowerCase())) return false;
        if (filters.value.minCost !== undefined && p.cost < filters.value.minCost) return false;
        if (filters.value.maxCost !== undefined && p.cost > filters.value.maxCost) return false;
        return true;
    });

const filteredPokemon = computed(() => applyFilters(props.pokemon));

const isOpenable = (pokemon: Pokemon): boolean => isClickable(pokemon) || (!!props.userTeam && !pokemon.banned && !pokemon.is_drafted);

const currentActorName = computed(() => (isBanPhase.value ? (props.currentBanner?.team?.name ?? 'N/A') : (props.currentPicker?.team?.name ?? 'N/A')));

const orderSlots = computed(() => (isBanPhase.value ? props.banOrders : props.draftOrders));
const orderRoundNumber = computed(() => (isBanPhase.value ? (props.banOrders[0]?.round_number ?? 1) : (props.draft?.round_number ?? 1)));

const isClickable = (pokemon: Pokemon) => {
    if (isSubmitting.value || pokemon.banned || pokemon.is_drafted) return false;
    if (isBanPhase.value && isMyTurnToBan.value) return pokemon.cost >= minCostToBan.value;
    if (isDraftPhase.value && isMyTurnToPick.value) return true;
    return false;
};

const statusCardProps = computed(() => ({
    leagueId: props.league.id,
    isPreDraft: isPreDraft.value,
    isBanPhase: isBanPhase.value,
    isMyTurn: isMyTurn.value,
    showTimer: timerEnabled.value && isDraftActive.value,
    canManage: Boolean(props.canManageDraftAsAdmin),
    currentBanner: props.currentBanner,
    currentPicker: props.currentPicker,
    draft: props.draft,
    draftConfig: props.draftConfig,
    latestAction: latestAction.value,
    orderSlots: orderSlots.value,
    orderRoundNumber: orderRoundNumber.value,
}));

const boardProps = computed(() => ({
    pokemon: filteredPokemon.value,
    isPreDraft: isPreDraft.value,
    isBanPhase: isBanPhase.value,
    isMyTurn: isMyTurn.value,
    minCostToBan: minCostToBan.value,
    currentActorName: currentActorName.value,
    borderClass: boardShellBorderClass.value,
    isOpenable,
    isWishlistStolen,
}));

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Leagues', href: '/leagues' },
    { title: props.league.name, href: `/leagues/${props.league.id}` },
    { title: 'Draft', href: `/draft/${props.league.id}` },
];

const reloadKeys = [
    'banOrders',
    'draftOrders',
    'pokemon',
    'costHeaders',
    'teams',
    'allBans',
    'currentBanner',
    'currentPicker',
    'lastBan',
    'lastPick',
    'lastSkip',
    'lastBanSkip',
    'draft',
    'canManageDraftAsAdmin',
    'wishlist_league_pokemon_ids',
];

if (isReverbBroadcastClientConfigured) {
    useEchoPublic(`draft.detail.${props.league.id}`, 'DraftDetailEvent', () => {
        router.visit(route('draft.detail', { league_id: props.league.id }), {
            only: reloadKeys,
            preserveState: true,
            preserveScroll: true,
        });
    });

    if (props.draft?.id) {
        useEchoPublic(`end.draft.${props.draft.id}`, 'EndDraftEvent', () => {
            router.visit(route('leagues.draft', { league: props.league.id }));
        });
    }
}

const scrollToTop = () => window.scrollTo({ top: 0, behavior: 'smooth' });

const revertLastPick = () => router.post(route('draft.revert-last-pick'), { league_id: props.league.id });
const abortDraft = () => router.post(route('draft.abort-draft'), { league_id: props.league.id });

const openPokemonManageDialog = (pokemon: Pokemon) => {
    if (!props.userTeam) {
        return;
    }
    selectedPokemon.value = pokemon;
    pickError.value = null;
    isDialogOpen.value = true;
};

const openActionDialog = (pokemon: Pokemon) => {
    if (pokemon.banned || pokemon.is_drafted) {
        return;
    }
    openPokemonManageDialog(pokemon);
};

const openWishlistRowDialog = (row: WishlistRowPokemon) => {
    const full = props.pokemon.find((p) => p.id === row.id);
    if (full) {
        openPokemonManageDialog(full);
    }
};

const onDialogCancel = () => {
    pickError.value = null;
};

const canConfirmBanOrPick = computed(() => (selectedPokemon.value ? isClickable(selectedPokemon.value) : false));

const isTogglingWishlist = ref(false);

const selectedIsOnWishlist = computed(() => (selectedPokemon.value ? wishlistIdSet.value.has(selectedPokemon.value.id) : false));

const canToggleWishlist = computed(
    () => !!props.userTeam && !!selectedPokemon.value && !selectedPokemon.value.banned && !selectedPokemon.value.is_drafted,
);

const wishlistPanelError = ref<string | null>(null);
const wishlistRemovingId = ref<number | null>(null);
const wishlistReordering = ref(false);

const reloadDraftDetailProps = () => {
    router.visit(route('draft.detail', { league_id: props.league.id }), {
        only: [...reloadKeys],
        preserveState: true,
        preserveScroll: true,
    });
};

const postWishlistToggle = (leaguePokemonId: number, source: 'dialog' | 'panel') => {
    if (!props.userTeam) {
        return;
    }
    if (source === 'dialog') {
        if (isTogglingWishlist.value) {
            return;
        }
        isTogglingWishlist.value = true;
    } else {
        if (wishlistRemovingId.value !== null) {
            return;
        }
        wishlistRemovingId.value = leaguePokemonId;
        wishlistPanelError.value = null;
    }

    router.post(
        route('draft.wishlist.toggle'),
        {
            league_id: props.league.id,
            league_pokemon_id: leaguePokemonId,
        },
        {
            preserveScroll: true,
            onSuccess: () => {
                reloadDraftDetailProps();
            },
            onError: (errors) => {
                const msg =
                    (errors as Record<string, string>).league_pokemon_id ??
                    (errors as Record<string, string>).league_id ??
                    'Could not update wishlist.';
                if (source === 'dialog') {
                    pickError.value = msg;
                } else {
                    wishlistPanelError.value = msg;
                }
            },
            onFinish: () => {
                if (source === 'dialog') {
                    isTogglingWishlist.value = false;
                } else {
                    wishlistRemovingId.value = null;
                }
            },
        },
    );
};

const toggleWishlist = () => {
    if (!selectedPokemon.value || !props.userTeam) {
        return;
    }
    postWishlistToggle(selectedPokemon.value.id, 'dialog');
};

const removeWishlistRow = (row: WishlistRowPokemon) => {
    postWishlistToggle(row.id, 'panel');
};

const reorderWishlist = (leaguePokemonIds: number[]) => {
    if (!props.userTeam || wishlistReordering.value || wishlistRemovingId.value !== null) {
        return;
    }
    wishlistReordering.value = true;
    wishlistPanelError.value = null;

    router.post(
        route('draft.wishlist.reorder'),
        {
            league_id: props.league.id,
            league_pokemon_ids: leaguePokemonIds,
        },
        {
            preserveScroll: true,
            onSuccess: () => {
                reloadDraftDetailProps();
            },
            onError: (errors) => {
                wishlistPanelError.value =
                    (errors as Record<string, string>).league_pokemon_ids ??
                    (errors as Record<string, string>).league_id ??
                    'Could not reorder wishlist.';
            },
            onFinish: () => {
                wishlistReordering.value = false;
            },
        },
    );
};

const submitAction = () => {
    if (isSubmitting.value || !selectedPokemon.value) return;
    isSubmitting.value = true;
    isDialogOpen.value = false;

    const routeName = isBanPhase.value ? 'draft.ban' : 'draft.pick';
    const payload = isBanPhase.value
        ? { pokemon_id: selectedPokemon.value.id, league_id: props.league.id }
        : {
              pokemon_id: selectedPokemon.value.id,
              pokemon_name: selectedPokemon.value.name,
              pokemon_cost: selectedPokemon.value.cost,
              league_id: props.league.id,
          };

    router.post(route(routeName), payload, {
        onSuccess: () => {
            selectedPokemon.value = null;
            router.visit(route('draft.detail', { league_id: props.league.id }), {
                only: reloadKeys,
                preserveState: true,
                preserveScroll: true,
            });
        },
        onError: (errors) => {
            pickError.value = (errors as Record<string, string>).error ?? 'Something went wrong. Please try again.';
            isDialogOpen.value = true;
            isSubmitting.value = false;
        },
        onFinish: () => {
            isSubmitting.value = false;
        },
    });
};
</script>

<template>
    <AppLayout :breadcrumbs="breadcrumbs">
        <Head>
            <title>{{ props.league.name }} Draft</title>
        </Head>

        <div class="mx-auto w-full max-w-[120rem] space-y-6 px-4 pt-4 pb-40 sm:px-6 md:pb-8 lg:px-8">
            <LeagueSectionNav
                :league-id="props.league.id"
                section="draft"
                :is-admin="props.canManageDraftAsAdmin ?? false"
                :draft-completed="props.draft !== null && props.draft.status === 0"
                :has-team="!!props.userTeam"
            />
            <div
                v-if="isDraftActive && isManuallyPaused"
                class="rounded-lg border border-gray-300 bg-gray-100 px-4 py-2 text-sm font-medium text-gray-800 dark:border-gray-600 dark:bg-gray-800 dark:text-gray-200"
                role="status"
            >
                Draft is paused by the commissioner.
            </div>
            <div
                v-else-if="isDraftActive && timerEnabled && isQuietHoursActive"
                class="rounded-lg border border-blue-200 bg-blue-50 px-4 py-2 text-sm font-medium text-blue-800 dark:border-blue-800 dark:bg-blue-950/30 dark:text-blue-200"
                role="status"
            >
                Quiet hours — auto-skip is paused. Picks are still allowed; the timer resumes after quiet hours end.
            </div>
            <!-- Header -->
            <div class="flex flex-col items-start justify-between gap-4 sm:flex-row sm:items-center">
                <div class="flex flex-col gap-1.5">
                    <div class="flex flex-wrap items-center gap-3">
                        <h1 class="text-2xl font-bold text-gray-900 sm:text-3xl dark:text-white">{{ props.league.name }} Draft</h1>
                        <span
                            v-if="isBanPhase"
                            class="inline-flex items-center gap-1.5 rounded-full bg-orange-100 px-3 py-1 text-sm font-semibold text-orange-800 dark:bg-orange-900/30 dark:text-orange-400"
                        >
                            <ShieldBan class="size-4" /> Ban Phase
                        </span>
                        <span
                            v-else-if="isDraftPhase"
                            class="inline-flex items-center gap-1.5 rounded-full bg-blue-100 px-3 py-1 text-sm font-semibold text-blue-800 dark:bg-blue-900/30 dark:text-blue-400"
                        >
                            <Swords class="size-4" /> Draft Phase
                        </span>
                        <span
                            v-else-if="isPreDraft"
                            class="inline-flex items-center gap-1.5 rounded-full bg-gray-100 px-3 py-1 text-sm font-semibold text-gray-800 dark:bg-gray-800/80 dark:text-gray-200"
                        >
                            Pre-draft
                        </span>
                        <span
                            v-if="userTeamData"
                            class="inline-flex items-center gap-1.5 rounded-full border border-gray-200 bg-white px-3 py-1 text-sm font-semibold text-gray-700 dark:border-white/10 dark:bg-gray-800 dark:text-gray-200"
                        >
                            {{ userTeamData.name }} &mdash; {{ userTeamData.draft_points }} pts
                        </span>
                        <span
                            v-if="userTeamData && isDraftPhase && minimumPicksRemaining > 0"
                            class="inline-flex items-center gap-1.5 rounded-full bg-amber-100 px-3 py-1 text-sm font-semibold text-amber-800 dark:bg-amber-900/30 dark:text-amber-400"
                        >
                            {{ minimumPicksRemaining }} min. pick{{ minimumPicksRemaining === 1 ? '' : 's' }} remaining
                        </span>
                    </div>
                </div>
                <div v-if="!isMobile" class="flex flex-wrap items-center gap-2">
                    <DraftPicksPanel :teams="props.teams" :bans="props.allBans" />
                    <DraftTeamsPanel :teams="props.teams" :bans="props.allBans" />
                    <ButtonGroup v-if="props.canManageDraftAsAdmin === true && isDraftActive">
                        <Button variant="outline" size="sm" @click="revertLastPick">Revert Last Action</Button>
                        <Button variant="destructive" size="sm" @click="abortDraft">Abort Draft</Button>
                    </ButtonGroup>
                </div>
            </div>

            <Tabs v-if="isMobile" :default-value="isPreDraft ? 'overview' : 'board'" class="w-full gap-4">
                <TabsList class="grid h-auto w-full gap-1 p-1" :class="props.userTeam ? 'grid-cols-4' : 'grid-cols-3'">
                    <TabsTrigger value="overview" class="touch-manipulation px-0.5 text-[10px] sm:px-1 sm:text-xs">Overview</TabsTrigger>
                    <TabsTrigger value="board" class="touch-manipulation px-0.5 text-[10px] sm:px-1 sm:text-xs">Board</TabsTrigger>
                    <TabsTrigger value="teams" class="touch-manipulation px-0.5 text-[10px] sm:px-1 sm:text-xs">Teams</TabsTrigger>
                    <TabsTrigger v-if="props.userTeam" value="wishlist" class="touch-manipulation px-0.5 text-[10px] sm:px-1 sm:text-xs">
                        <span class="inline-flex items-center gap-0.5 sm:gap-1">
                            <Heart class="size-3 shrink-0 text-red-500 sm:size-3.5" />
                            Wishlist
                        </span>
                    </TabsTrigger>
                </TabsList>
                <TabsContent value="overview" class="mt-4 space-y-4">
                    <DraftStatusBar v-bind="statusCardProps" />
                    <DraftPlannedOrder v-if="isPreDraft" v-bind="plannedOrderProps" />
                </TabsContent>
                <TabsContent value="board" class="mt-4 space-y-4">
                    <PokemonFilter v-model="filters" :pokemon="props.pokemon" :is-ban-phase="isBanPhase" :min-cost-to-ban="minCostToBan" />
                    <DraftPokemonBoard v-bind="boardProps" touch @select="openActionDialog" />
                </TabsContent>
                <TabsContent value="teams" class="mt-4 flex flex-col gap-3">
                    <DraftPicksPanel :teams="props.teams" :bans="props.allBans" />
                    <DraftTeamsPanel :teams="props.teams" :bans="props.allBans" />
                    <ButtonGroup v-if="props.canManageDraftAsAdmin === true && isDraftActive" class="flex flex-col gap-2 sm:flex-row">
                        <Button variant="outline" size="sm" class="min-h-11 touch-manipulation" @click="revertLastPick">Revert Last Action</Button>
                        <Button variant="destructive" size="sm" class="min-h-11 touch-manipulation" @click="abortDraft">Abort Draft</Button>
                    </ButtonGroup>
                </TabsContent>
                <TabsContent v-if="props.userTeam" value="wishlist" class="mt-4 space-y-3">
                    <Button variant="outline" size="sm" class="w-full gap-1.5" as-child>
                        <Link :href="route('leagues.draft-planner', { league: props.league.id })"
                            ><NotebookPen class="size-4" /> Open draft planner</Link
                        >
                    </Button>
                    <p v-if="wishlistPanelError" class="rounded-lg bg-destructive/10 px-3 py-2 text-sm text-destructive dark:bg-destructive/20">
                        {{ wishlistPanelError }}
                    </p>
                    <DraftWishlistPanel
                        :rows="wishlistPanelRows"
                        :removing-league-pokemon-id="wishlistRemovingId"
                        :wishlist-reorder-busy="wishlistReordering || wishlistRemovingId !== null"
                        @remove="removeWishlistRow"
                        @select="openWishlistRowDialog"
                        @reorder="reorderWishlist"
                    />
                </TabsContent>
            </Tabs>

            <!-- Desktop: main column + wishlist sidebar -->
            <div v-if="!isMobile" class="flex flex-col gap-6 lg:flex-row lg:items-start">
                <div class="min-w-0 flex-1 space-y-4">
                    <DraftStatusBar v-bind="statusCardProps" />
                    <DraftPlannedOrder v-if="isPreDraft" v-bind="plannedOrderProps" />
                    <PokemonFilter v-model="filters" :pokemon="props.pokemon" :is-ban-phase="isBanPhase" :min-cost-to-ban="minCostToBan" />
                    <DraftPokemonBoard v-bind="boardProps" :touch="false" @select="openActionDialog" />
                </div>

                <aside
                    v-if="props.userTeam"
                    class="w-full shrink-0 space-y-2 lg:sticky lg:top-4 lg:max-h-[calc(100vh-2rem)] lg:w-64 lg:overflow-y-auto xl:w-72"
                >
                    <Button variant="outline" size="sm" class="w-full gap-1.5" as-child>
                        <Link :href="route('leagues.draft-planner', { league: props.league.id })"
                            ><NotebookPen class="size-4" /> Open draft planner</Link
                        >
                    </Button>
                    <p v-if="wishlistPanelError" class="rounded-lg bg-destructive/10 px-3 py-2 text-sm text-destructive dark:bg-destructive/20">
                        {{ wishlistPanelError }}
                    </p>
                    <DraftWishlistPanel
                        :rows="wishlistPanelRows"
                        :removing-league-pokemon-id="wishlistRemovingId"
                        :wishlist-reorder-busy="wishlistReordering || wishlistRemovingId !== null"
                        @remove="removeWishlistRow"
                        @select="openWishlistRowDialog"
                        @reorder="reorderWishlist"
                    />
                </aside>
            </div>
        </div>

        <!-- Phone: floating points card (desktop shows points in the header) -->
        <div
            v-if="userTeamData && isMobile"
            class="fixed bottom-[calc(4.25rem+env(safe-area-inset-bottom))] left-1/2 z-50 flex -translate-x-1/2 items-center gap-2 rounded-xl border border-gray-200 bg-white px-4 py-3 shadow-lg dark:border-white/10 dark:bg-gray-800"
        >
            <div class="flex flex-col items-center">
                <div class="flex items-center gap-2">
                    <span class="text-xs font-semibold tracking-wider text-gray-500 uppercase dark:text-gray-400">Your</span>
                    <span class="text-xs font-semibold tracking-wider text-gray-500 uppercase dark:text-gray-400">Points</span>
                </div>
                <span class="text-lg font-bold text-gray-900 dark:text-white">{{ userTeamData.draft_points }}</span>
            </div>
            <button
                class="ml-2 flex size-8 items-center justify-center rounded-lg border border-gray-200 bg-gray-50 text-gray-500 transition-colors hover:bg-gray-100 hover:text-gray-700 dark:border-white/10 dark:bg-gray-700 dark:text-gray-400 dark:hover:bg-gray-600 dark:hover:text-gray-200"
                title="Back to top"
                @click="scrollToTop"
            >
                <ArrowUp class="size-4" />
            </button>
        </div>

        <button
            v-if="!isMobile"
            type="button"
            class="fixed right-6 bottom-6 z-50 flex size-10 items-center justify-center rounded-full border border-border bg-card text-muted-foreground shadow-lg transition-colors hover:text-foreground"
            title="Back to top"
            aria-label="Back to top"
            @click="scrollToTop"
        >
            <ArrowUp class="size-4" />
        </button>

        <DraftPokemonActionDialog
            v-model:open="isDialogOpen"
            :selected-pokemon="selectedPokemon"
            :pick-error="pickError"
            :is-ban-phase="isBanPhase"
            :is-pre-draft="isPreDraft"
            :can-confirm-ban-or-pick="canConfirmBanOrPick"
            :can-toggle-wishlist="canToggleWishlist"
            :selected-is-on-wishlist="selectedIsOnWishlist"
            :is-submitting="isSubmitting"
            :is-toggling-wishlist="isTogglingWishlist"
            @cancel="onDialogCancel"
            @toggle-wishlist="toggleWishlist"
            @submit="submitAction"
        />
    </AppLayout>
</template>
