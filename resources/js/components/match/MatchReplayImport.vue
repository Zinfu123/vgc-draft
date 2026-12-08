<script setup lang="ts">
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { useForm } from '@inertiajs/vue3';
import { computed, nextTick, ref, watch } from 'vue';

interface Side {
    id: number;
    name: string;
}

export interface SavedReplayOption {
    slot: number;
    label: string;
    url: string;
}

const props = defineProps<{
    setId: number;
    team1: Side;
    team2: Side;
    savedReplays: SavedReplayOption[];
}>();

/** "Confirm team assignment" dialog, shown when Showdown names can't be matched to teams. */
const open = defineModel<boolean>('open', { default: false });

const form = useForm({
    set_id: props.setId,
    replay_slot: 1,
    p1_team_id: props.team1.id,
});

const previewLoading = ref(false);
const previewError = ref<string | null>(null);
const previewData = ref<{
    p1_name: string;
    p2_name: string;
    suggested_p1_team_id: number | null;
    needs_manual_p1_map: boolean;
} | null>(null);
const skipNextPreviewFetch = ref(false);

function readXsrfToken(): string {
    const match = document.cookie.match(/(?:^|; )XSRF-TOKEN=([^;]*)/);
    return match ? decodeURIComponent(match[1]) : '';
}

async function fetchPreview(): Promise<void> {
    previewLoading.value = true;
    previewError.value = null;
    previewData.value = null;
    try {
        const res = await fetch(route('sets.preview-replay-players'), {
            method: 'POST',
            credentials: 'same-origin',
            headers: {
                'Content-Type': 'application/json',
                Accept: 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
                'X-XSRF-TOKEN': readXsrfToken(),
            },
            body: JSON.stringify({ set_id: props.setId, replay_slot: form.replay_slot }),
        });
        const json = (await res.json().catch(() => ({}))) as {
            ok?: boolean;
            message?: string;
            errors?: string[];
            p1_name?: string;
            p2_name?: string;
            suggested_p1_team_id?: number | null;
            needs_manual_p1_map?: boolean;
        };
        if (!res.ok || !json.ok) {
            previewError.value =
                json.message || (Array.isArray(json.errors) ? json.errors.join(' ') : null) || 'Could not read Showdown players from this replay.';
            form.p1_team_id = props.team1.id;
            return;
        }
        previewData.value = {
            p1_name: json.p1_name ?? '',
            p2_name: json.p2_name ?? '',
            suggested_p1_team_id: json.suggested_p1_team_id ?? null,
            needs_manual_p1_map: !!json.needs_manual_p1_map,
        };
        form.p1_team_id = json.suggested_p1_team_id != null && !json.needs_manual_p1_map ? json.suggested_p1_team_id : props.team1.id;
    } catch {
        previewError.value = 'Could not load replay preview.';
        form.p1_team_id = props.team1.id;
    } finally {
        previewLoading.value = false;
    }
}

watch(open, (isOpen) => {
    if (!isOpen) {
        previewError.value = null;
        previewData.value = null;
        return;
    }
    if (skipNextPreviewFetch.value) {
        skipNextPreviewFetch.value = false;
        return;
    }
    const first = props.savedReplays[0];
    if (first) form.replay_slot = first.slot;
    form.p1_team_id = props.team1.id;
    form.clearErrors();
    void fetchPreview();
});

watch(
    () => form.replay_slot,
    () => {
        if (open.value) void fetchPreview();
    },
);

/**
 * After replays are saved: import rosters from the first saved replay straight away when the
 * Showdown names match the teams, otherwise open the dialog so the player can pick.
 */
async function importFirstSavedReplay(): Promise<void> {
    await nextTick();
    const first = props.savedReplays[0];
    if (!first) return;

    form.replay_slot = first.slot;
    form.p1_team_id = props.team1.id;
    form.clearErrors();

    await fetchPreview();

    if (!previewError.value && previewData.value && !previewData.value.needs_manual_p1_map && previewData.value.suggested_p1_team_id !== null) {
        form.p1_team_id = previewData.value.suggested_p1_team_id;
        form.post(route('sets.import-replay-teams'), { preserveScroll: true });
    } else {
        skipNextPreviewFetch.value = true;
        open.value = true;
    }
}

function submit(): void {
    form.post(route('sets.import-replay-teams'), {
        preserveScroll: true,
        onSuccess: () => {
            open.value = false;
        },
    });
}

const isImporting = computed(() => form.processing);

defineExpose({ importFirstSavedReplay, isImporting });
</script>

<template>
    <Dialog v-model:open="open">
        <DialogContent class="max-h-[90vh] overflow-y-auto sm:max-w-md">
            <DialogHeader>
                <DialogTitle>Confirm team assignment</DialogTitle>
                <DialogDescription>
                    Showdown usernames couldn't be matched automatically. Choose which team was Showdown player 1 so rosters can be imported
                    correctly.
                </DialogDescription>
            </DialogHeader>

            <div class="space-y-4">
                <fieldset>
                    <legend class="text-sm font-medium">Which replay?</legend>
                    <div class="mt-2 space-y-2">
                        <label
                            v-for="opt in props.savedReplays"
                            :key="opt.slot"
                            class="flex cursor-pointer items-start gap-2 rounded-md border border-transparent p-2 hover:bg-muted/50"
                        >
                            <input v-model.number="form.replay_slot" type="radio" name="replay_slot_import" class="mt-1" :value="opt.slot" />
                            <span class="text-sm">
                                <span class="font-medium">{{ opt.label }}</span>
                                <span class="block truncate text-xs text-muted-foreground">{{ opt.url }}</span>
                            </span>
                        </label>
                    </div>
                    <p v-if="form.errors.replay_slot" class="mt-1 text-sm text-destructive">{{ form.errors.replay_slot }}</p>
                </fieldset>

                <p v-if="previewLoading" class="text-sm text-muted-foreground">Reading replay…</p>
                <p v-else-if="previewError" class="text-sm text-destructive">{{ previewError }}</p>
                <template v-else-if="previewData">
                    <p class="text-sm text-muted-foreground">
                        Showdown: <span class="font-medium text-foreground">{{ previewData.p1_name }}</span> vs
                        <span class="font-medium text-foreground">{{ previewData.p2_name }}</span>
                    </p>
                    <p
                        v-if="!previewData.needs_manual_p1_map && previewData.suggested_p1_team_id"
                        class="text-sm font-medium text-green-700 dark:text-green-400"
                    >
                        p1 matched to {{ previewData.suggested_p1_team_id === props.team1.id ? props.team1.name : props.team2.name }}.
                    </p>
                    <p v-else class="text-sm text-muted-foreground">Could not auto-match — choose below.</p>
                </template>

                <fieldset v-if="previewLoading || !previewData || previewData.needs_manual_p1_map">
                    <legend class="text-sm font-medium">Showdown p1 is</legend>
                    <div class="mt-2 space-y-2">
                        <label v-for="team in [props.team1, props.team2]" :key="team.id" class="flex cursor-pointer items-center gap-2">
                            <input v-model.number="form.p1_team_id" type="radio" name="p1_team_import" :value="team.id" />
                            <span class="text-sm">{{ team.name }}</span>
                        </label>
                    </div>
                    <p v-if="form.errors.p1_team_id" class="mt-1 text-sm text-destructive">{{ form.errors.p1_team_id }}</p>
                </fieldset>

                <p v-if="form.errors.set_id" class="text-sm text-destructive">{{ form.errors.set_id }}</p>
            </div>

            <DialogFooter class="flex-wrap gap-2">
                <Button variant="outline" @click="open = false">Cancel</Button>
                <Button :disabled="form.processing || props.savedReplays.length === 0" @click="submit">Confirm &amp; import</Button>
            </DialogFooter>
        </DialogContent>
    </Dialog>
</template>
