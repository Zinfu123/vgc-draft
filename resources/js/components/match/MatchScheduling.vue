<script setup lang="ts">
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { useForm } from '@inertiajs/vue3';
import { CalendarClock } from 'lucide-vue-next';
import { ref, watch } from 'vue';

export interface PendingScheduleRequest {
    id: number;
    proposed_at: string;
    proposed_by_user_id: number;
    status: string;
    is_mine: boolean;
}

const props = defineProps<{
    setId: number;
    scheduledAt: string | null;
    pendingRequest: PendingScheduleRequest | null;
    isUserInSet: boolean;
}>();

/** The "Request a time / Reschedule" dialog, opened from the page's top bar. */
const requestOpen = defineModel<boolean>('requestOpen', { default: false });
const counterOpen = ref(false);

const requestForm = useForm({ proposed_at: '' });
const counterForm = useForm({ action: 'reschedule' as const, proposed_at: '' });
const respondForm = useForm({ action: '' as 'accept' | 'decline' | 'cancel' });

watch(requestOpen, (open) => {
    if (open) {
        requestForm.reset();
        requestForm.clearErrors();
    }
});

function openCounterDialog(): void {
    counterForm.reset();
    counterForm.clearErrors();
    counterOpen.value = true;
}

function submitRequest(): void {
    requestForm.post(route('sets.schedule-request.store', { set: props.setId }), {
        onSuccess: () => {
            requestOpen.value = false;
        },
    });
}

function submitCounter(): void {
    if (!props.pendingRequest) {
        return;
    }
    counterForm.patch(route('sets.schedule-request.respond', { scheduleRequest: props.pendingRequest.id }), {
        onSuccess: () => {
            counterOpen.value = false;
        },
    });
}

function respond(action: 'accept' | 'decline' | 'cancel'): void {
    if (!props.pendingRequest) {
        return;
    }
    respondForm.action = action;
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
                <p class="mb-4 text-sm text-muted-foreground">
                    Proposed time:
                    <span class="font-medium text-foreground">{{ formatScheduledTime(props.pendingRequest.proposed_at) }}</span>
                </p>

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
                    <Button size="sm" :disabled="respondForm.processing" @click="respond('accept')">Accept</Button>
                    <Button variant="outline" size="sm" :disabled="respondForm.processing" @click="openCounterDialog">Propose new time</Button>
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
                        {{
                            props.scheduledAt
                                ? 'Propose a new date and time. Your opponent will be notified on Discord and can accept, decline, or counter-propose.'
                                : 'Propose a date and time to play. Your opponent will be notified on Discord and can accept, decline, or propose a new time.'
                        }}
                    </DialogDescription>
                </DialogHeader>
                <div>
                    <label for="schedule-request-time" class="mb-1.5 block text-sm font-medium">Proposed date &amp; time</label>
                    <input
                        id="schedule-request-time"
                        v-model="requestForm.proposed_at"
                        type="datetime-local"
                        class="block w-full rounded-md border border-input bg-background px-3 py-2 text-sm text-foreground focus:ring-2 focus:ring-ring focus:outline-none"
                        @keydown="preventKeyboardEntry"
                    />
                    <p v-if="requestForm.errors.proposed_at" class="mt-1 text-sm text-destructive">{{ requestForm.errors.proposed_at }}</p>
                </div>
                <DialogFooter>
                    <Button variant="outline" @click="requestOpen = false">Cancel</Button>
                    <Button :disabled="requestForm.processing || !requestForm.proposed_at" @click="submitRequest">
                        {{ requestForm.processing ? 'Sending…' : 'Send request' }}
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>

        <Dialog v-model:open="counterOpen">
            <DialogContent class="sm:max-w-sm">
                <DialogHeader>
                    <DialogTitle>Propose a New Time</DialogTitle>
                    <DialogDescription>Suggest an alternative date and time. Your opponent will be notified on Discord.</DialogDescription>
                </DialogHeader>
                <div>
                    <label for="schedule-counter-time" class="mb-1.5 block text-sm font-medium">New proposed date &amp; time</label>
                    <input
                        id="schedule-counter-time"
                        v-model="counterForm.proposed_at"
                        type="datetime-local"
                        class="block w-full rounded-md border border-input bg-background px-3 py-2 text-sm text-foreground focus:ring-2 focus:ring-ring focus:outline-none"
                        @keydown="preventKeyboardEntry"
                    />
                    <p v-if="counterForm.errors.proposed_at" class="mt-1 text-sm text-destructive">{{ counterForm.errors.proposed_at }}</p>
                </div>
                <DialogFooter>
                    <Button variant="outline" @click="counterOpen = false">Cancel</Button>
                    <Button :disabled="counterForm.processing || !counterForm.proposed_at || !props.pendingRequest" @click="submitCounter">
                        {{ counterForm.processing ? 'Sending…' : 'Propose new time' }}
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    </div>
</template>
