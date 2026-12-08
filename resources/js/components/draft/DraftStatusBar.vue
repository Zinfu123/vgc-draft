<script setup lang="ts">
import DraftTimerCard from '@/components/draft/DraftTimerCard.vue';
import type {
    CurrentBanner,
    CurrentPicker,
    DraftRoomConfig,
    DraftRoomDraft,
    DraftTeamSummary,
    LatestDraftAction,
} from '@/components/draft/draftRoomTypes';
import { ScrollArea, ScrollBar } from '@/components/ui/scroll-area';
import { onPokemonSpriteError, pokemonSpriteUrl } from '@/lib/pokemonSprite';
import { ShieldBan, SkipForward, Swords } from 'lucide-vue-next';
import { computed } from 'vue';

interface OrderSlot {
    id: number;
    status: number;
    team: DraftTeamSummary | null;
}

const props = defineProps<{
    leagueId: number;
    isPreDraft: boolean;
    isBanPhase: boolean;
    isMyTurn: boolean;
    showTimer: boolean;
    canManage: boolean;
    currentBanner: CurrentBanner | null;
    currentPicker: CurrentPicker | null;
    draft: DraftRoomDraft | null;
    draftConfig: DraftRoomConfig | null;
    latestAction: LatestDraftAction | null;
    orderSlots: OrderSlot[];
    orderRoundNumber: number;
}>();

const currentTeam = computed(() => (props.isBanPhase ? props.currentBanner?.team : props.currentPicker?.team) ?? null);

const currentDetail = computed(() =>
    props.isBanPhase
        ? `Ban ${props.currentBanner?.ban_number ?? '?'} · Round ${props.currentBanner?.round_number ?? '?'} of ${props.draftConfig?.bans_per_user ?? '?'}`
        : `Round ${props.currentPicker?.round_number ?? '?'} · Pick ${props.draft?.pick_number ?? '?'}`,
);

const accentRing = computed(() => (props.isBanPhase ? 'ring-orange-400' : 'ring-blue-400'));

/** Sprite name, verb and detail line for the last action. */
const lastAction = computed(() => {
    const action = props.latestAction;
    if (!action) {
        return null;
    }
    switch (action.kind) {
        case 'pick':
            return {
                verb: 'picked',
                subject: action.data.league_pokemon.pokemon.name,
                sprite: action.data.league_pokemon.pokemon.name,
                tone: 'pick',
            };
        case 'ban':
            return { verb: 'banned', subject: action.data.pokedex?.name ?? '', sprite: action.data.pokedex?.name ?? null, tone: 'ban' };
        case 'draft_skip':
            return { verb: 'was skipped', subject: `Round ${action.data.round_number}, pick ${action.data.pick_number}`, sprite: null, tone: 'skip' };
        default:
            return { verb: 'was skipped', subject: `Round ${action.data.round_number} ban`, sprite: null, tone: 'skip' };
    }
});

const isCurrentSlot = (slot: OrderSlot): boolean => slot.status === 1 && slot.team?.id === currentTeam.value?.id;

const sectionLabel = 'text-[11px] font-semibold uppercase tracking-wider text-muted-foreground';
</script>

<template>
    <div class="overflow-hidden rounded-xl border border-border bg-card shadow-sm">
        <div class="grid grid-cols-1 divide-y divide-border md:grid-cols-2 md:divide-x md:divide-y-0">
            <!-- Who is up -->
            <section class="flex flex-col gap-2 px-4 py-3">
                <h2 :class="sectionLabel">
                    {{ props.isPreDraft ? 'Draft status' : props.isBanPhase ? 'Currently banning' : 'Currently picking' }}
                </h2>
                <p v-if="props.isPreDraft" class="py-1 text-sm text-muted-foreground">The draft hasn't started yet</p>
                <div v-else class="flex items-center gap-3">
                    <img
                        v-if="currentTeam?.logo"
                        :src="currentTeam.logo"
                        class="size-11 shrink-0 rounded-full bg-muted object-cover ring-2"
                        :class="accentRing"
                        alt=""
                    />
                    <div
                        v-else
                        class="flex size-11 shrink-0 items-center justify-center rounded-full ring-2"
                        :class="[accentRing, props.isBanPhase ? 'bg-orange-500/15 text-orange-500' : 'bg-blue-500/15 text-blue-500']"
                    >
                        <ShieldBan v-if="props.isBanPhase" class="size-5" />
                        <Swords v-else class="size-5" />
                    </div>
                    <div class="min-w-0 flex-1">
                        <p class="truncate font-semibold">{{ currentTeam?.name ?? 'N/A' }}</p>
                        <p class="text-sm text-muted-foreground">{{ currentDetail }}</p>
                    </div>
                    <span
                        v-if="props.isMyTurn"
                        class="shrink-0 animate-pulse rounded-full px-3 py-1 text-xs font-bold"
                        :class="
                            props.isBanPhase
                                ? 'bg-orange-100 text-orange-700 dark:bg-orange-900/30 dark:text-orange-400'
                                : 'bg-blue-100 text-blue-700 dark:bg-blue-900/30 dark:text-blue-400'
                        "
                    >
                        YOUR TURN
                    </span>
                </div>
                <DraftTimerCard
                    v-if="props.showTimer"
                    :league-id="props.leagueId"
                    :pick-timer-enabled="Boolean(props.draftConfig?.pick_timer_enabled)"
                    :pick-timer-seconds="props.draftConfig?.pick_timer_seconds ?? null"
                    :current-deadline-at="props.draft?.current_deadline_at ?? null"
                    :paused-at="props.draft?.paused_at ?? null"
                    :paused-remaining-seconds="props.draft?.paused_remaining_seconds ?? null"
                    :quiet-hours-enabled="Boolean(props.draftConfig?.quiet_hours_enabled)"
                    :quiet-hours-start="props.draftConfig?.quiet_hours_start ?? null"
                    :quiet-hours-end="props.draftConfig?.quiet_hours_end ?? null"
                    :quiet-hours-timezone="props.draftConfig?.quiet_hours_timezone ?? null"
                    :can-manage="props.canManage"
                />
            </section>

            <!-- Last action -->
            <section class="flex flex-col gap-2 px-4 py-3">
                <h2 :class="sectionLabel">Last action</h2>
                <p v-if="!lastAction" class="py-1 text-sm text-muted-foreground">No actions yet</p>
                <div v-else class="flex items-center gap-3">
                    <img
                        v-if="lastAction.sprite"
                        :src="pokemonSpriteUrl(lastAction.sprite)"
                        :alt="lastAction.sprite"
                        class="size-11 shrink-0 rounded-lg bg-muted object-contain"
                        @error="onPokemonSpriteError($event, lastAction.sprite ?? '')"
                    />
                    <div v-else class="flex size-11 shrink-0 items-center justify-center rounded-lg bg-amber-500/15 text-amber-500">
                        <SkipForward class="size-5" />
                    </div>
                    <div class="min-w-0 flex-1">
                        <p class="truncate text-sm text-muted-foreground">
                            <span class="font-medium text-foreground">{{ props.latestAction?.data.team?.name }}</span>
                            {{ lastAction.verb }}
                        </p>
                        <p
                            class="truncate font-semibold capitalize"
                            :class="{
                                'text-blue-600 dark:text-blue-400': lastAction.tone === 'pick',
                                'text-red-600 dark:text-red-400': lastAction.tone === 'ban',
                                'text-amber-600 dark:text-amber-400': lastAction.tone === 'skip',
                            }"
                        >
                            {{ lastAction.subject }}
                        </p>
                    </div>
                </div>
            </section>
        </div>

        <!-- Order -->
        <div v-if="props.orderSlots.length > 0" class="border-t border-border px-4 py-3">
            <h2 class="mb-2" :class="sectionLabel">
                {{ props.isBanPhase ? 'Ban order' : 'Draft order' }} &middot; Round {{ props.orderRoundNumber }}
            </h2>
            <ScrollArea class="w-full">
                <ol class="flex gap-2 pb-2">
                    <li
                        v-for="slot in props.orderSlots"
                        :key="slot.id"
                        class="flex shrink-0 items-center gap-2 rounded-full border py-1 pr-3 pl-1 text-xs"
                        :class="
                            isCurrentSlot(slot)
                                ? props.isBanPhase
                                    ? 'border-orange-400 bg-orange-500/10 font-semibold'
                                    : 'border-blue-400 bg-blue-500/10 font-semibold'
                                : slot.status === 0
                                  ? 'border-border opacity-50'
                                  : 'border-border'
                        "
                    >
                        <img v-if="slot.team?.logo" :src="slot.team.logo" class="size-6 rounded-full bg-muted object-cover" alt="" />
                        <span v-else class="size-6 rounded-full bg-muted" />
                        <span class="max-w-[9rem] truncate">{{ slot.team?.name }}</span>
                        <span class="text-muted-foreground">{{ slot.team?.draft_points }} pts</span>
                        <span v-if="slot.status === 0" class="text-muted-foreground">✓</span>
                    </li>
                </ol>
                <ScrollBar orientation="horizontal" />
            </ScrollArea>
        </div>
    </div>
</template>
