<script setup lang="ts">
import LeagueActivityFeed, { type LeagueTransaction } from '@/components/league/LeagueActivityFeed.vue';
import LeagueDeadlineNotices from '@/components/league/LeagueDeadlineNotices.vue';
import type { LeagueDetailSection } from '@/components/league/LeagueDetailLayout.vue';
import LeagueDetailLayout from '@/components/league/LeagueDetailLayout.vue';
import NextMatchCard, { type NextSet } from '@/components/league/NextMatchCard.vue';
import { Button } from '@/components/ui/button';
import { isReverbBroadcastClientConfigured } from '@/lib/broadcasting';
import { Head, Link, router } from '@inertiajs/vue3';
import { useEchoPublic } from '@laravel/echo-vue';
import { ArrowRight, CalendarDays, ClipboardList, Flag, Trophy, UserPlus } from 'lucide-vue-next';
import { computed, type Component } from 'vue';

interface League {
    id: number;
    name: string;
    logo?: string;
    draft_date: string;
    set_start_date: string;
    league_owner: number;
    status: number;
    playoffs_enabled: boolean;
    trade_deadline_at: string | null;
}

interface Team {
    id: number;
    league_id: number;
    name: string;
    coach: string;
    logo: string | null;
    user_id: number;
    set_wins: number;
    set_losses: number;
    victory_points: number;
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
    require_replays_before_results: boolean;
    auto_complete_set_from_replays: boolean;
}

interface StandingsTeam {
    id: number;
    name: string;
    logo: string | null;
    set_wins: number;
    set_losses: number;
    victory_points: number;
    user: { name: string } | null;
}

const props = defineProps<{
    league: League;
    section: LeagueDetailSection;
    teams: Team[];
    draft: Draft | null;
    adminFlag: boolean | number;
    matchConfig: MatchConfig | null;
    userTeamId: number | null;
    isLeagueActive: boolean;
    freeTradeWindowEndsAt: string | null;
    nextSet: NextSet | null;
    standings: Record<string, StandingsTeam[]>;
    leagueTransactions: LeagueTransaction[];
}>();

/** LeagueStatus values. */
const STATUS = { Cancelled: 0, Completed: 1, Registration: 2, Staging: 3, RegularSeason: 4, Playoffs: 5 } as const;

function formatDate(dateStr: string | null | undefined): string | null {
    if (!dateStr) {
        return null;
    }

    // Calendar dates (YYYY-MM-DD, or a date cast to midnight UTC) are read as local dates so they don't shift a day west of UTC.
    const calendarDate = /^(\d{4})-(\d{2})-(\d{2})(?:$|T00:00:00)/.exec(dateStr);
    const date = calendarDate ? new Date(Number(calendarDate[1]), Number(calendarDate[2]) - 1, Number(calendarDate[3])) : new Date(dateStr);

    return Number.isNaN(date.getTime()) ? dateStr : date.toLocaleDateString(undefined, { month: 'short', day: 'numeric', year: 'numeric' });
}

interface PhaseCard {
    icon: Component;
    title: string;
    body: string;
    action: { label: string; href: string } | null;
}

/** What the league is doing right now and the one thing to do next. */
const phaseCard = computed<PhaseCard | null>(() => {
    const leagueId = props.league.id;
    const draftDate = formatDate(props.league.draft_date);
    const seasonStart = formatDate(props.league.set_start_date);

    switch (props.league.status) {
        case STATUS.Registration:
            return {
                icon: UserPlus,
                title: 'Registration is open',
                body: props.userTeamId
                    ? `You're in. The draft is ${draftDate ? `on ${draftDate}` : 'still to be scheduled'}.`
                    : `Read the rules, then join with the button above. The draft is ${draftDate ? `on ${draftDate}` : 'still to be scheduled'}.`,
                action: props.userTeamId
                    ? { label: 'See the Pokémon pool', href: route('leagues.pokemon', { league: leagueId }) }
                    : { label: 'Read the league rules', href: route('leagues.rules', { league: leagueId }) },
            };
        case STATUS.Staging:
            return {
                icon: ClipboardList,
                title: props.draft && props.draft.status !== 0 ? 'The draft is on' : 'Draft and preseason',
                body: seasonStart ? `Matches start ${seasonStart}.` : 'Matches start once the draft and trade window are done.',
                action: { label: 'Go to the draft', href: route('draft.detail', { league_id: leagueId }) },
            };
        case STATUS.RegularSeason:
            return {
                icon: CalendarDays,
                title: 'Regular season',
                body: props.nextSet
                    ? `Up next: round ${props.nextSet.round} vs ${props.nextSet.opponent_name}.`
                    : 'See the schedule for this week’s matches.',
                action: { label: 'All matches', href: route('leagues.schedule', { league: leagueId }) },
            };
        case STATUS.Playoffs:
            return {
                icon: Trophy,
                title: 'Playoffs',
                body: 'The bracket is live.',
                action: { label: 'See the bracket', href: route('leagues.playoffs', { league: leagueId }) },
            };
        case STATUS.Completed:
            return {
                icon: Flag,
                title: 'Season complete',
                body: 'Final standings and stats are below and in the Stats tab.',
                action: { label: 'League stats', href: route('leagues.stats', { league: leagueId }) },
            };
        default:
            return null;
    }
});

const standingsGroups = computed(() => Object.entries(props.standings ?? {}));
const showPoolNames = computed(() => standingsGroups.value.length > 1);

if (isReverbBroadcastClientConfigured) {
    useEchoPublic(`league.transactions.${props.league.id}`, 'LeagueTransactionEvent', () => {
        router.reload({ only: ['leagueTransactions'] });
    });
}
</script>

<template>
    <LeagueDetailLayout :league="league" :section="section" :teams="teams" :draft="draft" :adminFlag="adminFlag" :matchConfig="matchConfig">
        <Head :title="`${league.name} · Overview`" />

        <div class="grid grid-cols-1 gap-6 lg:grid-cols-3">
            <div class="flex min-w-0 flex-col gap-6 lg:col-span-2">
                <!-- Where the league is and what to do next -->
                <div
                    v-if="phaseCard"
                    class="flex flex-col gap-4 rounded-2xl border border-border/80 bg-gradient-to-br from-primary/[0.08] via-card to-violet-500/[0.06] p-5 shadow-sm sm:flex-row sm:items-center"
                >
                    <span class="flex size-11 shrink-0 items-center justify-center rounded-xl bg-primary/15 text-primary">
                        <component :is="phaseCard.icon" class="size-5" aria-hidden="true" />
                    </span>
                    <div class="min-w-0 flex-1">
                        <h2 class="text-lg font-bold">{{ phaseCard.title }}</h2>
                        <p class="mt-0.5 text-sm text-muted-foreground">{{ phaseCard.body }}</p>
                    </div>
                    <Button v-if="phaseCard.action" as-child class="w-full sm:w-auto">
                        <Link :href="phaseCard.action.href">
                            {{ phaseCard.action.label }}
                            <ArrowRight class="ml-1.5 size-4" />
                        </Link>
                    </Button>
                </div>

                <!-- Standings snapshot -->
                <section class="flex flex-col gap-3">
                    <div class="flex items-end justify-between gap-2">
                        <h2 class="text-lg font-bold">Standings</h2>
                        <Link :href="route('leagues.standings', { league: league.id })" class="text-sm font-medium text-primary hover:underline">
                            Full standings →
                        </Link>
                    </div>

                    <div
                        v-if="standingsGroups.length === 0"
                        class="rounded-xl border border-dashed border-border bg-card/40 p-6 text-center text-sm text-muted-foreground"
                    >
                        No teams yet.
                    </div>

                    <div
                        v-for="[poolName, poolTeams] in standingsGroups"
                        :key="poolName"
                        class="overflow-hidden rounded-xl border border-border bg-card/70 shadow-sm"
                    >
                        <p
                            v-if="showPoolNames"
                            class="border-b border-border bg-muted/40 px-4 py-2 text-xs font-semibold tracking-wider text-muted-foreground uppercase"
                        >
                            {{ poolName }}
                        </p>
                        <table class="w-full table-fixed text-sm">
                            <thead>
                                <tr class="border-b border-border text-left text-xs text-muted-foreground">
                                    <th class="w-9 px-3 py-2 font-medium sm:w-12 sm:px-4">#</th>
                                    <th class="px-2 py-2 font-medium">Team</th>
                                    <th class="w-14 px-2 py-2 text-right font-medium whitespace-nowrap">W–L</th>
                                    <th class="w-12 px-3 py-2 text-right font-medium sm:w-14 sm:px-4">VP</th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr
                                    v-for="(team, index) in poolTeams"
                                    :key="team.id"
                                    class="border-b border-border/60 last:border-0"
                                    :class="team.id === userTeamId ? 'bg-primary/10' : ''"
                                >
                                    <td class="px-3 py-2.5 text-muted-foreground tabular-nums sm:px-4">{{ index + 1 }}</td>
                                    <td class="px-2 py-2">
                                        <Link
                                            :href="route('leagues.team', { league: league.id, team: team.id })"
                                            class="flex min-w-0 items-center gap-2.5 hover:underline"
                                        >
                                            <img v-if="team.logo" :src="team.logo" alt="" class="size-7 shrink-0 rounded-full object-cover" />
                                            <span
                                                v-else
                                                class="flex size-7 shrink-0 items-center justify-center rounded-full bg-muted text-xs font-bold"
                                            >
                                                {{ team.name.charAt(0).toUpperCase() }}
                                            </span>
                                            <span class="min-w-0">
                                                <span class="block truncate font-medium">{{ team.name }}</span>
                                                <span v-if="team.user" class="block truncate text-xs text-muted-foreground">{{
                                                    team.user.name
                                                }}</span>
                                            </span>
                                        </Link>
                                    </td>
                                    <td class="px-2 py-2.5 text-right whitespace-nowrap tabular-nums">{{ team.set_wins }}–{{ team.set_losses }}</td>
                                    <td class="px-3 py-2.5 text-right font-semibold tabular-nums sm:px-4">{{ team.victory_points }}</td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </section>
            </div>

            <div class="flex min-w-0 flex-col gap-3 lg:sticky lg:top-6 lg:self-start">
                <NextMatchCard v-if="nextSet" :next-set="nextSet" />
                <LeagueDeadlineNotices :trade-deadline-at="league.trade_deadline_at" :free-trade-window-ends-at="freeTradeWindowEndsAt" />
                <LeagueActivityFeed :transactions="leagueTransactions" />
            </div>
        </div>
    </LeagueDetailLayout>
</template>
