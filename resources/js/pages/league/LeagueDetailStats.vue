<script setup lang="ts">
import EmptyState from '@/components/EmptyState.vue';
import PageHeader from '@/components/PageHeader.vue';
import type { LeagueDetailSection } from '@/components/league/LeagueDetailLayout.vue';
import LeagueDetailLayout from '@/components/league/LeagueDetailLayout.vue';
import { Input } from '@/components/ui/input';
import { onPokemonSpriteError, resolvePokemonSprite } from '@/lib/pokemonSprite';
import { Head, usePage } from '@inertiajs/vue3';
import { BarChart3, Search, Swords, Users } from 'lucide-vue-next';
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
    league_id: number;
    name: string;
    coach: string;
    logo: string | null;
    set_wins: number;
    set_losses: number;
    victory_points: number;
    user_id?: number | null;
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

interface KillLeader {
    pokedex_id: number;
    name: string | null;
    sprite_url: string | null;
    type1: string | null;
    type2: string | null;
    coach: string | null;
    /** Missing on results cached before these fields existed. */
    team_id?: number | null;
    team_name?: string | null;
    kills: number;
    deaths: number;
    differential: number;
    gp: number;
    games_brought: number;
    avg_ko_per_game: number | null;
    damage: number;
}

const props = defineProps<{
    league: League;
    section: LeagueDetailSection;
    teams: Team[];
    draft: Draft | null;
    adminFlag: boolean | number;
    matchConfig: MatchConfig | null;
    killLeaders: KillLeader[] | null;
}>();

const currentUserId = computed(() => (usePage().props.auth?.user as { id?: number } | null)?.id ?? null);
const myTeam = computed(() => props.teams.find((team) => team.user_id != null && team.user_id === currentUserId.value) ?? null);

function teamLabel(mon: KillLeader): string {
    return mon.team_name ?? mon.coach ?? '—';
}

function isMine(mon: KillLeader): boolean {
    return myTeam.value !== null && mon.team_id === myTeam.value.id;
}

const leaders = computed(() => props.killLeaders ?? []);
const hasAnyKills = computed(() => leaders.value.some((p) => p.kills > 0));
const hasAnyDamage = computed(() => leaders.value.some((p) => p.damage > 0));

// ── Podium ──────────────────────────────────────────────────────────────────

const topThree = computed(() => [...leaders.value].sort((a, b) => b.kills - a.kills || b.differential - a.differential).slice(0, 3));

const medals = [
    { label: '1st', ring: 'ring-amber-400/70', badge: 'bg-amber-400 text-amber-950' },
    { label: '2nd', ring: 'ring-slate-300/70', badge: 'bg-slate-300 text-slate-900' },
    { label: '3rd', ring: 'ring-orange-700/70', badge: 'bg-orange-700 text-orange-50' },
];

function typeKey(type: string | null): string | null {
    const key = type?.toLowerCase();

    return key && key !== '-' ? key : null;
}

/** Card wash in the Pokémon's type colours, like the Pokédex cards. */
function podiumStyle(mon: KillLeader): Record<string, string> {
    const first = `var(--${typeKey(mon.type1) ?? 'normal'}type)`;
    const second = typeKey(mon.type2) ? `var(--${typeKey(mon.type2)}type)` : first;

    return {
        backgroundImage: [
            `radial-gradient(circle at 75% 40%, color-mix(in oklch, ${first} 45%, transparent) 0%, transparent 60%)`,
            `linear-gradient(135deg, color-mix(in oklch, ${first} 28%, var(--card)) 0%, var(--card) 55%, color-mix(in oklch, ${second} 28%, var(--card)) 100%)`,
        ].join(', '),
    };
}

function typesOf(mon: KillLeader): string[] {
    return [typeKey(mon.type1), typeKey(mon.type2)].filter((type): type is string => type !== null);
}

// ── Team totals ─────────────────────────────────────────────────────────────

const teamTotals = computed(() => {
    const totals = new Map<
        string,
        { key: string; label: string; isMine: boolean; kills: number; deaths: number; damage: number; best: KillLeader }
    >();

    for (const mon of leaders.value) {
        const key = mon.team_id != null ? `team-${mon.team_id}` : `coach-${mon.coach ?? '?'}`;
        const entry = totals.get(key) ?? { key, label: teamLabel(mon), isMine: isMine(mon), kills: 0, deaths: 0, damage: 0, best: mon };

        entry.kills += mon.kills;
        entry.deaths += mon.deaths;
        entry.damage += mon.damage;

        if (mon.kills > entry.best.kills) {
            entry.best = mon;
        }

        totals.set(key, entry);
    }

    return [...totals.values()].sort((a, b) => b.kills - a.kills || a.deaths - b.deaths);
});

// ── Table ───────────────────────────────────────────────────────────────────

type SortKey = 'kills' | 'deaths' | 'differential' | 'games_brought' | 'avg_ko_per_game' | 'damage';

const sortKey = ref<SortKey>('kills');
const sortDir = ref<'asc' | 'desc'>('desc');
const search = ref('');
const teamFilter = ref('');

const columns = computed(() => {
    const list: { key: SortKey; label: string; title: string; phone: boolean }[] = [
        { key: 'kills', label: 'K', title: 'Knockouts', phone: true },
        { key: 'deaths', label: 'D', title: 'Times fainted', phone: true },
        { key: 'differential', label: '+/-', title: 'Knockouts minus faints', phone: true },
        { key: 'games_brought', label: 'GP', title: 'Games brought', phone: false },
        { key: 'avg_ko_per_game', label: 'KO/G', title: 'Knockouts per game brought', phone: false },
    ];

    if (hasAnyDamage.value) {
        list.push({ key: 'damage', label: 'Dmg', title: 'Damage dealt', phone: false });
    }

    return list;
});

function setSort(key: SortKey): void {
    if (sortKey.value === key) {
        sortDir.value = sortDir.value === 'desc' ? 'asc' : 'desc';
    } else {
        sortKey.value = key;
        sortDir.value = 'desc';
    }
}

const teamOptions = computed(() => teamTotals.value.map((team) => ({ value: team.key, label: team.label })));

const tableRows = computed(() => {
    const query = search.value.trim().toLowerCase().replace(/\s+/g, '-');

    return leaders.value
        .filter((mon) => query === '' || (mon.name ?? '').toLowerCase().includes(query))
        .filter((mon) => {
            if (teamFilter.value === '') {
                return true;
            }

            const key = mon.team_id != null ? `team-${mon.team_id}` : `coach-${mon.coach ?? '?'}`;

            return key === teamFilter.value;
        })
        .sort((a, b) => {
            const av = a[sortKey.value];
            const bv = b[sortKey.value];

            if (av === bv) {
                return b.kills - a.kills;
            }

            if (av == null) {
                return 1;
            }

            if (bv == null) {
                return -1;
            }

            const cmp = av < bv ? -1 : 1;

            return sortDir.value === 'asc' ? cmp : -cmp;
        });
});

// ── Damage ──────────────────────────────────────────────────────────────────

const topFiveDamage = computed(() =>
    [...leaders.value]
        .filter((p) => p.damage > 0)
        .sort((a, b) => b.damage - a.damage)
        .slice(0, 5),
);
const maxDamage = computed(() => topFiveDamage.value[0]?.damage ?? 1);

function formatSigned(value: number): string {
    return value > 0 ? `+${value}` : String(value);
}

function differentialClass(value: number): string {
    if (value > 0) {
        return 'text-emerald-600 dark:text-emerald-400';
    }

    return value < 0 ? 'text-rose-600 dark:text-rose-400' : 'text-muted-foreground';
}

function formatAvg(value: number | null): string {
    return value == null ? '—' : value.toFixed(2);
}

function formatName(name: string | null): string {
    return (name ?? '?').replace(/-/g, ' ');
}

const selectClass = 'h-9 rounded-md border border-input bg-background px-2 text-sm focus:ring-2 focus:ring-ring focus:outline-none';
</script>

<template>
    <LeagueDetailLayout :league="league" section="stats" :teams="teams" :draft="draft" :adminFlag="adminFlag" :matchConfig="matchConfig">
        <Head :title="`Stats · ${league.name}`" />

        <div class="flex flex-col gap-8">
            <PageHeader as="h2" eyebrow="Stats" title="League stats" :icon="BarChart3">
                Knockouts, faints and damage from every replay imported this season.
            </PageHeader>

            <!-- Loading -->
            <div v-if="killLeaders === null" class="flex flex-col gap-4" aria-busy="true">
                <div class="grid grid-cols-1 gap-4 sm:grid-cols-3">
                    <div v-for="i in 3" :key="i" class="h-48 animate-pulse rounded-xl bg-muted" />
                </div>
                <div class="h-64 animate-pulse rounded-xl bg-muted" />
            </div>

            <EmptyState
                v-else-if="!hasAnyKills"
                :icon="BarChart3"
                title="No battle data yet"
                description="Stats appear once replays have been imported for league matches."
            />

            <template v-else>
                <!-- Podium -->
                <section class="flex flex-col gap-3" aria-labelledby="stats-leaders">
                    <h3 id="stats-leaders" class="font-display text-lg font-semibold">Knockout leaders</h3>
                    <ol class="grid grid-cols-1 gap-4 sm:grid-cols-3">
                        <li
                            v-for="(mon, index) in topThree"
                            :key="mon.pokedex_id"
                            class="relative flex flex-col gap-3 overflow-hidden rounded-xl border border-border/80 p-4 shadow-sm ring-2"
                            :class="medals[index].ring"
                            :style="podiumStyle(mon)"
                        >
                            <div class="flex items-center justify-between gap-2">
                                <span class="rounded-full px-2 py-0.5 text-xs font-bold" :class="medals[index].badge">{{ medals[index].label }}</span>
                                <span class="truncate text-xs font-medium text-muted-foreground">{{ teamLabel(mon) }}</span>
                            </div>
                            <div class="flex items-center gap-3">
                                <img
                                    :src="resolvePokemonSprite(mon)"
                                    :alt="mon.name ?? ''"
                                    class="size-24 shrink-0 object-contain drop-shadow-[0_4px_6px_rgb(0_0_0/0.35)] sm:size-28"
                                    @error="onPokemonSpriteError($event, mon.name)"
                                />
                                <div class="min-w-0">
                                    <p class="truncate font-display text-xl font-bold capitalize">{{ formatName(mon.name) }}</p>
                                    <div class="mt-1 flex flex-wrap gap-1">
                                        <span
                                            v-for="type in typesOf(mon)"
                                            :key="type"
                                            class="rounded-full px-2 py-px text-[10px] font-semibold tracking-wide text-white uppercase [text-shadow:0_1px_1px_rgb(0_0_0/0.5)]"
                                            :style="{ backgroundColor: `var(--${type}type)` }"
                                            >{{ type }}</span
                                        >
                                    </div>
                                    <p class="mt-2 font-display text-3xl leading-none font-bold tabular-nums">
                                        {{ mon.kills }} <span class="text-sm font-medium text-muted-foreground">KOs</span>
                                    </p>
                                </div>
                            </div>
                            <dl class="grid grid-cols-4 gap-1 rounded-lg bg-background/60 p-2 text-center backdrop-blur-sm">
                                <div>
                                    <dt class="text-[10px] text-muted-foreground uppercase">Faints</dt>
                                    <dd class="font-semibold tabular-nums">{{ mon.deaths }}</dd>
                                </div>
                                <div>
                                    <dt class="text-[10px] text-muted-foreground uppercase">+/-</dt>
                                    <dd class="font-semibold tabular-nums" :class="differentialClass(mon.differential)">
                                        {{ formatSigned(mon.differential) }}
                                    </dd>
                                </div>
                                <div>
                                    <dt class="text-[10px] text-muted-foreground uppercase">GP</dt>
                                    <dd class="font-semibold tabular-nums">{{ mon.games_brought }}</dd>
                                </div>
                                <div>
                                    <dt class="text-[10px] text-muted-foreground uppercase">KO/G</dt>
                                    <dd class="font-semibold tabular-nums">{{ formatAvg(mon.avg_ko_per_game) }}</dd>
                                </div>
                            </dl>
                        </li>
                    </ol>
                </section>

                <!-- Team totals + damage -->
                <div class="grid gap-6 lg:grid-cols-2">
                    <section class="flex flex-col gap-3" aria-labelledby="stats-teams">
                        <h3 id="stats-teams" class="flex items-center gap-2 font-display text-lg font-semibold">
                            <Users class="size-4 text-primary" aria-hidden="true" /> Team totals
                        </h3>
                        <ol class="divide-y divide-border overflow-hidden rounded-xl border border-border/80 bg-card shadow-sm">
                            <li
                                v-for="(team, index) in teamTotals"
                                :key="team.key"
                                class="flex items-center gap-3 px-3 py-2"
                                :class="team.isMine ? 'bg-primary/[0.07]' : ''"
                            >
                                <span class="w-5 text-right font-display text-sm font-semibold text-muted-foreground tabular-nums">{{
                                    index + 1
                                }}</span>
                                <img
                                    :src="resolvePokemonSprite(team.best)"
                                    alt=""
                                    class="size-9 shrink-0 object-contain"
                                    loading="lazy"
                                    :title="`Top scorer: ${formatName(team.best.name)}`"
                                    @error="onPokemonSpriteError($event, team.best.name)"
                                />
                                <p class="min-w-0 flex-1 truncate text-sm font-medium">
                                    {{ team.label }}
                                    <span
                                        v-if="team.isMine"
                                        class="ml-1 rounded-full bg-primary px-1.5 py-px text-[9px] font-semibold text-primary-foreground uppercase"
                                        >You</span
                                    >
                                </p>
                                <dl class="flex shrink-0 gap-3 text-right text-sm tabular-nums">
                                    <div>
                                        <dt class="sr-only">Knockouts</dt>
                                        <dd class="font-semibold">
                                            {{ team.kills }} <span class="text-xs font-normal text-muted-foreground">KO</span>
                                        </dd>
                                    </div>
                                    <div>
                                        <dt class="sr-only">Faints</dt>
                                        <dd>{{ team.deaths }} <span class="text-xs text-muted-foreground">F</span></dd>
                                    </div>
                                    <div class="w-9">
                                        <dt class="sr-only">Difference</dt>
                                        <dd class="font-semibold" :class="differentialClass(team.kills - team.deaths)">
                                            {{ formatSigned(team.kills - team.deaths) }}
                                        </dd>
                                    </div>
                                </dl>
                            </li>
                        </ol>
                    </section>

                    <section v-if="hasAnyDamage" class="flex flex-col gap-3" aria-labelledby="stats-damage">
                        <h3 id="stats-damage" class="flex items-center gap-2 font-display text-lg font-semibold">
                            <Swords class="size-4 text-primary" aria-hidden="true" /> Most damage
                        </h3>
                        <ol class="flex flex-col gap-2 rounded-xl border border-border/80 bg-card p-3 shadow-sm">
                            <li v-for="(mon, index) in topFiveDamage" :key="mon.pokedex_id" class="flex items-center gap-3">
                                <span class="w-5 text-right font-display text-sm font-semibold text-muted-foreground tabular-nums">{{
                                    index + 1
                                }}</span>
                                <img
                                    :src="resolvePokemonSprite(mon)"
                                    alt=""
                                    class="size-10 shrink-0 object-contain"
                                    loading="lazy"
                                    @error="onPokemonSpriteError($event, mon.name)"
                                />
                                <div class="min-w-0 flex-1">
                                    <div class="flex items-baseline justify-between gap-2">
                                        <p class="truncate text-sm font-medium capitalize">
                                            {{ formatName(mon.name) }}
                                            <span class="text-xs font-normal text-muted-foreground normal-case">{{ teamLabel(mon) }}</span>
                                        </p>
                                        <p class="shrink-0 text-sm font-semibold tabular-nums">{{ mon.damage.toLocaleString() }}</p>
                                    </div>
                                    <div class="mt-1 h-1.5 overflow-hidden rounded-full bg-muted">
                                        <div
                                            class="h-full rounded-full bg-primary"
                                            :style="{ width: `${Math.max(4, (mon.damage / maxDamage) * 100)}%` }"
                                        />
                                    </div>
                                </div>
                            </li>
                        </ol>
                    </section>
                </div>

                <!-- Full table -->
                <section class="flex flex-col gap-3" aria-labelledby="stats-all">
                    <div class="flex flex-wrap items-center gap-2">
                        <h3 id="stats-all" class="mr-auto font-display text-lg font-semibold">Every Pokémon</h3>
                        <div class="relative w-full sm:w-56">
                            <Search
                                class="pointer-events-none absolute top-1/2 left-2.5 size-4 -translate-y-1/2 text-muted-foreground"
                                aria-hidden="true"
                            />
                            <Input v-model="search" type="search" placeholder="Search Pokémon" class="h-9 pl-8" aria-label="Search Pokémon" />
                        </div>
                        <select v-model="teamFilter" :class="selectClass" aria-label="Filter by team">
                            <option value="">All teams</option>
                            <option v-for="team in teamOptions" :key="team.value" :value="team.value">{{ team.label }}</option>
                        </select>
                    </div>

                    <div class="overflow-x-auto rounded-xl border border-border/80 bg-card shadow-sm">
                        <table class="w-full text-sm">
                            <thead>
                                <tr class="border-b border-border bg-muted/40 text-xs text-muted-foreground uppercase">
                                    <th scope="col" class="w-8 px-3 py-2 text-left">#</th>
                                    <th scope="col" class="px-3 py-2 text-left">Pokémon</th>
                                    <th
                                        v-for="column in columns"
                                        :key="column.key"
                                        scope="col"
                                        class="px-2 py-2 text-right"
                                        :class="column.phone ? '' : 'hidden sm:table-cell'"
                                        :aria-sort="sortKey === column.key ? (sortDir === 'desc' ? 'descending' : 'ascending') : 'none'"
                                    >
                                        <button
                                            type="button"
                                            class="inline-flex items-center gap-0.5 uppercase hover:text-foreground"
                                            :class="sortKey === column.key ? 'text-foreground' : ''"
                                            :title="column.title"
                                            @click="setSort(column.key)"
                                        >
                                            {{ column.label
                                            }}<span v-if="sortKey === column.key" aria-hidden="true">{{ sortDir === 'desc' ? '↓' : '↑' }}</span>
                                        </button>
                                    </th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr
                                    v-for="(mon, index) in tableRows"
                                    :key="mon.pokedex_id"
                                    class="border-b border-border/50 last:border-0"
                                    :class="isMine(mon) ? 'bg-primary/[0.07]' : 'hover:bg-muted/30'"
                                >
                                    <td class="px-3 py-1.5 text-muted-foreground tabular-nums">{{ index + 1 }}</td>
                                    <td class="px-3 py-1.5">
                                        <div class="flex items-center gap-2">
                                            <img
                                                :src="resolvePokemonSprite(mon)"
                                                alt=""
                                                class="size-8 shrink-0 object-contain"
                                                loading="lazy"
                                                @error="onPokemonSpriteError($event, mon.name)"
                                            />
                                            <div class="min-w-0">
                                                <p class="truncate font-medium capitalize">{{ formatName(mon.name) }}</p>
                                                <p class="truncate text-xs text-muted-foreground">{{ teamLabel(mon) }}</p>
                                            </div>
                                        </div>
                                    </td>
                                    <td class="px-2 py-1.5 text-right font-semibold tabular-nums">{{ mon.kills }}</td>
                                    <td class="px-2 py-1.5 text-right tabular-nums">{{ mon.deaths }}</td>
                                    <td class="px-2 py-1.5 text-right font-semibold tabular-nums" :class="differentialClass(mon.differential)">
                                        {{ formatSigned(mon.differential) }}
                                    </td>
                                    <td class="hidden px-2 py-1.5 text-right text-muted-foreground tabular-nums sm:table-cell">
                                        {{ mon.games_brought }}
                                    </td>
                                    <td class="hidden px-2 py-1.5 text-right tabular-nums sm:table-cell">{{ formatAvg(mon.avg_ko_per_game) }}</td>
                                    <td v-if="hasAnyDamage" class="hidden px-2 py-1.5 text-right text-muted-foreground tabular-nums sm:table-cell">
                                        {{ mon.damage.toLocaleString() }}
                                    </td>
                                </tr>
                                <tr v-if="tableRows.length === 0">
                                    <td :colspan="columns.length + 2" class="px-3 py-6 text-center text-sm text-muted-foreground">
                                        No Pokémon match.
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </section>
            </template>
        </div>
    </LeagueDetailLayout>
</template>
