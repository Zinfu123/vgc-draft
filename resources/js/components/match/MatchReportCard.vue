<script setup lang="ts">
import { Button } from '@/components/ui/button';
import { useForm } from '@inertiajs/vue3';
import { computed } from 'vue';

interface Side {
    id: number;
    name: string;
}

export interface ReportableSet {
    id: number;
    team1: Side;
    team2: Side;
    replay1: string | null;
    replay2: string | null;
    replay3: string | null;
    reported_by_team_id: number | null;
    reported_team1_score: number | null;
    reported_team2_score: number | null;
    reported_at: string | null;
}

const props = defineProps<{
    set: ReportableSet;
    currentUserTeamId: number | null;
    isUserInSet: boolean;
    isLeagueAdmin: boolean;
    requireTeamSheets: boolean;
    requireReplays: boolean;
    /** Games per set in this league (1 or 3). */
    bestOf: number;
    bothSidesPasteReady: boolean;
    missingPasteTeamNames: string[];
    replayWarnings: string[];
    replayImportError: string | null;
    isImportingReplay: boolean;
}>();

const emit = defineEmits<{
    /** Replays were saved; the page decides whether the team-assignment dialog is still needed. */
    replaysSaved: [];
}>();

const isAdminOnly = computed(() => props.isLeagueAdmin && !props.isUserInSet);

// — Step 1: replays —

const savedLinks = computed(() => [props.set.replay1, props.set.replay2, props.set.replay3].filter((url): url is string => !!url?.trim()));
const hasSavedReplay = computed(() => savedLinks.value.length > 0);

const replayForm = useForm({
    set_id: props.set.id,
    links: savedLinks.value.join('\n'),
});

/** Every Showdown link in the box, however it was pasted (lines, spaces or commas). */
const pastedLinks = computed(() =>
    replayForm.links
        .split(/[\s,]+/)
        .map((link) => link.trim())
        .filter((link) => link !== ''),
);

const tooManyLinks = computed(() => pastedLinks.value.length > 3);

const replayErrors = computed(() =>
    (['replay1', 'replay2', 'replay3'] as const)
        .map((key) => (replayForm.errors as Record<string, string | undefined>)[key])
        .filter((message): message is string => !!message),
);

function saveReplays(): void {
    replayForm
        .transform(() => ({
            set_id: props.set.id,
            replay1: pastedLinks.value[0] ?? '',
            replay2: pastedLinks.value[1] ?? '',
            replay3: pastedLinks.value[2] ?? '',
        }))
        .put(route('sets.update-replays'), {
            preserveScroll: true,
            onSuccess: () => emit('replaysSaved'),
        });
}

// — Step 2: score —

const pendingReport = computed(() => {
    if (props.set.reported_by_team_id === null || props.set.reported_team1_score === null || props.set.reported_team2_score === null) {
        return null;
    }

    const reporter = props.set.reported_by_team_id === props.set.team1.id ? props.set.team1 : props.set.team2;
    const team1Score = Number(props.set.reported_team1_score);
    const team2Score = Number(props.set.reported_team2_score);
    const countsAt = props.set.reported_at ? new Date(new Date(props.set.reported_at).getTime() + 24 * 60 * 60 * 1000) : null;

    return {
        reporterName: reporter.name,
        isMine: props.currentUserTeamId !== null && props.set.reported_by_team_id === props.currentUserTeamId,
        team1Score,
        team2Score,
        winnerName: team1Score > team2Score ? props.set.team1.name : props.set.team2.name,
        countsAtLabel: countsAt
            ? countsAt.toLocaleString(undefined, { weekday: 'short', month: 'short', day: 'numeric', hour: 'numeric', minute: '2-digit' })
            : null,
    };
});

const scoreForm = useForm({
    set_id: props.set.id,
    team1_score: null as number | null,
    team2_score: null as number | null,
    team1_id: props.set.team1.id,
    team2_id: props.set.team2.id,
    command: 'update',
});

/** One button per valid final score for the league's best-of length, from team1's side. */
const resultOptions = computed(() => {
    const winsNeeded = Math.floor(props.bestOf / 2) + 1;
    const team1Wins = Array.from({ length: winsNeeded }, (_, loserWins) => [winsNeeded, loserWins] as const);
    const team2Wins = Array.from({ length: winsNeeded }, (_, loserWins) => [winsNeeded - 1 - loserWins, winsNeeded] as const);

    return [...team1Wins, ...team2Wins].map(([team1Score, team2Score]) => ({
        team1Score,
        team2Score,
        winnerName: team1Score > team2Score ? props.set.team1.name : props.set.team2.name,
    }));
});

function isChosen(team1Score: number, team2Score: number): boolean {
    return scoreForm.team1_score === team1Score && scoreForm.team2_score === team2Score;
}

function chooseResult(team1Score: number, team2Score: number): void {
    scoreForm.team1_score = team1Score;
    scoreForm.team2_score = team2Score;
}

const scoreBlockedReason = computed((): string | null => {
    if (isAdminOnly.value) return null;
    if (props.requireTeamSheets && !props.bothSidesPasteReady) {
        return `Both team sheets are needed before a score can be entered. Missing: ${props.missingPasteTeamNames.join(', ')}. Saving replays fills them in.`;
    }
    if (props.requireReplays && !hasSavedReplay.value) {
        return 'This league needs at least one replay saved before a score can be entered.';
    }
    return null;
});

const canSubmitScore = computed(() => scoreForm.team1_score !== null && scoreForm.team2_score !== null && scoreBlockedReason.value === null);

const setResultError = computed((): string | null => (scoreForm.errors as Record<string, string>).set_result ?? null);

const submitLabel = computed(() => (isAdminOnly.value ? 'Record result' : 'Send score to opponent'));

function submitScore(): void {
    scoreForm.put('/match', { preserveScroll: true, onSuccess: () => scoreForm.reset('team1_score', 'team2_score') });
}

function confirmReport(): void {
    if (!pendingReport.value) return;
    chooseResult(pendingReport.value.team1Score, pendingReport.value.team2Score);
    submitScore();
}
</script>

<template>
    <section class="rounded-xl border border-border bg-card p-4 sm:p-6">
        <h2 class="font-semibold">Report match</h2>
        <p class="mb-5 text-sm text-muted-foreground">
            Replays are the quickest way: once one team has won two games the result is recorded for you and both team sheets are filled in.
            <span v-if="isAdminOnly">As league admin, anything you enter here is final.</span>
        </p>

        <!-- Opponent's report waiting on this coach -->
        <div v-if="pendingReport && !pendingReport.isMine && isUserInSet" class="mb-5 rounded-lg border border-primary/40 bg-primary/5 p-4">
            <p class="text-sm font-medium">
                {{ pendingReport.reporterName }} reported {{ pendingReport.team1Score }}&ndash;{{ pendingReport.team2Score }} ({{
                    pendingReport.winnerName
                }}
                wins).
            </p>
            <p class="mt-1 text-sm text-muted-foreground">
                Confirm it, or pick the right score below to send it back.
                <span v-if="pendingReport.countsAtLabel">It counts automatically on {{ pendingReport.countsAtLabel }}.</span>
            </p>
            <Button class="mt-3" :disabled="scoreForm.processing" @click="confirmReport">Confirm result</Button>
        </div>
        <p v-else-if="pendingReport" class="mb-5 rounded-lg border border-border bg-muted/40 p-4 text-sm">
            <span class="font-medium">
                {{ pendingReport.isMine ? 'You' : pendingReport.reporterName }} reported {{ pendingReport.team1Score }}&ndash;{{
                    pendingReport.team2Score
                }}
                ({{ pendingReport.winnerName }} wins).
            </span>
            <span class="block text-muted-foreground">
                Waiting for {{ pendingReport.isMine ? 'your opponent' : 'the other coach' }} to confirm.
                <span v-if="pendingReport.countsAtLabel">It counts automatically on {{ pendingReport.countsAtLabel }}.</span>
            </span>
        </p>

        <div class="grid grid-cols-1 gap-6 lg:grid-cols-2">
            <!-- Step 1: replays -->
            <div>
                <label for="replay-links" class="text-sm font-medium">1. Replay links <span class="text-muted-foreground">(recommended)</span></label>
                <p class="mb-2 text-xs text-muted-foreground">Paste up to three Showdown replay links, in any order.</p>
                <textarea
                    id="replay-links"
                    v-model="replayForm.links"
                    rows="3"
                    placeholder="https://replay.pokemonshowdown.com/..."
                    class="block w-full rounded-md border border-input bg-background px-3 py-2 text-sm text-foreground placeholder:text-muted-foreground focus:ring-2 focus:ring-ring focus:outline-none"
                />
                <p v-if="tooManyLinks" class="mt-1 text-xs text-destructive">A set has at most three games. Remove the extra links.</p>
                <p v-for="message in replayErrors" :key="message" class="mt-1 text-xs text-destructive">{{ message }}</p>
                <Button class="mt-3" :disabled="replayForm.processing || isImportingReplay || tooManyLinks" @click="saveReplays">
                    {{ replayForm.processing ? 'Reading replays…' : isImportingReplay ? 'Importing…' : 'Save replays' }}
                </Button>
                <p v-if="replayImportError" class="mt-2 text-sm text-destructive">{{ replayImportError }}</p>
                <ul v-if="replayWarnings.length > 0" class="mt-2 space-y-1 text-sm text-amber-700 dark:text-amber-400">
                    <li v-for="warning in replayWarnings" :key="warning">{{ warning }}</li>
                </ul>
            </div>

            <!-- Step 2: score by hand -->
            <div>
                <p class="text-sm font-medium">2. No replays? Pick the final score</p>
                <p class="mb-2 text-xs text-muted-foreground">
                    <template v-if="isAdminOnly">Recorded straight away.</template>
                    <template v-else>Your opponent confirms it, or it counts automatically after 24 hours.</template>
                </p>
                <div class="grid grid-cols-2 gap-2 sm:grid-cols-4" role="radiogroup" aria-label="Set result">
                    <button
                        v-for="option in resultOptions"
                        :key="`${option.team1Score}-${option.team2Score}`"
                        type="button"
                        role="radio"
                        :aria-checked="isChosen(option.team1Score, option.team2Score)"
                        :disabled="scoreBlockedReason !== null"
                        class="flex min-h-14 flex-col items-center justify-center rounded-lg border px-2 py-2 text-center transition-colors disabled:cursor-not-allowed disabled:opacity-50"
                        :class="
                            isChosen(option.team1Score, option.team2Score)
                                ? 'border-primary bg-primary/10 text-foreground'
                                : 'border-border hover:bg-accent/50'
                        "
                        @click="chooseResult(option.team1Score, option.team2Score)"
                    >
                        <span class="font-display text-lg font-bold tabular-nums">{{ option.team1Score }}&ndash;{{ option.team2Score }}</span>
                        <span class="line-clamp-1 text-xs text-muted-foreground">{{ option.winnerName }} wins</span>
                    </button>
                </div>
                <p class="mt-2 text-xs text-muted-foreground">Scores read {{ set.team1.name }} first.</p>
                <p v-if="setResultError" class="mt-2 text-sm text-destructive">{{ setResultError }}</p>
                <p v-else-if="scoreBlockedReason" class="mt-2 text-sm text-amber-700 dark:text-amber-400">{{ scoreBlockedReason }}</p>
                <Button class="mt-3" variant="outline" :disabled="!canSubmitScore || scoreForm.processing" @click="submitScore">
                    {{ scoreForm.processing ? 'Saving…' : submitLabel }}
                </Button>
            </div>
        </div>
    </section>
</template>
