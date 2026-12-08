<script setup lang="ts">
import DraftTimerCard from '@/components/draft/DraftTimerCard.vue';
import type { CurrentBanner, CurrentPicker, DraftRoomConfig, DraftRoomDraft } from '@/components/draft/draftRoomTypes';
import { ShieldBan, Swords } from 'lucide-vue-next';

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
}>();
</script>

<template>
    <div class="overflow-hidden rounded-xl border border-gray-200 bg-white shadow-sm dark:border-white/10 dark:bg-gray-800/50">
        <div class="border-b border-gray-100 px-5 py-3 dark:border-white/10">
            <h2 class="text-xs font-semibold tracking-wider text-gray-500 uppercase dark:text-gray-400">
                {{ props.isPreDraft ? 'Draft status' : props.isBanPhase ? 'Currently Banning' : 'Currently Picking' }}
            </h2>
        </div>
        <div v-if="props.isPreDraft" class="flex items-center justify-center px-5 py-8 text-sm text-gray-400 dark:text-gray-500">
            The draft hasn't started yet
        </div>
        <div v-else class="flex items-center gap-4 px-5 py-4">
            <template v-if="props.isBanPhase">
                <img
                    v-if="props.currentBanner?.team?.logo"
                    :src="props.currentBanner.team.logo"
                    class="size-14 rounded-full bg-gray-200 object-cover ring-2 ring-orange-400 dark:bg-gray-700"
                    alt=""
                />
                <div
                    v-else
                    class="flex size-14 shrink-0 items-center justify-center rounded-full bg-orange-100 ring-2 ring-orange-400 dark:bg-orange-900/30"
                >
                    <ShieldBan class="size-6 text-orange-500" />
                </div>
                <div class="min-w-0 flex-1">
                    <p class="truncate text-base font-semibold text-gray-900 dark:text-white">
                        {{ props.currentBanner?.team?.name ?? 'N/A' }}
                    </p>
                    <p class="text-sm text-gray-500 dark:text-gray-400">
                        Ban {{ props.currentBanner?.ban_number }} &mdash; Round {{ props.currentBanner?.round_number }} of
                        {{ props.draftConfig?.bans_per_user }}
                    </p>
                </div>
            </template>
            <template v-else>
                <img
                    v-if="props.currentPicker?.team?.logo"
                    :src="props.currentPicker.team.logo"
                    class="size-14 rounded-full bg-gray-200 object-cover ring-2 ring-blue-400 dark:bg-gray-700"
                    alt=""
                />
                <div
                    v-else
                    class="flex size-14 shrink-0 items-center justify-center rounded-full bg-blue-100 ring-2 ring-blue-400 dark:bg-blue-900/30"
                >
                    <Swords class="size-6 text-blue-500" />
                </div>
                <div class="min-w-0 flex-1">
                    <p class="truncate text-base font-semibold text-gray-900 dark:text-white">
                        {{ props.currentPicker?.team?.name ?? 'N/A' }}
                    </p>
                    <p class="text-sm text-gray-500 dark:text-gray-400">
                        Round {{ props.currentPicker?.round_number }} &mdash; Pick {{ props.draft?.pick_number }}
                    </p>
                </div>
            </template>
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
        <div v-if="props.showTimer" class="border-t border-gray-100 px-5 py-3 dark:border-white/10">
            <DraftTimerCard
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
        </div>
    </div>
</template>
