<script setup lang="ts">
import { isReverbBroadcastClientConfigured } from '@/lib/broadcasting';
import { RadioTower } from 'lucide-vue-next';
import { computed, ref, watch } from 'vue';

interface TradePokemon {
    id: number;
    league_pokemon: { name: string } | null;
}

export interface LeagueTransaction {
    id: number;
    counterparty: 'team' | 'free_agency';
    draft_points_delta: number | null;
    requesting_team: { id: number; name: string } | null;
    target_team: { id: number; name: string } | null;
    offered_pokemon: TradePokemon[];
    requested_pokemon: TradePokemon[];
    created_at: string;
}

const props = defineProps<{
    transactions: LeagueTransaction[];
}>();

type Trade = LeagueTransaction;

function tradeTransactionLabel(trade: Trade): string {
    if (trade.counterparty === 'free_agency') {
        const offered = trade.offered_pokemon
            .map((tp) => tp.league_pokemon?.name)
            .filter(Boolean)
            .join(', ');
        const taken = trade.requested_pokemon
            .map((tp) => tp.league_pokemon?.name)
            .filter(Boolean)
            .join(', ');
        const parts: string[] = [];
        if (offered) {
            parts.push(`dropped ${offered}`);
        }

        if (taken) {
            parts.push(`picked up ${taken}`);
        }

        if (trade.draft_points_delta != null && trade.draft_points_delta < 0) {
            parts.push(`spent ${Math.abs(trade.draft_points_delta)} draft pts`);
        } else if (trade.draft_points_delta != null && trade.draft_points_delta > 0) {
            parts.push(`gained ${trade.draft_points_delta} draft pts`);
        }

        return parts.join('; ');
    }

    const offeredParts: string[] = trade.offered_pokemon.map((tp) => tp.league_pokemon?.name).filter(Boolean) as string[];
    if (trade.draft_points_delta != null && trade.draft_points_delta < 0) {
        offeredParts.push(`${Math.abs(trade.draft_points_delta)} draft pts`);
    }
    const offered = offeredParts.join(', ');
    const received = trade.requested_pokemon
        .map((tp) => tp.league_pokemon?.name)
        .filter(Boolean)
        .join(', ');
    if (offered && received) {
        return `${offered} ↔ ${received}`;
    }

    if (offered) {
        return `offered ${offered}`;
    }

    return received ? `received ${received}` : '—';
}

function relativeTime(dateStr: string): string {
    const diff = (Date.now() - new Date(dateStr).getTime()) / 1000;
    if (diff < 60) {
        return 'just now';
    }

    if (diff < 3600) {
        return `${Math.floor(diff / 60)}m ago`;
    }

    if (diff < 86400) {
        return `${Math.floor(diff / 3600)}h ago`;
    }

    if (diff < 604800) {
        return `${Math.floor(diff / 86400)}d ago`;
    }

    return new Date(dateStr).toLocaleDateString();
}

// --- League Activity pagination ---
const activityPageSize = 8;
const activityPage = ref(1);

const totalActivityPages = computed(() => Math.ceil(props.transactions.length / activityPageSize));

const paginatedTransactions = computed(() =>
    props.transactions.slice((activityPage.value - 1) * activityPageSize, activityPage.value * activityPageSize),
);

watch(
    () => props.transactions,
    () => {
        activityPage.value = 1;
    },
);
</script>

<template>
    <section class="flex flex-col gap-3">
        <div class="flex items-center justify-between gap-2">
            <div>
                <h2 class="text-lg font-semibold">League Activity</h2>
                <p class="text-xs text-muted-foreground">Completed trades &amp; moves</p>
            </div>
            <span
                v-if="isReverbBroadcastClientConfigured"
                class="flex items-center gap-1 rounded-full bg-green-100 px-2 py-0.5 text-xs font-medium text-green-700 dark:bg-green-900/30 dark:text-green-400"
            >
                <RadioTower class="size-3" />
                Live
            </span>
        </div>

        <div v-if="transactions.length > 0" class="flex flex-col gap-2 rounded-xl border border-border bg-card/60 p-3">
            <div
                v-for="tx in paginatedTransactions"
                :key="tx.id"
                class="flex items-start justify-between gap-3 rounded-lg border border-border bg-background px-3 py-2.5"
            >
                <div class="min-w-0 flex-1">
                    <div class="flex flex-wrap items-center gap-x-1.5 gap-y-0.5 text-xs font-medium text-foreground">
                        <span>{{ tx.requesting_team?.name }}</span>
                        <template v-if="tx.counterparty === 'team' && tx.target_team">
                            <span class="text-muted-foreground">↔</span>
                            <span>{{ tx.target_team.name }}</span>
                        </template>
                        <template v-else>
                            <span class="font-normal text-muted-foreground">via FA</span>
                        </template>
                    </div>
                    <p class="mt-0.5 text-xs text-muted-foreground">{{ tradeTransactionLabel(tx) }}</p>
                </div>
                <span class="shrink-0 text-xs whitespace-nowrap text-muted-foreground">{{ relativeTime(tx.created_at) }}</span>
            </div>

            <!-- Pagination controls -->
            <div v-if="totalActivityPages > 1" class="mt-1 flex items-center justify-between gap-2 border-t border-border pt-2">
                <button
                    type="button"
                    :disabled="activityPage === 1"
                    class="rounded px-2 py-1 text-xs text-muted-foreground transition-colors hover:bg-muted disabled:cursor-not-allowed disabled:opacity-40"
                    @click="activityPage--"
                >
                    ← Prev
                </button>
                <span class="text-xs text-muted-foreground">{{ activityPage }} / {{ totalActivityPages }}</span>
                <button
                    type="button"
                    :disabled="activityPage === totalActivityPages"
                    class="rounded px-2 py-1 text-xs text-muted-foreground transition-colors hover:bg-muted disabled:cursor-not-allowed disabled:opacity-40"
                    @click="activityPage++"
                >
                    Next →
                </button>
            </div>
        </div>

        <div v-else class="rounded-xl border border-dashed border-border bg-muted/20 p-6 text-center">
            <p class="text-sm text-muted-foreground">No completed transactions yet.</p>
            <p class="mt-1 text-xs text-muted-foreground">Accepted trades will appear here.</p>
        </div>
    </section>
</template>
