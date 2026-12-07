<script setup lang="ts">
import { Clock, Flag } from 'lucide-vue-next';
import { computed } from 'vue';

const props = defineProps<{
    tradeDeadlineAt: string | null;
    freeTradeWindowEndsAt: string | null;
}>();

const tradeDeadlinePassed = computed(() => {
    if (!props.tradeDeadlineAt) {
        return false;
    }

    return new Date(props.tradeDeadlineAt) <= new Date();
});

const freeTradeWindowPassed = computed(() => {
    if (!props.freeTradeWindowEndsAt) {
        return false;
    }

    return new Date(props.freeTradeWindowEndsAt) <= new Date();
});

function formatDeadline(dateStr: string): string {
    return new Date(dateStr).toLocaleString(undefined, {
        month: 'short',
        day: 'numeric',
        year: 'numeric',
        hour: 'numeric',
        minute: '2-digit',
    });
}

function formatDeadlineEastern(dateStr: string): string {
    return new Date(dateStr).toLocaleString('en-US', {
        month: 'short',
        day: 'numeric',
        year: 'numeric',
        hour: 'numeric',
        minute: '2-digit',
        timeZone: 'America/New_York',
        timeZoneName: 'short',
    });
}
</script>

<template>
    <div class="flex flex-col gap-3 empty:hidden">
        <!-- Free trade window badge -->
        <div v-if="freeTradeWindowEndsAt">
            <div
                :class="[
                    'flex items-start gap-2.5 rounded-xl border px-4 py-3',
                    freeTradeWindowPassed
                        ? 'border-muted-foreground/30 bg-muted/40 dark:border-muted-foreground/40 dark:bg-muted/30'
                        : 'border-sky-200 bg-sky-50 dark:border-sky-800 dark:bg-sky-950/30',
                ]"
            >
                <Flag :class="['mt-0.5 size-4 shrink-0', freeTradeWindowPassed ? 'text-muted-foreground' : 'text-sky-600 dark:text-sky-400']" />
                <div>
                    <p :class="['text-sm font-semibold', freeTradeWindowPassed ? 'text-muted-foreground' : 'text-sky-800 dark:text-sky-200']">
                        {{ freeTradeWindowPassed ? 'Free Trade Window Closed' : 'Free Trade Window' }}
                    </p>
                    <p :class="['mt-0.5 text-xs', freeTradeWindowPassed ? 'text-muted-foreground' : 'text-sky-700 dark:text-sky-300']">
                        {{
                            freeTradeWindowPassed
                                ? `No-cost trades ended ${formatDeadlineEastern(freeTradeWindowEndsAt)}`
                                : `No-cost trades end ${formatDeadlineEastern(freeTradeWindowEndsAt)}`
                        }}
                    </p>
                    <p v-if="!freeTradeWindowPassed" class="mt-1 text-xs text-sky-700 dark:text-sky-300">
                        Complete free agency and team trades before the window closes. Times shown in Eastern Time.
                    </p>
                </div>
            </div>
        </div>

        <!-- Trade Deadline badge -->
        <div v-if="tradeDeadlineAt">
            <div
                :class="[
                    'flex items-start gap-2.5 rounded-xl border px-4 py-3',
                    tradeDeadlinePassed
                        ? 'border-destructive/40 bg-destructive/10 dark:border-destructive/60 dark:bg-destructive/20'
                        : 'border-amber-200 bg-amber-50 dark:border-amber-800 dark:bg-amber-950/30',
                ]"
            >
                <Clock :class="['mt-0.5 size-4 shrink-0', tradeDeadlinePassed ? 'text-destructive' : 'text-amber-600 dark:text-amber-400']" />
                <div>
                    <p :class="['text-sm font-semibold', tradeDeadlinePassed ? 'text-destructive' : 'text-amber-800 dark:text-amber-200']">
                        {{ tradeDeadlinePassed ? 'Trade Deadline Passed' : 'Trade Deadline' }}
                    </p>
                    <p :class="['mt-0.5 text-xs', tradeDeadlinePassed ? 'text-destructive/80' : 'text-amber-700 dark:text-amber-300']">
                        {{ formatDeadline(tradeDeadlineAt) }}
                    </p>
                    <p v-if="tradeDeadlinePassed" class="mt-1 text-xs text-destructive/80">Trades are locked.</p>
                </div>
            </div>
        </div>
    </div>
</template>
