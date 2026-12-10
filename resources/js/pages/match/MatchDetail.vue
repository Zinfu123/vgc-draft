<script setup lang="ts">
import LeagueSectionNav from '@/components/league/LeagueSectionNav.vue';
import MatchChat from '@/components/match/MatchChat.vue';
import MatchGames, { type MatchGame } from '@/components/match/MatchGames.vue';
import MatchPasteSide from '@/components/match/MatchPasteSide.vue';
import MatchReplayImport, { type SavedReplayOption } from '@/components/match/MatchReplayImport.vue';
import MatchReportCard from '@/components/match/MatchReportCard.vue';
import MatchScheduling, { type PendingScheduleRequest } from '@/components/match/MatchScheduling.vue';
import MatchScoreboard, { type ScoreboardTeam } from '@/components/match/MatchScoreboard.vue';
import MatchTeamPanel from '@/components/match/MatchTeamPanel.vue';
import { Button } from '@/components/ui/button';
import { Sheet, SheetContent, SheetHeader, SheetTitle, SheetTrigger } from '@/components/ui/sheet';
import AppLayout from '@/layouts/AppLayout.vue';
import { isReverbBroadcastClientConfigured } from '@/lib/broadcasting';
import { type BreadcrumbItem } from '@/types';
import { Head, Link, useForm, usePage } from '@inertiajs/vue3';
import { useEchoPublic } from '@laravel/echo-vue';
import { CalendarClock, ExternalLink, MessageSquare, NotebookPen } from 'lucide-vue-next';
import { computed, ref, watch } from 'vue';

const page = usePage();

interface Set {
    id: number;
    league_id: number;
    pool_id: number;
    round: number;
    team1: {
        id: number;
        name: string;
        logo: string | null;
        showdown_username?: string | null;
        user: {
            id: number;
            name: string;
            showdown_username?: string | null;
        };
        pokemon: Array<{
            id: number;
            name: string;
            pokemon: {
                id: number;
                name: string;
                sprite_url: string;
                type1: string;
                type2?: string;
            };
            cost: number;
        }>;
    };
    team2: {
        id: number;
        name: string;
        logo: string | null;
        showdown_username?: string | null;
        user: {
            id: number;
            name: string;
            showdown_username?: string | null;
        };
        pokemon: Array<{
            id: number;
            name: string;
            pokemon: {
                id: number;
                name: string;
                sprite_url: string;
                type1: string;
                type2?: string;
            };
            cost: number;
        }>;
    };
    team1_score: number | null;
    team2_score: number | null;
    team1_pokepaste: string | null;
    team2_pokepaste: string | null;
    replay1: string | null;
    replay2: string | null;
    replay3: string | null;
    winner_id: number | null;
    winner_name: string;
    winner_logo: string | null;
    status: number;
    scheduled_at: string | null;
    reported_by_team_id: number | null;
    reported_team1_score: number | null;
    reported_team2_score: number | null;
    reported_at: string | null;
}

interface CurrentUserTeam {
    id: number;
}

interface MatchPokepastePayload {
    pokepaste_public_id: string;
}

interface AdminMatchPokepastes {
    team1: MatchPokepastePayload;
    team2: MatchPokepastePayload;
}

interface MatchPokepasteSides {
    team1: { public_id: string; has_data: boolean } | null;
    team2: { public_id: string; has_data: boolean } | null;
}

interface MatchMessage {
    id: number;
    set_id: number;
    user_id: number;
    user_name: string;
    body: string;
    is_read: boolean;
    created_at: string;
}

interface Props {
    set: Set;
    league?: { id: number; name: string } | null;
    currentUserTeam: CurrentUserTeam | null;
    matchPokepaste: MatchPokepastePayload | null;
    adminMatchPokepastes?: AdminMatchPokepastes | null;
    matchPokepasteSides: MatchPokepasteSides;
    isLeagueAdmin: boolean;
    requireTeamMatchPokepasteBeforeResults?: boolean;
    requireReplaysBeforeResults?: boolean;
    /** Games per set in this league (1 or 3). */
    bestOf?: number;
    matchMessages?: MatchMessage[];
    isParticipant?: boolean;
    pendingScheduleRequest?: PendingScheduleRequest | null;
    games?: MatchGame[];
    playoffStage?: string | null;
}

const props = defineProps<Props>();
const setId = props.set.id;

const authUserId = computed((): number | null => {
    const u = page.props.auth?.user as { id?: number } | undefined;
    return u?.id ?? null;
});

const flashSuccess = computed((): string | null => {
    const f = page.props.flash as { success?: string } | undefined;
    return f?.success ?? null;
});

/** Games from the last replay save that couldn't be read, explained for the coach. */
const replayWarnings = computed((): string[] => {
    const f = page.props.flash as { replayWarnings?: string[] } | undefined;
    return f?.replayWarnings ?? [];
});

// — Chat —
const chatSheetOpen = ref(false);
const localUnreadCount = ref(0);

watch(
    () => props.matchMessages,
    (messages) => {
        if (messages !== undefined) {
            const userId = authUserId.value;
            localUnreadCount.value = messages.filter((m) => m.user_id !== userId && !m.is_read).length;
        }
    },
    { once: true },
);

watch(chatSheetOpen, (open) => {
    if (open) {
        localUnreadCount.value = 0;
        void markMessagesRead();
    }
});

function readXsrfToken(): string {
    const match = document.cookie.match(/(?:^|; )XSRF-TOKEN=([^;]*)/);
    return match ? decodeURIComponent(match[1]) : '';
}

async function markMessagesRead(): Promise<void> {
    if (!props.isParticipant) {
        return;
    }
    try {
        await fetch(route('sets.messages.mark-read', { set: props.set.id }), {
            method: 'POST',
            credentials: 'same-origin',
            headers: {
                'X-Requested-With': 'XMLHttpRequest',
                'X-XSRF-TOKEN': readXsrfToken(),
            },
        });
    } catch {
        // silently fail — badge will reset on next page load
    }
}

// — Scheduling —
const scheduleRequestDialogOpen = ref(false);

// — Echo —
type SetModel = { id: number; status: number };
const echoEvent = ref<SetModel>({ id: setId, status: props.set.status });
if (isReverbBroadcastClientConfigured) {
    useEchoPublic<SetModel>(`set_updated.${setId}`, 'SetUpdatedEvent', (e) => {
        echoEvent.value = { id: e.id, status: e.status };
    });

    useEchoPublic<MatchMessage>(`match.chat.${setId}`, 'MatchMessageSentEvent', (e) => {
        if (e.user_id !== authUserId.value) {
            if (chatSheetOpen.value) {
                void markMessagesRead();
            } else {
                localUnreadCount.value++;
            }
        }
    });
}

// — State —
const isSetCompleted = computed(() => echoEvent.value.status === 0 || props.set.status === 0);
const isUserInSet = computed(() => {
    if (!props.currentUserTeam) return false;
    return props.set.team1.id === props.currentUserTeam.id || props.set.team2.id === props.currentUserTeam.id;
});
const canManageSetResult = computed(() => isUserInSet.value || props.isLeagueAdmin);
const bothSidesPasteReady = computed(() => !!(props.matchPokepasteSides.team1?.has_data && props.matchPokepasteSides.team2?.has_data));

const winnerTeam = computed(() => {
    if (!props.set.winner_id) return null;
    return props.set.winner_id === props.set.team1.id ? props.set.team1 : props.set.team2;
});

function showdownDisplay(team: { showdown_username?: string | null; user: { showdown_username?: string | null } }): string {
    return team.showdown_username?.trim() || team.user.showdown_username?.trim() || '';
}

function scoreboardTeam(team: Set['team1']): ScoreboardTeam {
    const showdown = showdownDisplay(team);
    return {
        id: team.id,
        name: team.name,
        logo: team.logo,
        coach: team.user.name,
        showdown,
        promptShowdown: !showdown && authUserId.value !== null && team.user.id === authUserId.value,
    };
}

// — Pastes —
function participantPasteEditorHref(teamId: number): string | null {
    if (!props.matchPokepaste || !isUserInSet.value || props.currentUserTeam?.id !== teamId) {
        return null;
    }

    return `/pokepaste/${props.matchPokepaste.pokepaste_public_id}`;
}

function adminPasteEditorHref(team: 'team1' | 'team2', teamId: number): string | null {
    if (!props.isLeagueAdmin || isSetCompleted.value || participantPasteEditorHref(teamId) !== null) {
        return null;
    }

    const payload = props.adminMatchPokepastes?.[team];
    if (!payload?.pokepaste_public_id) {
        return null;
    }

    return `/pokepaste/${payload.pokepaste_public_id}`;
}

const pasteSides = computed(() =>
    (['team1', 'team2'] as const).map((key) => {
        const team = props.set[key];
        const adminHref = adminPasteEditorHref(key, team.id);
        return {
            key,
            teamName: team.name,
            editorHref: participantPasteEditorHref(team.id) ?? adminHref,
            editingAsAdmin: adminHref !== null,
            side: props.matchPokepasteSides[key],
        };
    }),
);

// — Replays —
const replaySlots = [
    { key: 'replay1', label: 'Game 1' },
    { key: 'replay2', label: 'Game 2' },
    { key: 'replay3', label: 'Game 3' },
] as const;

const savedReplayOptions = computed((): SavedReplayOption[] =>
    replaySlots
        .map((slot, index) => ({ slot: index + 1, label: slot.label, url: props.set[slot.key]?.trim() ?? '' }))
        .filter((option) => option.url !== ''),
);

const replayImportError = computed((): string | null => (page.props.errors as Record<string, string> | undefined)?.replay_import ?? null);

const replayUrlsByGame = computed(
    (): Record<number, string> => Object.fromEntries(savedReplayOptions.value.map((option) => [option.slot, option.url])),
);

const importReplayModalOpen = ref(false);
const replayImport = ref<InstanceType<typeof MatchReplayImport> | null>(null);
const isImportingReplay = computed(() => replayImport.value?.isImporting ?? false);

const missingPasteTeamNames = computed(() =>
    (['team1', 'team2'] as const).filter((key) => !props.matchPokepasteSides[key]?.has_data).map((key) => props.set[key].name),
);

/**
 * The server fills both team sheets and records the result when it can match the Showdown names.
 * If the league needs team sheets and they're still missing, ask which side was which.
 */
function onReplaysSaved(): void {
    if (!isSetCompleted.value && props.requireTeamMatchPokepasteBeforeResults && !bothSidesPasteReady.value) {
        void replayImport.value?.importFirstSavedReplay();
    }
}

const reopenForm = useForm({
    command: 'reopen' as const,
    set_id: props.set.id,
});

function handleReopenMatch(): void {
    if (!confirm('Reopen this match? The set result will be cleared and players can submit a new result.')) return;
    reopenForm.put('/match');
}

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Leagues', href: '/leagues' },
    { title: props.league?.name ?? 'League', href: `/leagues/${props.set.league_id}` },
    { title: 'Matches', href: `/leagues/${props.set.league_id}/schedule` },
    { title: props.playoffStage ?? `Round ${props.set.round}`, href: `/match/set/${props.set.id}` },
];
</script>

<template>
    <AppLayout :breadcrumbs="breadcrumbs">
        <Head :title="`${set.team1.name} vs ${set.team2.name}`" />

        <div class="mx-auto w-full max-w-screen-xl space-y-6 px-4 pt-4 pb-24 sm:px-6 md:pb-12 lg:px-8">
            <LeagueSectionNav
                :league-id="set.league_id"
                section="schedule"
                :is-admin="isLeagueAdmin"
                :draft-completed="true"
                :has-team="currentUserTeam !== null"
            />

            <!-- Chat + scheduling (match players only, active matches only) -->
            <div v-if="isUserInSet" class="flex flex-wrap justify-end gap-2">
                <Button variant="outline" size="sm" class="gap-1.5" as-child>
                    <Link :href="route('match-prep.index', { league_id: set.league_id, set: set.id })">
                        <NotebookPen class="size-4" />
                        Prep for this match
                    </Link>
                </Button>
                <template v-if="isSetCompleted" />
                <template v-else-if="matchMessages === undefined">
                    <div class="h-9 w-24 animate-pulse rounded-md bg-muted" />
                    <div class="h-9 w-32 animate-pulse rounded-md bg-muted" />
                </template>
                <template v-else>
                    <Button variant="outline" size="sm" class="gap-1.5" @click="scheduleRequestDialogOpen = true">
                        <CalendarClock class="size-4" />
                        {{ set.scheduled_at ? 'Reschedule' : 'Request a Time' }}
                    </Button>
                    <Sheet v-model:open="chatSheetOpen">
                        <SheetTrigger as-child>
                            <Button variant="outline" size="sm" class="gap-1.5">
                                <MessageSquare class="size-4" />
                                Chat
                                <span
                                    v-if="localUnreadCount > 0"
                                    class="ml-0.5 flex h-4 min-w-4 items-center justify-center rounded-full bg-primary px-1 text-xs text-primary-foreground"
                                >
                                    {{ localUnreadCount }}
                                </span>
                            </Button>
                        </SheetTrigger>
                        <SheetContent side="right" class="flex w-full flex-col p-0 sm:max-w-md">
                            <SheetHeader class="shrink-0 border-b border-border px-4 py-3">
                                <SheetTitle class="text-base">Chat</SheetTitle>
                            </SheetHeader>
                            <div class="flex-1 overflow-hidden">
                                <MatchChat :set-id="set.id" :initial-messages="matchMessages" :current-user-id="authUserId ?? 0" />
                            </div>
                        </SheetContent>
                    </Sheet>
                </template>
            </div>

            <MatchScoreboard
                :round="set.round"
                :stage-label="playoffStage ?? null"
                :team1="scoreboardTeam(set.team1)"
                :team2="scoreboardTeam(set.team2)"
                :team1-score="set.team1_score"
                :team2-score="set.team2_score"
                :is-completed="isSetCompleted"
                :winner-name="winnerTeam?.name ?? null"
            />

            <p v-if="flashSuccess" class="text-center text-sm font-medium text-green-700 dark:text-green-400">
                {{ flashSuccess }}
            </p>

            <MatchGames v-if="games && games.length > 0" :games="games" :team1="set.team1" :team2="set.team2" :replay-urls="replayUrlsByGame" />

            <MatchScheduling
                v-model:request-open="scheduleRequestDialogOpen"
                :set-id="set.id"
                :scheduled-at="set.scheduled_at"
                :pending-request="pendingScheduleRequest ?? null"
                :is-user-in-set="isUserInSet"
            />

            <MatchReportCard
                v-if="!isSetCompleted && canManageSetResult"
                :set="set"
                :current-user-team-id="currentUserTeam?.id ?? null"
                :is-user-in-set="isUserInSet"
                :is-league-admin="isLeagueAdmin"
                :require-team-sheets="requireTeamMatchPokepasteBeforeResults ?? false"
                :require-replays="requireReplaysBeforeResults ?? false"
                :best-of="bestOf ?? 3"
                :both-sides-paste-ready="bothSidesPasteReady"
                :missing-paste-team-names="missingPasteTeamNames"
                :replay-warnings="replayWarnings"
                :replay-import-error="replayImportError"
                :is-importing-replay="isImportingReplay"
                @replays-saved="onReplaysSaved"
            />

            <div class="grid grid-cols-1 gap-6 lg:grid-cols-2">
                <!-- Replays (read-only once the match is done, or for spectators) -->
                <section v-if="isSetCompleted || !canManageSetResult" class="rounded-xl border border-border bg-card p-4 sm:p-6">
                    <h2 class="mb-4 font-semibold">Replays</h2>
                    <ul v-if="savedReplayOptions.length > 0" class="space-y-2">
                        <li v-for="option in savedReplayOptions" :key="option.slot" class="flex items-center gap-3">
                            <span class="w-14 shrink-0 text-sm font-medium text-muted-foreground">{{ option.label }}</span>
                            <a
                                :href="option.url"
                                target="_blank"
                                rel="noopener noreferrer"
                                class="flex min-w-0 items-center gap-1 truncate text-sm text-primary hover:underline"
                            >
                                <span class="truncate">{{ option.url }}</span>
                                <ExternalLink class="size-3 shrink-0" />
                            </a>
                        </li>
                    </ul>
                    <p v-else class="text-sm text-muted-foreground italic">No replays saved.</p>
                </section>

                <!-- Match pastes -->
                <section class="rounded-xl border border-border bg-card p-4 sm:p-6">
                    <h2 class="font-semibold">Match pastes</h2>
                    <p class="mb-4 text-sm text-muted-foreground">
                        Each team's six Pokémon. Saving replays fills in the species; adding builds is optional. Only the submitting player sees a
                        paste until the match is complete.
                        <span v-if="isLeagueAdmin && !isUserInSet"
                            >League admins can open either team's paste editor while the match is in progress.</span
                        >
                    </p>
                    <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                        <MatchPasteSide
                            v-for="paste in pasteSides"
                            :key="paste.key"
                            :team-name="paste.teamName"
                            :editor-href="paste.editorHref"
                            :editing-as-admin="paste.editingAsAdmin"
                            :side="paste.side"
                            :is-set-completed="isSetCompleted"
                        />
                    </div>
                </section>
            </div>

            <!-- Admin reopen -->
            <div v-if="isLeagueAdmin && isSetCompleted" class="flex flex-col items-center gap-1">
                <Button
                    variant="outline"
                    :disabled="reopenForm.processing"
                    class="border-destructive/60 text-destructive hover:bg-destructive/10 hover:text-destructive"
                    @click="handleReopenMatch"
                >
                    Reopen match (admin)
                </Button>
                <p v-if="reopenForm.errors.set_id" class="text-center text-sm text-destructive">{{ reopenForm.errors.set_id }}</p>
            </div>

            <!-- Team rosters -->
            <div class="grid grid-cols-1 gap-6 md:grid-cols-2">
                <MatchTeamPanel :team="set.team1" :showdown-display="showdownDisplay(set.team1)" />
                <MatchTeamPanel :team="set.team2" :showdown-display="showdownDisplay(set.team2)" />
            </div>
        </div>

        <MatchReplayImport
            ref="replayImport"
            v-model:open="importReplayModalOpen"
            :set-id="set.id"
            :team1="{ id: set.team1.id, name: set.team1.name }"
            :team2="{ id: set.team2.id, name: set.team2.name }"
            :saved-replays="savedReplayOptions"
        />
    </AppLayout>
</template>
