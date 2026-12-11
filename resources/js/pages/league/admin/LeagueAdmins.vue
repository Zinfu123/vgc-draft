<script setup lang="ts">
import AdminAttentionPanel, { type AttentionItem } from '@/components/league/AdminAttentionPanel.vue';
import type { LeagueDetailSection } from '@/components/league/LeagueDetailLayout.vue';
import LeagueDetailLayout from '@/components/league/LeagueDetailLayout.vue';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Textarea } from '@/components/ui/textarea';
import { Head, router, useForm, usePage } from '@inertiajs/vue3';
import { Ban } from 'lucide-vue-next';
import { computed, ref } from 'vue';

interface FlashProps {
    flash?: { success?: string | null };
}

interface League {
    id: number;
    name: string;
    logo?: string;
    draft_date: string;
    set_start_date: string;
    league_owner: number;
    status: number;
    playoffs_enabled: boolean;
}

interface Team {
    id: number;
    name: string;
    coach: string;
    user_id: number;
    admin_flag: number;
    trades: number;
    pick_position: number | null;
}

interface DropPreview {
    unplayed_sets: number;
    played_sets: number;
    pokemon: number;
    pending_trades: number;
    in_playoff_bracket: boolean;
}

interface ReplacementCoachCandidate {
    id: number;
    name: string;
    discord_username: string | null;
}

type CoachLeavingMode = 'replace' | 'withdraw';

interface Draft {
    id: number | null;
    round_number: number;
    pick_number: number;
    status: number;
}

interface MatchConfig {
    id: number;
    league_id: number;
    number_of_pools: number;
    frequency_type: number;
    frequency_value: number;
    status: number;
}

const props = defineProps<{
    league: League;
    section: LeagueDetailSection;
    teams: Team[];
    draft: Draft | null;
    adminFlag: boolean | number;
    matchConfig: MatchConfig | null;
    isLeagueOwner: boolean;
    isLeagueAdmin: boolean;
    attentionItems?: AttentionItem[];
    dropPreview: Record<number, DropPreview>;
    replacementCoachCandidates: ReplacementCoachCandidate[];
}>();

const page = usePage();
const flashSuccess = computed(() => (page.props as FlashProps).flash?.success ?? null);

const processingTeamId = ref<number | null>(null);
const dropDialogOpen = ref(false);
const teamToDrop = ref<Team | null>(null);
const coachLeavingMode = ref<CoachLeavingMode>('replace');
const dropForm = useForm({ team_id: 0, played_sets: 'keep' as 'keep' | 'forfeit', reason: '', notify_discord: true as boolean });
const replaceForm = useForm({ team_id: 0, user_id: 0, team_name: '', reason: '', notify_discord: true as boolean });
const candidateSearch = ref('');

const dropPreviewForTeam = computed<DropPreview | null>(() => (teamToDrop.value ? (props.dropPreview[teamToDrop.value.id] ?? null) : null));

const filteredCandidates = computed<ReplacementCoachCandidate[]>(() => {
    const term = candidateSearch.value.trim().toLowerCase();
    const candidates = term
        ? props.replacementCoachCandidates.filter(
              (candidate) => candidate.name.toLowerCase().includes(term) || (candidate.discord_username ?? '').toLowerCase().includes(term),
          )
        : props.replacementCoachCandidates;

    return candidates.slice(0, 50);
});

const selectedCandidate = computed<ReplacementCoachCandidate | null>(
    () => props.replacementCoachCandidates.find((candidate) => candidate.id === replaceForm.user_id) ?? null,
);

function plural(count: number, singular: string, pluralForm: string = `${singular}s`): string {
    return `${count} ${count === 1 ? singular : pluralForm}`;
}

const cancelDialogOpen = ref(false);
const cancelProcessing = ref(false);

function confirmCancelLeague(): void {
    cancelProcessing.value = true;
    router.post(
        route('leagues.cancel', { league: props.league.id }),
        {},
        {
            onFinish: () => {
                cancelProcessing.value = false;
                cancelDialogOpen.value = false;
            },
        },
    );
}

function openDropDialog(team: Team): void {
    if (!props.isLeagueAdmin) return;
    teamToDrop.value = team;
    coachLeavingMode.value = 'replace';
    candidateSearch.value = '';
    dropForm.reset();
    dropForm.clearErrors();
    replaceForm.reset();
    replaceForm.clearErrors();
    dropDialogOpen.value = true;
}

function closeCoachLeavingDialog(): void {
    dropDialogOpen.value = false;
    teamToDrop.value = null;
}

function confirmDropTeam(): void {
    if (!teamToDrop.value) return;
    dropForm.team_id = teamToDrop.value.id;
    dropForm.post(route('leagues.admin.drop-team', { league: props.league.id }), {
        preserveScroll: true,
        onSuccess: () => closeCoachLeavingDialog(),
    });
}

function confirmReplaceCoach(): void {
    if (!teamToDrop.value || !replaceForm.user_id) return;
    replaceForm.team_id = teamToDrop.value.id;
    replaceForm.post(route('leagues.admin.replace-coach', { league: props.league.id }), {
        preserveScroll: true,
        onSuccess: () => closeCoachLeavingDialog(),
    });
}

function setTeamAdmin(team: Team, checked: boolean): void {
    if (!props.isLeagueOwner) return;
    processingTeamId.value = team.id;
    router.patch(
        route('leagues.admin.team-admin.update', { league: props.league.id }),
        { team_id: team.id, admin_flag: checked },
        { preserveScroll: true, onFinish: () => (processingTeamId.value = null) },
    );
}

const LEAGUE_STATUS_REGISTRATION = 2;

const ownerTeam = computed(() => props.teams.find((team) => team.user_id === props.league.league_owner) ?? null);
const canRemoveOwnerTeam = computed(() => props.isLeagueOwner && ownerTeam.value !== null && props.league.status === LEAGUE_STATUS_REGISTRATION);
const removeOwnerTeamDialogOpen = ref(false);
const removeOwnerTeamForm = useForm({});

function confirmRemoveOwnerTeam(): void {
    removeOwnerTeamForm.post(route('leagues.admin.remove-owner-team', { league: props.league.id }), {
        preserveScroll: true,
        onSuccess: () => {
            removeOwnerTeamDialogOpen.value = false;
        },
    });
}

const roleLabel = (team: Team): string => {
    if ((team.user_id && team.user_id === props.league.league_owner) || team.admin_flag === 2) return 'Commissioner';
    if (team.admin_flag === 1) return 'Co-admin';
    return 'Coach';
};

const roleBadgeClass = (team: Team): string => {
    const label = roleLabel(team);
    if (label === 'Commissioner') return 'bg-amber-100 text-amber-800 dark:bg-amber-900/30 dark:text-amber-300';
    if (label === 'Co-admin') return 'bg-primary/10 text-primary dark:bg-primary/20';
    return 'bg-muted text-muted-foreground';
};
</script>

<template>
    <LeagueDetailLayout :league="league" section="commissioner" :teams="teams" :draft="draft" :adminFlag="adminFlag" :matchConfig="matchConfig">
        <Head :title="`Commissioner · ${league.name}`" />

        <div class="flex flex-col gap-8">
            <AdminAttentionPanel :items="attentionItems" />

            <!-- Flash -->
            <div
                v-if="flashSuccess"
                class="flex items-center gap-2 rounded-lg border border-green-200 bg-green-50 px-4 py-3 text-sm text-green-800 dark:border-green-800 dark:bg-green-950/40 dark:text-green-300"
                role="status"
            >
                <svg class="size-4 shrink-0" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M9 12.75 11.25 15 15 9.75M21 12a9 9 0 1 1-18 0 9 9 0 0 1 18 0Z" />
                </svg>
                {{ flashSuccess }}
            </div>

            <!-- ─── Owner role ─── -->
            <section
                v-if="isLeagueOwner"
                class="flex flex-wrap items-center justify-between gap-3 rounded-lg border border-border bg-card p-4 shadow-sm"
            >
                <div>
                    <h2 class="text-base font-semibold">Your role</h2>
                    <p v-if="ownerTeam" class="mt-0.5 text-sm text-muted-foreground">
                        You are the commissioner and you play as {{ ownerTeam.name }}.
                        <span v-if="!canRemoveOwnerTeam">Your team can only be removed while registration is open.</span>
                    </p>
                    <p v-else class="mt-0.5 text-sm text-muted-foreground">You are running this league without a team. You keep full admin access.</p>
                    <p v-if="removeOwnerTeamForm.errors.team" class="mt-1 text-sm text-destructive">{{ removeOwnerTeamForm.errors.team }}</p>
                </div>
                <Button v-if="canRemoveOwnerTeam" variant="outline" size="sm" @click="removeOwnerTeamDialogOpen = true"> Only run the league </Button>
            </section>

            <!-- ─── User Management ─── -->
            <section class="flex flex-col gap-4">
                <div class="flex flex-wrap items-center justify-between gap-3 border-b border-border pb-3">
                    <div>
                        <h2 class="text-xl font-semibold">User Management</h2>
                        <p class="mt-0.5 text-sm text-muted-foreground">Grant co-admin access to coaches so they can use admin settings and tools.</p>
                    </div>
                    <p v-if="!isLeagueOwner" class="text-xs text-muted-foreground">Only the league owner can change roles.</p>
                </div>

                <div v-if="teams.length === 0" class="rounded-lg border border-dashed border-border bg-muted/20 p-10 text-center">
                    <p class="text-sm text-muted-foreground">No teams in this league yet.</p>
                </div>

                <div v-else class="overflow-hidden rounded-lg border border-border bg-card shadow-sm">
                    <table class="w-full text-sm">
                        <thead>
                            <tr class="border-b border-border bg-muted/40 dark:bg-muted/20">
                                <th class="w-10 px-3 py-2.5 text-center text-xs font-semibold tracking-wide text-muted-foreground uppercase">No.</th>
                                <th class="px-3 py-2.5 text-left text-xs font-semibold tracking-wide text-muted-foreground uppercase">Coach</th>
                                <th
                                    class="hidden px-3 py-2.5 text-left text-xs font-semibold tracking-wide text-muted-foreground uppercase sm:table-cell"
                                >
                                    Team
                                </th>
                                <th
                                    class="hidden px-3 py-2.5 text-center text-xs font-semibold tracking-wide text-muted-foreground uppercase md:table-cell"
                                >
                                    Trade Pts.
                                </th>
                                <th class="px-3 py-2.5 text-left text-xs font-semibold tracking-wide text-muted-foreground uppercase">Role</th>
                                <th class="w-16 px-3 py-2.5" />
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-border">
                            <tr v-for="(team, index) in teams" :key="team.id" class="transition-colors hover:bg-muted/20">
                                <!-- No. -->
                                <td class="px-3 py-3 text-center font-mono text-xs text-muted-foreground">
                                    {{ index + 1 }}
                                </td>

                                <!-- Coach / Team (stacked on mobile) -->
                                <td class="px-3 py-3">
                                    <p class="font-medium text-foreground">{{ team.coach }}</p>
                                    <p class="mt-0.5 text-xs text-muted-foreground sm:hidden">{{ team.name }}</p>
                                </td>

                                <!-- Team -->
                                <td class="hidden px-3 py-3 sm:table-cell">
                                    <p class="text-foreground">{{ team.name }}</p>
                                </td>

                                <!-- Trade Pts. -->
                                <td class="hidden px-3 py-3 text-center md:table-cell">
                                    <span
                                        class="inline-flex size-7 items-center justify-center rounded-md bg-muted text-sm font-semibold text-foreground tabular-nums"
                                    >
                                        {{ team.trades ?? 0 }}
                                    </span>
                                </td>

                                <!-- Role -->
                                <td class="px-3 py-3">
                                    <div class="flex items-center gap-2">
                                        <span :class="['rounded-full px-2.5 py-0.5 text-xs font-medium', roleBadgeClass(team)]">
                                            {{ roleLabel(team) }}
                                        </span>
                                        <div v-if="isLeagueOwner && roleLabel(team) !== 'Commissioner'" class="flex items-center gap-1.5">
                                            <Checkbox
                                                :id="`admin-${team.id}`"
                                                :model-value="team.admin_flag === 1"
                                                :disabled="processingTeamId === team.id"
                                                @update:model-value="setTeamAdmin(team, $event === true)"
                                            />
                                            <label
                                                :for="`admin-${team.id}`"
                                                class="hidden cursor-pointer text-xs text-muted-foreground select-none lg:block"
                                                :class="{ 'opacity-50': processingTeamId === team.id }"
                                            >
                                                Co-admin
                                            </label>
                                        </div>
                                    </div>
                                </td>

                                <!-- Drop -->
                                <td class="px-3 py-3 text-right">
                                    <button
                                        v-if="isLeagueAdmin"
                                        type="button"
                                        :disabled="dropForm.processing"
                                        class="inline-flex size-7 items-center justify-center rounded-md text-muted-foreground/50 transition-colors hover:bg-destructive/10 hover:text-destructive disabled:pointer-events-none disabled:opacity-50"
                                        :title="`Coach leaving: replace or withdraw ${team.name}`"
                                        @click="openDropDialog(team)"
                                    >
                                        <svg
                                            class="size-4"
                                            viewBox="0 0 24 24"
                                            fill="none"
                                            stroke="currentColor"
                                            stroke-width="1.75"
                                            stroke-linecap="round"
                                            stroke-linejoin="round"
                                        >
                                            <path
                                                d="m14.74 9-.346 9m-4.788 0L9.26 9m9.968-3.21c.342.052.682.107 1.022.166m-1.022-.165L18.16 19.673a2.25 2.25 0 0 1-2.244 2.077H8.084a2.25 2.25 0 0 1-2.244-2.077L4.772 5.79m14.456 0a48.108 48.108 0 0 0-3.478-.397m-12 .562c.34-.059.68-.114 1.022-.165m0 0a48.11 48.11 0 0 1 3.478-.397m7.5 0v-.916c0-1.18-.91-2.164-2.09-2.201a51.964 51.964 0 0 0-3.32 0c-1.18.037-2.09 1.022-2.09 2.201v.916m7.5 0a48.667 48.667 0 0 0-7.5 0"
                                            />
                                        </svg>
                                        <span class="sr-only">Coach leaving: replace or withdraw {{ team.name }}</span>
                                    </button>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </section>

            <!-- ─── Danger Zone ─── -->
            <section v-if="isLeagueOwner" class="flex flex-col gap-4">
                <div class="flex flex-wrap items-center justify-between gap-3 border-b border-destructive/30 pb-3">
                    <div>
                        <h2 class="text-xl font-semibold text-destructive">Danger Zone</h2>
                        <p class="mt-0.5 text-sm text-muted-foreground">Irreversible actions that affect the entire league.</p>
                    </div>
                </div>

                <div
                    class="flex items-center justify-between gap-4 rounded-lg border border-destructive/30 bg-destructive/5 px-4 py-3 dark:bg-destructive/10"
                >
                    <div>
                        <p class="text-sm font-medium text-foreground">Cancel this league</p>
                        <p class="mt-0.5 text-xs text-muted-foreground">
                            Permanently marks the league as cancelled and removes it from all listings.
                        </p>
                    </div>
                    <Button type="button" variant="destructive" size="sm" class="shrink-0" @click="cancelDialogOpen = true">
                        <Ban class="size-3.5" />
                        Cancel League
                    </Button>
                </div>
            </section>
        </div>

        <!-- Cancel league dialog -->
        <Dialog v-model:open="cancelDialogOpen">
            <DialogContent class="sm:max-w-md">
                <DialogHeader>
                    <DialogTitle>Cancel this league?</DialogTitle>
                    <DialogDescription>
                        <strong class="text-foreground">{{ league.name }}</strong> will be permanently marked as cancelled and hidden from all league
                        listings. This action cannot be undone.
                    </DialogDescription>
                </DialogHeader>
                <DialogFooter class="gap-2">
                    <Button type="button" variant="outline" :disabled="cancelProcessing" @click="cancelDialogOpen = false"> Keep league </Button>
                    <Button type="button" variant="destructive" :disabled="cancelProcessing" @click="confirmCancelLeague">
                        Yes, cancel league
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>

        <!-- Coach leaving dialog: hand the team to a replacement, or withdraw it -->
        <Dialog v-model:open="dropDialogOpen">
            <DialogContent class="max-h-[90vh] overflow-y-auto sm:max-w-lg">
                <DialogHeader>
                    <DialogTitle>Coach leaving {{ teamToDrop?.name }}</DialogTitle>
                    <DialogDescription>
                        If someone can take over, hand them the team so the schedule stays intact. Otherwise withdraw the team.
                    </DialogDescription>
                </DialogHeader>

                <div class="grid grid-cols-2 gap-2" role="radiogroup" aria-label="What happens to the team">
                    <button
                        type="button"
                        role="radio"
                        :aria-checked="coachLeavingMode === 'replace'"
                        class="rounded-lg border px-3 py-2.5 text-left text-sm transition-colors"
                        :class="coachLeavingMode === 'replace' ? 'border-primary bg-primary/5' : 'border-border hover:bg-muted/40'"
                        @click="coachLeavingMode = 'replace'"
                    >
                        <span class="block font-medium text-foreground">Hand to a new coach</span>
                        <span class="block text-xs text-muted-foreground">Keeps roster, record and schedule</span>
                    </button>
                    <button
                        type="button"
                        role="radio"
                        :aria-checked="coachLeavingMode === 'withdraw'"
                        class="rounded-lg border px-3 py-2.5 text-left text-sm transition-colors"
                        :class="coachLeavingMode === 'withdraw' ? 'border-destructive bg-destructive/5' : 'border-border hover:bg-muted/40'"
                        @click="coachLeavingMode = 'withdraw'"
                    >
                        <span class="block font-medium text-foreground">Withdraw the team</span>
                        <span class="block text-xs text-muted-foreground">Opponents get forfeit wins</span>
                    </button>
                </div>

                <!-- Replacement coach -->
                <div v-if="coachLeavingMode === 'replace'" class="flex flex-col gap-3">
                    <div class="flex flex-col gap-1.5">
                        <label for="replacement-search" class="text-sm font-medium">New coach</label>
                        <Input id="replacement-search" v-model="candidateSearch" placeholder="Search by name or Discord" autocomplete="off" />
                        <ul class="max-h-48 overflow-y-auto rounded-md border border-border" role="listbox" aria-label="Coaches">
                            <li v-for="candidate in filteredCandidates" :key="candidate.id">
                                <button
                                    type="button"
                                    role="option"
                                    :aria-selected="replaceForm.user_id === candidate.id"
                                    class="flex w-full items-center justify-between gap-2 px-3 py-2 text-left text-sm transition-colors hover:bg-muted/40"
                                    :class="{ 'bg-primary/10': replaceForm.user_id === candidate.id }"
                                    @click="replaceForm.user_id = candidate.id"
                                >
                                    <span class="truncate text-foreground">{{ candidate.name }}</span>
                                    <span v-if="candidate.discord_username" class="truncate text-xs text-muted-foreground"
                                        >@{{ candidate.discord_username }}</span
                                    >
                                </button>
                            </li>
                            <li v-if="filteredCandidates.length === 0" class="px-3 py-2 text-sm text-muted-foreground">
                                No one found. The new coach needs to sign in to the site once before you can pick them.
                            </li>
                        </ul>
                        <p v-if="replaceForm.errors.user_id" class="text-sm text-destructive">{{ replaceForm.errors.user_id }}</p>
                    </div>
                    <div class="flex flex-col gap-1.5">
                        <label for="replacement-team-name" class="text-sm font-medium"
                            >Team name <span class="font-normal text-muted-foreground">(optional)</span></label
                        >
                        <Input id="replacement-team-name" v-model="replaceForm.team_name" :placeholder="teamToDrop?.name" :maxlength="255" />
                    </div>
                    <div class="flex flex-col gap-1.5">
                        <label for="replacement-reason" class="text-sm font-medium"
                            >Note for the log <span class="font-normal text-muted-foreground">(optional, not posted)</span></label
                        >
                        <Textarea id="replacement-reason" v-model="replaceForm.reason" :rows="2" :maxlength="500" />
                    </div>
                    <label class="flex items-center gap-2 text-sm">
                        <Checkbox :model-value="replaceForm.notify_discord" @update:model-value="replaceForm.notify_discord = $event === true" />
                        Announce the new coach in Discord
                    </label>
                    <p class="text-xs text-muted-foreground">
                        Pending trade offers for this team are cancelled. {{ teamToDrop?.coach }} loses access to the team.
                    </p>
                </div>

                <!-- Withdraw -->
                <div v-else class="flex flex-col gap-3">
                    <ul v-if="dropPreviewForTeam" class="list-disc space-y-1 pl-5 text-sm text-muted-foreground">
                        <li>
                            {{ plural(dropPreviewForTeam.unplayed_sets, 'unplayed match', 'unplayed matches') }} become forfeit wins for their
                            opponents.
                        </li>
                        <li>
                            {{ plural(dropPreviewForTeam.played_sets, 'played match', 'played matches') }}
                            {{ dropForm.played_sets === 'keep' ? 'stand as played.' : 'become forfeit wins for their opponents.' }}
                        </li>
                        <li>{{ plural(dropPreviewForTeam.pokemon, 'Pokémon') }} return to free agency.</li>
                        <li v-if="dropPreviewForTeam.pending_trades > 0">
                            {{ plural(dropPreviewForTeam.pending_trades, 'pending trade') }} cancelled.
                        </li>
                        <li v-if="dropPreviewForTeam.in_playoff_bracket">Their playoff opponent advances by walkover.</li>
                        <li>The team leaves the standings and playoff seeding.</li>
                    </ul>

                    <fieldset class="flex flex-col gap-1.5">
                        <legend class="mb-1 text-sm font-medium">Matches they already played</legend>
                        <label class="flex items-start gap-2 text-sm">
                            <input v-model="dropForm.played_sets" type="radio" value="keep" class="mt-1" />
                            <span>Keep the results <span class="text-muted-foreground">(usual for a drop mid-season or later)</span></span>
                        </label>
                        <label class="flex items-start gap-2 text-sm">
                            <input v-model="dropForm.played_sets" type="radio" value="forfeit" class="mt-1" />
                            <span
                                >Change them to forfeits too
                                <span class="text-muted-foreground">(so every team gets the same result vs them)</span></span
                            >
                        </label>
                    </fieldset>

                    <div class="flex flex-col gap-1.5">
                        <label for="withdraw-reason" class="text-sm font-medium"
                            >Note for the log <span class="font-normal text-muted-foreground">(optional, not posted)</span></label
                        >
                        <Textarea id="withdraw-reason" v-model="dropForm.reason" :rows="2" :maxlength="500" />
                    </div>
                    <label class="flex items-center gap-2 text-sm">
                        <Checkbox :model-value="dropForm.notify_discord" @update:model-value="dropForm.notify_discord = $event === true" />
                        Announce the withdrawal in Discord
                    </label>
                    <p v-if="dropForm.errors.team_id" class="text-sm text-destructive">{{ dropForm.errors.team_id }}</p>
                    <p class="text-xs text-muted-foreground">This can't be undone from the site.</p>
                </div>

                <DialogFooter class="gap-2">
                    <Button type="button" variant="outline" @click="closeCoachLeavingDialog">Cancel</Button>
                    <Button
                        v-if="coachLeavingMode === 'replace'"
                        type="button"
                        :disabled="replaceForm.processing || !replaceForm.user_id"
                        @click="confirmReplaceCoach"
                    >
                        {{ selectedCandidate ? `Hand team to ${selectedCandidate.name}` : 'Pick a coach' }}
                    </Button>
                    <Button v-else type="button" variant="destructive" :disabled="dropForm.processing" @click="confirmDropTeam">
                        Withdraw team
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
        <Dialog v-model:open="removeOwnerTeamDialogOpen">
            <DialogContent>
                <DialogHeader>
                    <DialogTitle>Run the league without a team?</DialogTitle>
                    <DialogDescription>
                        Your team {{ ownerTeam?.name }} is removed from the league and the draft order closes the gap. You stay the commissioner with
                        full admin access, and you can join again with a new team while registration is open.
                    </DialogDescription>
                </DialogHeader>
                <DialogFooter>
                    <Button variant="outline" @click="removeOwnerTeamDialogOpen = false">Keep my team</Button>
                    <Button variant="destructive" :disabled="removeOwnerTeamForm.processing" @click="confirmRemoveOwnerTeam"> Remove my team </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    </LeagueDetailLayout>
</template>
