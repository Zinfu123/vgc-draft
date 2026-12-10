<script setup lang="ts">
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { useForm } from '@inertiajs/vue3';
import { CalendarClock, Plus, X } from 'lucide-vue-next';
import { computed, ref, watch } from 'vue';

export interface PendingScheduleRequest {
    id: number;
    proposed_at: string;
    /** Every time offered in this request, first one included. */
    offered_times?: string[];
    proposed_by_user_id: number;
    status: string;
    is_mine: boolean;
}

const MAX_TIMES = 3;

const props = defineProps<{
    setId: number;
    scheduledAt: string | null;
    pendingRequest: PendingScheduleRequest | null;
    isUserInSet: boolean;
}>();

/** The "Request a time / Reschedule" dialog, opened from the page's top bar. */
const requestOpen = defineModel<boolean>('requestOpen', { default: false });
const counterOpen = ref(false);

const requestForm = useForm({ proposed_times: [''] as string[] });
const counterForm = useForm({ action: 'reschedule' as const, proposed_times: [''] as string[] });
const respondForm = useForm({ action: '' as 'accept' | 'decline' | 'cancel', accepted_at: null as string | null });

const offeredTimes = computed<string[]>(() => {
    if (!props.pendingRequest) {
        return [];
    }
    const times = props.pendingRequest.offered_times;
    return times && times.length > 0 ? times : [props.pendingRequest.proposed_at];
});

watch(requestOpen, (open) => {
    if (open) {
        requestForm.reset();
        requestForm.proposed_times = [''];
        requestForm.clearErrors();
    }
});

function openCounterDialog(): void {
    counterForm.reset();
    counterForm.proposed_times = [''];
    counterForm.clearErrors();
    counterOpen.value = true;
}

/**
 * The datetime-local inputs hold wall-clock time with no zone. Send them as UTC ISO strings so the
 * server does not read 8:00 PM Eastern as 8:00 PM UTC.
 */
function filledTimes(times: string[]): string[] {
    return times.filter((time) => time !== '').map((time) => new Date(time).toISOString());
}

/** First validation error for the times list, whichever key Laravel used. */
function timesError(errors: Record<string, string | undefined>): string | undefined {
    const key = Object.keys(errors).find((k) => k.startsWith('proposed_times') || k === 'proposed_at');
    return key ? errors[key] : undefined;
}

function submitRequest(): void {
    requestForm
        .transform((data) => ({ proposed_times: filledTimes(data.proposed_times) }))
        .post(route('sets.schedule-request.store', { set: props.setId }), {
            onSuccess: () => {
                requestOpen.value = false;
            },
        });
}

function submitCounter(): void {
    if (!props.pendingRequest) {
        return;
    }
    counterForm
        .transform((data) => ({ action: data.action, proposed_times: filledTimes(data.proposed_times) }))
        .patch(route('sets.schedule-request.respond', { scheduleRequest: props.pendingRequest.id }), {
            onSuccess: () => {
                counterOpen.value = false;
            },
        });
}

function respond(action: 'accept' | 'decline' | 'cancel', acceptedAt: string | null = null): void {
    if (!props.pendingRequest) {
        return;
    }
    respondForm.action = action;
    respondForm.accepted_at = acceptedAt;
    respondForm.patch(route('sets.schedule-request.respond', { scheduleRequest: props.pendingRequest.id }));
}

function preventKeyboardEntry(e: KeyboardEvent): void {
    if (!['Tab', 'Escape'].includes(e.key)) {
        e.preventDefault();
    }
}

function formatScheduledTime(iso: string): string {
    return new Date(iso).toLocaleString(undefined, {
        weekday: 'short',
        month: 'short',
        day: 'numeric',
        year: 'numeric',
        hour: 'numeric',
        minute: '2-digit',
    });
}
</script>

<template>
    <div>
        <div v-if="props.scheduledAt || props.pendingRequest" class="space-y-4">
            <div v-if="props.scheduledAt" class="flex justify-center">
                <span
                    class="inline-flex items-center gap-1.5 rounded-full bg-green-100 px-3 py-1 text-sm font-medium text-green-800 dark:bg-green-900/50 dark:text-green-300"
                >
                    <CalendarClock class="size-4" />
                    Scheduled: {{ formatScheduledTime(props.scheduledAt) }}
                </span>
            </div>

            <div v-if="props.pendingRequest" class="rounded-xl border border-border bg-card p-4 sm:p-6">
                <div class="mb-3 flex items-center gap-2">
                    <CalendarClock class="size-5 text-primary" />
                    <h2 class="font-semibold">Pending time request</h2>
                </div>
                <p class="mb-2 text-sm text-muted-foreground">
                    {{
                        offeredTimes.length > 1
                            ? props.pendingRequest.is_mine
                                ? 'You offered these times (shown in your local time):'
                                : 'Your opponent offered these times. Pick the one that works (shown in your local time):'
                            : 'Proposed time (shown in your local time):'
                    }}
                </p>
                <ul class="mb-4 space-y-2">
                    <li
                        v-for="time in offeredTimes"
                        :key="time"
                        class="flex flex-wrap items-center justify-between gap-2 rounded-lg border border-border px-3 py-2"
                    >
                        <span class="text-sm font-medium">{{ formatScheduledTime(time) }}</span>
                        <Button
                            v-if="!props.pendingRequest.is_mine && props.isUserInSet"
                            size="sm"
                            :disabled="respondForm.processing"
                            @click="respond('accept', time)"
                        >
                            {{ offeredTimes.length > 1 ? 'Pick this time' : 'Accept' }}
                        </Button>
                    </li>
                </ul>
                <p v-if="respondForm.errors.accepted_at" class="mb-3 text-sm text-destructive">{{ respondForm.errors.accepted_at }}</p>

                <div v-if="props.pendingRequest.is_mine" class="flex flex-wrap items-center gap-3">
                    <p class="text-sm text-muted-foreground italic">Waiting for your opponent to respond…</p>
                    <Button
                        variant="outline"
                        size="sm"
                        :disabled="respondForm.processing"
                        class="border-destructive/60 text-destructive hover:bg-destructive/10 hover:text-destructive"
                        @click="respond('cancel')"
                    >
                        Cancel request
                    </Button>
                </div>
                <div v-else-if="props.isUserInSet" class="flex flex-wrap gap-2">
                    <Button variant="outline" size="sm" :disabled="respondForm.processing" @click="openCounterDialog">
                        {{ offeredTimes.length > 1 ? 'None work, propose others' : 'Propose new time' }}
                    </Button>
                    <Button
                        variant="outline"
                        size="sm"
                        :disabled="respondForm.processing"
                        class="border-destructive/60 text-destructive hover:bg-destructive/10 hover:text-destructive"
                        @click="respond('decline')"
                    >
                        Decline
                    </Button>
                </div>
            </div>
        </div>

        <Dialog v-model:open="requestOpen">
            <DialogContent class="sm:max-w-sm">
                <DialogHeader>
                    <DialogTitle>{{ props.scheduledAt ? 'Reschedule Match' : 'Request a Match Time' }}</DialogTitle>
                    <DialogDescription>
                        Offer up to {{ MAX_TIMES }} times that work for you. Your opponent gets a Discord ping and picks one, or proposes others.
                    </DialogDescription>
                </DialogHeader>
                <div class="space-y-2">
                    <span class="block text-sm font-medium">Times you can play</span>
                    <div v-for="(_, index) in requestForm.proposed_times" :key="index" class="flex items-center gap-2">
                        <input
                            v-model="requestForm.proposed_times[index]"
                            type="datetime-local"
                            :aria-label="`Option ${index + 1}`"
                            class="block w-full rounded-md border border-input bg-background px-3 py-2 text-sm text-foreground focus:ring-2 focus:ring-ring focus:outline-none"
                            @keydown="preventKeyboardEntry"
                        />
                        <Button
                            v-if="requestForm.proposed_times.length > 1"
                            variant="ghost"
                            size="icon"
                            aria-label="Remove this time"
                            @click="requestForm.proposed_times.splice(index, 1)"
                        >
                            <X class="size-4" />
                        </Button>
                    </div>
                    <Button
                        v-if="requestForm.proposed_times.length < MAX_TIMES"
                        variant="outline"
                        size="sm"
                        @click="requestForm.proposed_times.push('')"
                    >
                        <Plus class="size-4" /> Add another time
                    </Button>
                    <p v-if="timesError(requestForm.errors)" class="text-sm text-destructive">{{ timesError(requestForm.errors) }}</p>
                </div>
                <DialogFooter>
                    <Button variant="outline" @click="requestOpen = false">Cancel</Button>
                    <Button :disabled="requestForm.processing || filledTimes(requestForm.proposed_times).length === 0" @click="submitRequest">
                        {{ requestForm.processing ? 'Sending…' : 'Send request' }}
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>

        <Dialog v-model:open="counterOpen">
            <DialogContent class="sm:max-w-sm">
                <DialogHeader>
                    <DialogTitle>Propose Other Times</DialogTitle>
                    <DialogDescription>Offer up to {{ MAX_TIMES }} other times. Your opponent gets a Discord ping.</DialogDescription>
                </DialogHeader>
                <div class="space-y-2">
                    <span class="block text-sm font-medium">Times you can play</span>
                    <div v-for="(_, index) in counterForm.proposed_times" :key="index" class="flex items-center gap-2">
                        <input
                            v-model="counterForm.proposed_times[index]"
                            type="datetime-local"
                            :aria-label="`Option ${index + 1}`"
                            class="block w-full rounded-md border border-input bg-background px-3 py-2 text-sm text-foreground focus:ring-2 focus:ring-ring focus:outline-none"
                            @keydown="preventKeyboardEntry"
                        />
                        <Button
                            v-if="counterForm.proposed_times.length > 1"
                            variant="ghost"
                            size="icon"
                            aria-label="Remove this time"
                            @click="counterForm.proposed_times.splice(index, 1)"
                        >
                            <X class="size-4" />
                        </Button>
                    </div>
                    <Button
                        v-if="counterForm.proposed_times.length < MAX_TIMES"
                        variant="outline"
                        size="sm"
                        @click="counterForm.proposed_times.push('')"
                    >
                        <Plus class="size-4" /> Add another time
                    </Button>
                    <p v-if="timesError(counterForm.errors)" class="text-sm text-destructive">{{ timesError(counterForm.errors) }}</p>
                </div>
                <DialogFooter>
                    <Button variant="outline" @click="counterOpen = false">Cancel</Button>
                    <Button
                        :disabled="counterForm.processing || filledTimes(counterForm.proposed_times).length === 0 || !props.pendingRequest"
                        @click="submitCounter"
                    >
                        {{ counterForm.processing ? 'Sending…' : 'Send times' }}
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    </div>
</template>
