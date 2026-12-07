<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { CalendarClock, MessageSquare, Swords } from 'lucide-vue-next';

export interface NextSet {
    id: number;
    round: number;
    scheduled_at: string | null;
    opponent_name: string;
    unread_message_count: number;
    pending_schedule_request: { id: number; proposed_at: string; is_mine: boolean } | null;
}

defineProps<{
    nextSet: NextSet;
}>();
</script>

<template>
    <Link
        :href="route('sets.show', { set_id: nextSet.id })"
        class="group block rounded-xl border border-border bg-card/80 px-4 py-3 shadow-sm transition-colors hover:bg-accent"
    >
        <div class="mb-2 flex items-center gap-2">
            <Swords class="size-4 shrink-0 text-primary" />
            <span class="text-sm font-semibold">Next Match</span>
            <span class="ml-auto text-xs text-muted-foreground">Round {{ nextSet.round }}</span>
        </div>
        <p class="text-base font-semibold text-foreground">vs {{ nextSet.opponent_name }}</p>
        <p class="mt-0.5 text-xs text-muted-foreground">
            {{
                nextSet.scheduled_at
                    ? new Date(nextSet.scheduled_at).toLocaleString(undefined, {
                          weekday: 'short',
                          month: 'short',
                          day: 'numeric',
                          hour: 'numeric',
                          minute: '2-digit',
                      })
                    : 'Not yet scheduled'
            }}
        </p>
        <div v-if="nextSet.unread_message_count > 0 || nextSet.pending_schedule_request" class="mt-2.5 flex flex-wrap gap-2">
            <span
                v-if="nextSet.unread_message_count > 0"
                class="inline-flex items-center gap-1 rounded-full bg-primary/10 px-2 py-0.5 text-xs font-medium text-primary dark:bg-primary/20"
            >
                <MessageSquare class="size-3" />
                {{ nextSet.unread_message_count }} unread
            </span>
            <span
                v-if="nextSet.pending_schedule_request && !nextSet.pending_schedule_request.is_mine"
                class="inline-flex items-center gap-1 rounded-full bg-amber-100 px-2 py-0.5 text-xs font-medium text-amber-800 dark:bg-amber-900/40 dark:text-amber-300"
            >
                <CalendarClock class="size-3" />
                Time request — respond
            </span>
            <span
                v-else-if="nextSet.pending_schedule_request && nextSet.pending_schedule_request.is_mine"
                class="inline-flex items-center gap-1 rounded-full bg-muted px-2 py-0.5 text-xs font-medium text-muted-foreground"
            >
                <CalendarClock class="size-3" />
                Time request pending
            </span>
        </div>
    </Link>
</template>
