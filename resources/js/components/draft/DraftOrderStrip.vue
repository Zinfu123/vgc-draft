<script setup lang="ts">
import type { DraftTeamSummary } from '@/components/draft/draftRoomTypes';
import { ScrollArea } from '@/components/ui/scroll-area';

interface OrderSlot {
    id: number;
    status: number;
    team: DraftTeamSummary | null;
}

const props = defineProps<{
    isBanPhase: boolean;
    roundNumber: number;
    slots: OrderSlot[];
    currentTeamId: number | null;
}>();

const isCurrent = (slot: OrderSlot): boolean => slot.status === 1 && slot.team?.id === props.currentTeamId;
</script>

<template>
    <div class="overflow-hidden rounded-xl border border-gray-200 bg-white shadow-sm dark:border-white/10 dark:bg-gray-800/50">
        <div class="border-b border-gray-100 px-5 py-3 dark:border-white/10">
            <h2 class="text-xs font-semibold tracking-wider text-gray-500 uppercase dark:text-gray-400">
                {{ props.isBanPhase ? 'Ban Order' : 'Draft Order' }} &mdash; Round {{ props.roundNumber }}
            </h2>
        </div>
        <ScrollArea class="w-full">
            <div class="flex gap-3 px-5 py-4">
                <div
                    v-for="slot in props.slots"
                    :key="slot.id"
                    class="flex min-w-[90px] flex-col items-center gap-1.5 rounded-lg p-3 text-center transition-colors"
                    :class="{
                        'bg-gray-100 opacity-50 dark:bg-gray-700/50': slot.status === 0,
                        'bg-orange-50 ring-2 ring-orange-400 dark:bg-orange-900/20': props.isBanPhase && isCurrent(slot),
                        'bg-blue-50 ring-2 ring-blue-400 dark:bg-blue-900/20': !props.isBanPhase && isCurrent(slot),
                        'bg-gray-50 dark:bg-gray-800/30': slot.status === 1 && !isCurrent(slot),
                    }"
                >
                    <img v-if="slot.team?.logo" :src="slot.team.logo" class="size-10 rounded-full bg-gray-200 object-cover dark:bg-gray-700" alt="" />
                    <div v-else class="size-10 rounded-full bg-gray-200 dark:bg-gray-700" />
                    <p class="w-full truncate text-xs font-medium text-gray-900 dark:text-white">{{ slot.team?.name }}</p>
                    <span class="text-xs text-gray-500 dark:text-gray-400">{{ slot.team?.draft_points }} pts</span>
                    <span v-if="slot.status === 0" class="text-xs text-gray-400 dark:text-gray-500">✓ Done</span>
                    <span
                        v-else-if="slot.team?.id === props.currentTeamId"
                        class="text-xs font-bold"
                        :class="props.isBanPhase ? 'text-orange-600 dark:text-orange-400' : 'text-blue-600 dark:text-blue-400'"
                        >{{ props.isBanPhase ? 'Banning' : 'Picking' }}</span
                    >
                    <span v-else class="text-xs text-gray-400 dark:text-gray-500">Waiting</span>
                </div>
            </div>
        </ScrollArea>
    </div>
</template>
