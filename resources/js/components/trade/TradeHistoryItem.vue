<script setup lang="ts">
import TradeMonStrip from '@/components/trade/TradeMonStrip.vue';
import { tradePokemonToMon, type Trade } from '@/components/trade/tradeTypes';
import { ArrowRight } from 'lucide-vue-next';
import { computed } from 'vue';

const props = defineProps<{ trade: Trade }>();

const isFreeAgency = computed(() => props.trade.counterparty === 'free_agency');
const offered = computed(() => props.trade.offered_pokemon.map(tradePokemonToMon));
const requested = computed(() => props.trade.requested_pokemon.map(tradePokemonToMon));

/** Draft points the requesting team paid (negative delta) or got back (positive delta). */
const pointsPaid = computed(() => Math.max(0, -(props.trade.draft_points_delta ?? 0)));
const pointsGained = computed(() => Math.max(0, props.trade.draft_points_delta ?? 0));

const time = computed(() => new Date(props.trade.created_at).toLocaleTimeString([], { hour: 'numeric', minute: '2-digit' }));
</script>

<template>
    <li class="flex flex-col gap-2 px-4 py-3">
        <div class="flex items-baseline justify-between gap-3">
            <p class="flex min-w-0 flex-wrap items-baseline gap-x-1.5 text-sm font-medium">
                <span>{{ trade.requesting_team?.name ?? '—' }}</span>
                <template v-if="!isFreeAgency && trade.target_team">
                    <span class="text-muted-foreground">traded with</span>
                    <span>{{ trade.target_team.name }}</span>
                </template>
                <span v-else class="text-xs font-normal text-muted-foreground">free agency</span>
            </p>
            <span class="shrink-0 text-xs text-muted-foreground">{{ time }}</span>
        </div>

        <div class="flex flex-col gap-1.5 sm:flex-row sm:items-center sm:gap-3">
            <div class="flex min-w-0 items-center gap-2">
                <span class="w-[4.5rem] shrink-0 text-[11px] font-semibold tracking-wide text-muted-foreground uppercase sm:w-auto">{{
                    isFreeAgency ? 'Dropped' : 'Sent'
                }}</span>
                <TradeMonStrip :mons="offered" :points="pointsPaid" :points-verb="isFreeAgency ? 'paid' : ''" empty-label="—" />
            </div>
            <ArrowRight class="hidden size-4 shrink-0 text-muted-foreground sm:block" aria-hidden="true" />
            <div class="flex min-w-0 items-center gap-2">
                <span class="w-[4.5rem] shrink-0 text-[11px] font-semibold tracking-wide text-muted-foreground uppercase sm:w-auto">{{
                    isFreeAgency ? 'Picked up' : 'Got'
                }}</span>
                <TradeMonStrip :mons="requested" :points="pointsGained" :points-verb="isFreeAgency ? 'refund' : ''" empty-label="—" />
            </div>
        </div>
    </li>
</template>
