<script setup lang="ts">
import TradeSwap from '@/components/trade/TradeSwap.vue';
import { tradePokemonToMon, type Trade } from '@/components/trade/tradeTypes';
import { Button } from '@/components/ui/button';
import { computed } from 'vue';

const props = defineProps<{
    trade: Trade;
    kind: 'incoming' | 'outgoing';
    /** Disables the actions while a response is being sent. */
    busy?: boolean;
}>();

defineEmits<{ accept: []; decline: []; cancel: [] }>();

const offered = computed(() => props.trade.offered_pokemon.map(tradePokemonToMon));
const requested = computed(() => props.trade.requested_pokemon.map(tradePokemonToMon));
const pointsOffered = computed(() => Math.max(0, -(props.trade.draft_points_delta ?? 0)));

const sentAt = computed(() => new Date(props.trade.created_at).toLocaleDateString([], { month: 'short', day: 'numeric' }));
</script>

<template>
    <article
        class="flex flex-col gap-4 rounded-xl border bg-card p-4 shadow-sm"
        :class="kind === 'incoming' ? 'border-primary/40' : 'border-border/80'"
    >
        <header class="flex items-center justify-between gap-2">
            <p class="text-sm font-semibold">
                <template v-if="kind === 'incoming'">From {{ trade.requesting_team.name }}</template>
                <template v-else>To {{ trade.target_team?.name ?? '—' }}</template>
            </p>
            <span class="text-xs text-muted-foreground">Sent {{ sentAt }}</span>
        </header>

        <!-- Always shown from the viewer's side: what you give and what you get. -->
        <TradeSwap
            v-if="kind === 'incoming'"
            give-label="You give"
            get-label="You get"
            :give="requested"
            :get="offered"
            :get-points="pointsOffered"
        />
        <TradeSwap v-else give-label="You give" get-label="You get" :give="offered" :give-points="pointsOffered" :get="requested" />

        <div class="flex gap-2">
            <template v-if="kind === 'incoming'">
                <Button size="sm" :disabled="busy" @click="$emit('accept')">Accept…</Button>
                <Button size="sm" variant="outline" :disabled="busy" @click="$emit('decline')">Decline</Button>
            </template>
            <Button v-else size="sm" variant="outline" :disabled="busy" @click="$emit('cancel')">Cancel request</Button>
        </div>
    </article>
</template>
