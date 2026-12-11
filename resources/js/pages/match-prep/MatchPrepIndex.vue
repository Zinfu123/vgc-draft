<script setup lang="ts">
import EmptyState from '@/components/EmptyState.vue';
import LeagueDetailLayout from '@/components/league/LeagueDetailLayout.vue';
import TeamLogo from '@/components/league/TeamLogo.vue';
import MatchPrepMatchRow from '@/components/match-prep/MatchPrepMatchRow.vue';
import { isPlayed, type MatchRow, myScore, resultLabel, theirScore } from '@/components/match-prep/matchPrepTypes';
import PageHeader from '@/components/PageHeader.vue';
import { Label } from '@/components/ui/label';
import AppLayout from '@/layouts/AppLayout.vue';
import type { SpeedStatSystem } from '@/lib/speedTiers';
import { type BreadcrumbItemType } from '@/types';
import { Head, router } from '@inertiajs/vue3';
import { NotebookPen } from 'lucide-vue-next';
import { computed, ref, watch } from 'vue';

interface LeagueOption {
    id: number;
    name: string;
    status: number;
    team_id: number;
    is_active: boolean;
}

const props = defineProps<{
    leagues: LeagueOption[];
    selected_league_id: number;
    team_id: number | null;
    my_team_name?: string | null;
    matches: MatchRow[];
    speed_stat_system: SpeedStatSystem;
    leagueShell?: InstanceType<typeof LeagueDetailLayout>['$props'] | null;
}>();

const activeLeagues = computed(() => props.leagues.filter((lg) => lg.is_active));
const otherLeagues = computed(() => props.leagues.filter((lg) => !lg.is_active));

const selectedLeague = computed<LeagueOption | null>(() => props.leagues.find((lg) => lg.id === props.selected_league_id) ?? null);

const breadcrumbs = computed<BreadcrumbItemType[]>(() =>
    selectedLeague.value
        ? [
              { title: 'Leagues', href: '/leagues' },
              { title: selectedLeague.value.name, href: route('leagues.dashboard', { league: selectedLeague.value.id }) },
              { title: 'Match prep', href: route('match-prep.index', { league_id: selectedLeague.value.id }) },
          ]
        : [
              { title: 'Home', href: '/dashboard' },
              { title: 'Match prep', href: '/match-prep' },
          ],
);

function onLeagueChange(event: Event): void {
    router.get(route('match-prep.index'), { league_id: (event.target as HTMLSelectElement).value }, { preserveScroll: false });
}

/** `?set=` from a match page or after saving, else the next unplayed round, else the latest. */
function defaultSetId(): number | null {
    const linked = Number(new URLSearchParams(window.location.search).get('set'));
    if (linked && props.matches.some((m) => m.set.id === linked)) {
        return linked;
    }

    return (props.matches.find((m) => !isPlayed(m)) ?? props.matches[props.matches.length - 1])?.set.id ?? null;
}

const selectedSetId = ref<number | null>(defaultSetId());
const dirtySets = ref<Set<number>>(new Set());

watch(
    () => props.matches.map((m) => m.set.id).join(','),
    () => {
        if (!props.matches.some((m) => m.set.id === selectedSetId.value)) {
            selectedSetId.value = defaultSetId();
        }
    },
);

function onDirty(setId: number, dirty: boolean): void {
    const next = new Set(dirtySets.value);
    if (dirty) {
        next.add(setId);
    } else {
        next.delete(setId);
    }
    dirtySets.value = next;
}

function roundSummary(m: MatchRow): string {
    const result = resultLabel(m);
    if (!result) {
        return 'Not played';
    }
    const mine = myScore(m);
    const theirs = theirScore(m);

    return mine !== null && theirs !== null ? `${result} ${mine}–${theirs}` : result;
}

const nextUnplayedId = computed(() => props.matches.find((m) => !isPlayed(m))?.set.id ?? null);
const selectClass = 'h-10 w-full rounded-md border border-input bg-background px-2 text-sm shadow-xs md:h-9';
</script>

<template>
    <Head title="Match prep" />

    <component :is="leagueShell ? LeagueDetailLayout : AppLayout" v-bind="leagueShell ? { ...leagueShell, section: 'schedule' } : { breadcrumbs }">
        <div :class="leagueShell ? 'space-y-4' : 'mx-auto w-full max-w-6xl space-y-4 p-4 pb-12 md:p-6'">
            <PageHeader :as="leagueShell ? 'h2' : 'h1'" eyebrow="Prepare" title="Match prep">
                Plan your bring 6 and each game against your opponents' drafted rosters. Their match teamsheets are never shown here.
                <template v-if="leagues.length > 1" #actions>
                    <div class="w-full space-y-1 sm:w-64">
                        <Label for="prep-league" class="text-xs text-muted-foreground">League</Label>
                        <select id="prep-league" :class="selectClass" :value="String(selected_league_id)" @change="onLeagueChange">
                            <template v-if="activeLeagues.length > 0 && otherLeagues.length > 0">
                                <optgroup label="Active leagues">
                                    <option v-for="lg in activeLeagues" :key="lg.id" :value="String(lg.id)">{{ lg.name }}</option>
                                </optgroup>
                                <optgroup label="Past & upcoming leagues">
                                    <option v-for="lg in otherLeagues" :key="lg.id" :value="String(lg.id)">{{ lg.name }}</option>
                                </optgroup>
                            </template>
                            <option v-for="lg in leagues" v-else :key="lg.id" :value="String(lg.id)">{{ lg.name }}</option>
                        </select>
                    </div>
                </template>
            </PageHeader>

            <EmptyState
                v-if="leagues.length === 0"
                :icon="NotebookPen"
                title="No leagues yet"
                description="Join a league to prep for your matches."
            />
            <EmptyState
                v-else-if="team_id === null"
                :icon="NotebookPen"
                title="No team in this league"
                description="Match prep is for coaches with a team in the league."
            />
            <EmptyState
                v-else-if="matches.length === 0"
                :icon="NotebookPen"
                title="No matches yet"
                description="Your matches show up here once the schedule is made."
            />

            <template v-else>
                <div class="md:hidden">
                    <Label for="prep-round" class="mb-1 block text-xs text-muted-foreground">Match</Label>
                    <select id="prep-round" v-model="selectedSetId" :class="selectClass">
                        <option v-for="m in matches" :key="m.set.id" :value="m.set.id">
                            Round {{ m.set.round }} · {{ m.opponent.name }} · {{ roundSummary(m) }}{{ dirtySets.has(m.set.id) ? ' · unsaved' : '' }}
                        </option>
                    </select>
                </div>

                <div class="grid gap-4 md:grid-cols-[14rem_minmax(0,1fr)]">
                    <nav aria-label="Matches" class="hidden md:block">
                        <ul class="sticky top-20 space-y-1">
                            <li v-for="m in matches" :key="m.set.id">
                                <button
                                    type="button"
                                    class="flex w-full items-center gap-2 rounded-lg px-2 py-1.5 text-left transition-colors"
                                    :class="
                                        selectedSetId === m.set.id
                                            ? 'bg-primary/10 text-foreground ring-1 ring-primary/40'
                                            : 'text-muted-foreground hover:bg-accent/50'
                                    "
                                    :aria-current="selectedSetId === m.set.id ? 'true' : undefined"
                                    @click="selectedSetId = m.set.id"
                                >
                                    <TeamLogo :name="m.opponent.name" :logo="m.opponent.logo" size-class="size-7" />
                                    <span class="min-w-0 flex-1">
                                        <span class="block truncate text-sm font-medium text-foreground">{{ m.opponent.name }}</span>
                                        <span class="block text-[11px]">
                                            Round {{ m.set.round }} ·
                                            <span
                                                :class="
                                                    resultLabel(m) === 'Win'
                                                        ? 'text-emerald-600 dark:text-emerald-400'
                                                        : resultLabel(m) === 'Loss'
                                                          ? 'text-red-600 dark:text-red-400'
                                                          : ''
                                                "
                                                >{{ roundSummary(m) }}</span
                                            >
                                        </span>
                                    </span>
                                    <span v-if="dirtySets.has(m.set.id)" class="size-2 shrink-0 rounded-full bg-amber-500" title="Unsaved changes" />
                                    <span
                                        v-else-if="m.set.id === nextUnplayedId"
                                        class="shrink-0 rounded-full bg-primary px-1.5 py-px text-[9px] font-semibold text-primary-foreground uppercase"
                                        >Next</span
                                    >
                                </button>
                            </li>
                        </ul>
                    </nav>

                    <div class="min-w-0">
                        <MatchPrepMatchRow
                            v-for="m in matches"
                            v-show="m.set.id === selectedSetId"
                            :key="m.set.id"
                            :row="m"
                            :speed-stat-system="speed_stat_system"
                            @dirty="(d) => onDirty(m.set.id, d)"
                        />
                    </div>
                </div>
            </template>
        </div>
    </component>
</template>
