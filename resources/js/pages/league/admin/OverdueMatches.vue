<script setup lang="ts">
import CommissionerSubNav from '@/components/league/CommissionerSubNav.vue';
import type { LeagueDetailSection } from '@/components/league/LeagueDetailLayout.vue';
import LeagueDetailLayout from '@/components/league/LeagueDetailLayout.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { type AppPageProps } from '@/types';
import { Head, Link, router, useForm, usePage } from '@inertiajs/vue3';
import { computed, ref } from 'vue';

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
}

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

interface SetTeam {
    id: number;
    name: string | null;
    coach: string | null;
}

interface LateSet {
    id: number;
    round: number;
    deadline_at: string | null;
    forfeit_eligible_at: string | null;
    overdue_at: string | null;
    has_extension: boolean;
    team1: SetTeam;
    team2: SetTeam;
}

const props = defineProps<{
    league: League;
    section: LeagueDetailSection;
    teams: Team[];
    draft: Draft | null;
    adminFlag: boolean | number;
    matchConfig: MatchConfig | null;
    lateSets: LateSet[];
    graceDays: number;
    automationActive: boolean;
}>();

const page = usePage<AppPageProps>();
const flashSuccess = computed(() => page.props.flash?.success ?? null);
const errors = computed(() => page.props.errors ?? {});

const graceForm = useForm({ grace_days: props.graceDays });
const extendDays = ref<Record<number, number>>({});
const processingSetId = ref<number | null>(null);

function formatDate(value: string | null): string {
    if (!value) {
        return '—';
    }

    return new Date(value).toLocaleDateString(undefined, { month: 'short', day: 'numeric' });
}

function saveGraceDays(): void {
    graceForm.patch(route('leagues.admin.overdue-matches.grace-days', { league: props.league.id }), { preserveScroll: true });
}

function awardForfeit(set: LateSet, winner: SetTeam): void {
    processingSetId.value = set.id;
    router.post(
        route('leagues.admin.overdue-matches.forfeit', { league: props.league.id }),
        { set_id: set.id, winner_team_id: winner.id },
        { preserveScroll: true, onFinish: () => (processingSetId.value = null) },
    );
}

function extendDeadline(set: LateSet): void {
    processingSetId.value = set.id;
    router.post(
        route('leagues.admin.overdue-matches.extend', { league: props.league.id }),
        { set_id: set.id, days: extendDays.value[set.id] ?? 3 },
        { preserveScroll: true, onFinish: () => (processingSetId.value = null) },
    );
}
</script>

<template>
    <LeagueDetailLayout :league="league" section="commissioner" :teams="teams" :draft="draft" :adminFlag="adminFlag" :matchConfig="matchConfig">
        <Head :title="`Overdue Matches · ${league.name}`" />

        <div class="flex flex-col gap-8">
            <CommissionerSubNav :league="league" />

            <section class="flex flex-col gap-6">
                <div class="border-b border-border pb-3">
                    <h2 class="text-xl font-semibold">Overdue Matches</h2>
                    <p class="mt-0.5 text-sm text-muted-foreground">
                        Matches still unplayed after their round deadline. Once the grace period passes, they're flagged overnight and admins get one
                        Discord digest. Award a forfeit or extend the deadline below. When every regular-season match is reported, the league
                        finalizes or seeds the playoff bracket on its own.
                    </p>
                </div>

                <div
                    v-if="flashSuccess"
                    class="flex items-center gap-2 rounded-lg border border-green-200 bg-green-50 px-4 py-3 text-sm text-green-800 dark:border-green-800 dark:bg-green-950/40 dark:text-green-300"
                    role="status"
                >
                    {{ flashSuccess }}
                </div>

                <p v-for="(message, key) in errors" :key="key" class="text-sm text-destructive">{{ message }}</p>

                <form class="flex max-w-md items-end gap-3" @submit.prevent="saveGraceDays">
                    <div class="flex flex-col gap-1.5">
                        <label class="text-sm font-medium" for="grace_days">Grace period (days after the deadline)</label>
                        <Input id="grace_days" v-model.number="graceForm.grace_days" type="number" min="0" max="14" class="w-28" />
                    </div>
                    <Button type="submit" variant="outline" :disabled="graceForm.processing || graceForm.grace_days === graceDays">Save</Button>
                </form>

                <p v-if="!automationActive" class="text-sm text-muted-foreground">
                    Overdue tracking runs only while the league is in the regular season.
                </p>

                <p
                    v-if="lateSets.length === 0"
                    class="rounded-lg border border-dashed border-border px-4 py-6 text-center text-sm text-muted-foreground"
                >
                    No matches are past their deadline.
                </p>

                <ul v-else class="flex flex-col gap-3">
                    <li
                        v-for="set in lateSets"
                        :key="set.id"
                        class="flex flex-col gap-3 rounded-lg border border-border bg-card p-4 md:flex-row md:items-center md:justify-between"
                    >
                        <div class="flex flex-col gap-1">
                            <div class="flex flex-wrap items-center gap-2">
                                <span class="text-xs font-medium text-muted-foreground">Round {{ set.round }}</span>
                                <span
                                    v-if="set.overdue_at"
                                    class="rounded-full bg-red-100 px-2 py-0.5 text-xs font-medium text-red-800 dark:bg-red-950/50 dark:text-red-300"
                                >
                                    Overdue
                                </span>
                                <span
                                    v-else
                                    class="rounded-full bg-amber-100 px-2 py-0.5 text-xs font-medium text-amber-800 dark:bg-amber-950/50 dark:text-amber-300"
                                >
                                    In grace period
                                </span>
                                <span v-if="set.has_extension" class="text-xs text-muted-foreground">Extended</span>
                            </div>
                            <Link :href="route('sets.show', { set_id: set.id })" class="font-medium hover:underline">
                                {{ set.team1.name }} vs {{ set.team2.name }}
                            </Link>
                            <span class="text-xs text-muted-foreground">
                                Due {{ formatDate(set.deadline_at) }} · forfeit eligible {{ formatDate(set.forfeit_eligible_at) }}
                            </span>
                        </div>

                        <div class="flex flex-wrap items-center gap-2">
                            <Button size="sm" variant="outline" :disabled="processingSetId === set.id" @click="awardForfeit(set, set.team1)">
                                {{ set.team1.name }} wins by forfeit
                            </Button>
                            <Button size="sm" variant="outline" :disabled="processingSetId === set.id" @click="awardForfeit(set, set.team2)">
                                {{ set.team2.name }} wins by forfeit
                            </Button>
                            <div class="flex items-center gap-1">
                                <Input
                                    v-model.number="extendDays[set.id]"
                                    type="number"
                                    min="1"
                                    max="30"
                                    placeholder="3"
                                    class="h-8 w-16"
                                    :aria-label="`Days to extend match ${set.id}`"
                                />
                                <Button size="sm" :disabled="processingSetId === set.id" @click="extendDeadline(set)">Extend</Button>
                            </div>
                        </div>
                    </li>
                </ul>
            </section>
        </div>
    </LeagueDetailLayout>
</template>
