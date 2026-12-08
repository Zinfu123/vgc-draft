<script setup lang="ts">
import TradeMonStrip from '@/components/trade/TradeMonStrip.vue';
import type { TradeMon } from '@/components/trade/tradeTypes';
import { ArrowLeftRight } from 'lucide-vue-next';

withDefaults(
    defineProps<{
        giveLabel: string;
        getLabel: string;
        give: TradeMon[];
        get: TradeMon[];
        givePoints?: number;
        getPoints?: number;
    }>(),
    { givePoints: 0, getPoints: 0 },
);
</script>

<template>
    <div class="grid items-start gap-3 sm:grid-cols-[1fr_auto_1fr]">
        <div class="min-w-0">
            <p class="mb-1.5 text-[11px] font-semibold tracking-wide text-muted-foreground uppercase">{{ giveLabel }}</p>
            <TradeMonStrip :mons="give" :points="givePoints" />
        </div>
        <ArrowLeftRight class="hidden size-4 self-center text-muted-foreground sm:block" aria-hidden="true" />
        <div class="min-w-0">
            <p class="mb-1.5 text-[11px] font-semibold tracking-wide text-muted-foreground uppercase">{{ getLabel }}</p>
            <TradeMonStrip :mons="get" :points="getPoints" />
        </div>
    </div>
</template>
