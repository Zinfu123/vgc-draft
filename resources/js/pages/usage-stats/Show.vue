<script setup lang="ts">
import AppLayout from '@/layouts/AppLayout.vue';
import { type BreadcrumbItem } from '@/types';
import { Head, Link, router } from '@inertiajs/vue3';
import { ExternalLink } from 'lucide-vue-next';
import { computed } from 'vue';

interface Pokemon {
    pokedex_id: number;
    name: string;
    sprite_url: string | null;
    type1: string;
    type2: string | null;
}

interface Stat {
    draft_pick_count: number;
    draft_ban_count: number;
    match_bring_count: number;
    game_wins: number;
    game_losses: number;
    ko_count: number;
}

interface GameEntry {
    set_id: number;
    round: number;
    game_number: number;
    team1_name: string | null;
    team2_name: string | null;
    team1_score: number | null;
    team2_score: number | null;
    won_game: boolean;
    ko_count: number;
    replay_url: string | null;
}

const props = defineProps<{
    filters: { regulation: string };
    regulations: { slug: string; name: string }[];
    pokemon: Pokemon;
    stat: Stat | null;
    games: GameEntry[];
}>();

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Home', href: '/dashboard' },
    { title: 'Usage stats', href: route('usage-stats.index', props.filters.regulation ? { regulation: props.filters.regulation } : {}) },
    { title: props.pokemon.name ?? 'Pokémon', href: '#' },
];

const indexHref = computed(() => route('usage-stats.index', props.filters.regulation ? { regulation: props.filters.regulation } : {}));

function setRegulation(slug: string): void {
    if (slug === props.filters.regulation) {
        return;
    }
    router.get(
        route('usage-stats.show', slug ? { pokedex_id: props.pokemon.pokedex_id, regulation: slug } : { pokedex_id: props.pokemon.pokedex_id }),
        {},
        { preserveScroll: true, preserveState: true },
    );
}

const gameWinRate = computed(() => {
    if (!props.stat) return null;
    const played = props.stat.game_wins + props.stat.game_losses;
    return played > 0 ? props.stat.game_wins / played : null;
});

function typeStyle(type1: string, type2: string | null): string {
    const t1 = type1.toLowerCase();
    const t2 = type2?.toLowerCase();
    const hasType2 = t2 && t2 !== '-' && t2 !== '';
    if (hasType2) {
        return `background-image: linear-gradient(90deg, var(--${t1}type) 50%, var(--${t2}type) 50%)`;
    }
    return `background-color: var(--${t1}type)`;
}

function typeBadgeStyle(type: string): string {
    return `background-color: var(--${type.toLowerCase()}type)`;
}
</script>

<template>
    <AppLayout :breadcrumbs="breadcrumbs">
        <Head :title="`${pokemon.name} — Usage Stats`" />

        <div class="mx-auto w-full max-w-5xl px-4 py-8 sm:px-6 lg:px-8">
            <!-- Header card -->
            <div class="mb-8 overflow-hidden rounded-xl border border-border bg-card">
                <!-- Type gradient banner -->
                <div class="h-2 w-full" :style="typeStyle(pokemon.type1, pokemon.type2)" />
                <div class="flex items-center gap-5 px-6 py-5">
                    <img v-if="pokemon.sprite_url" :src="pokemon.sprite_url" :alt="pokemon.name" class="h-20 w-20 shrink-0 object-contain" />
                    <div v-else class="h-20 w-20 shrink-0" />
                    <div class="flex flex-col gap-2">
                        <h1 class="text-2xl font-bold">{{ pokemon.name }}</h1>
                        <div class="flex gap-1.5">
                            <span
                                class="rounded-full px-2.5 py-0.5 text-xs font-semibold text-white capitalize"
                                :style="typeBadgeStyle(pokemon.type1)"
                                >{{ pokemon.type1 }}</span
                            >
                            <span
                                v-if="pokemon.type2 && pokemon.type2 !== '-'"
                                class="rounded-full px-2.5 py-0.5 text-xs font-semibold text-white capitalize"
                                :style="typeBadgeStyle(pokemon.type2)"
                                >{{ pokemon.type2 }}</span
                            >
                        </div>
                    </div>
                    <div class="ml-auto">
                        <Link :href="indexHref" class="text-sm text-muted-foreground transition-colors hover:text-foreground">
                            ← Back to all stats
                        </Link>
                    </div>
                </div>
            </div>

            <div v-if="regulations.length" role="radiogroup" aria-label="Regulation" class="-mx-1 mb-6 flex gap-1.5 overflow-x-auto px-1 pb-0.5">
                <button
                    v-for="option in [{ slug: '', name: 'All leagues' }, ...regulations]"
                    :key="option.slug"
                    type="button"
                    role="radio"
                    :aria-checked="filters.regulation === option.slug"
                    class="shrink-0 rounded-full border px-3 py-1.5 text-sm font-medium whitespace-nowrap transition-colors"
                    :class="
                        filters.regulation === option.slug
                            ? 'border-primary bg-primary text-primary-foreground'
                            : 'border-border bg-background text-muted-foreground hover:text-foreground'
                    "
                    @click="setRegulation(option.slug)"
                >
                    {{ option.name }}
                </button>
            </div>

            <!-- Stat summary cards -->
            <div class="mb-8 grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                <div class="rounded-xl border border-border bg-card p-5">
                    <p class="text-xs font-medium tracking-wider text-muted-foreground uppercase">Draft picks</p>
                    <p class="mt-1 text-3xl font-bold tabular-nums">{{ stat?.draft_pick_count ?? 0 }}</p>
                </div>
                <div class="rounded-xl border border-border bg-card p-5">
                    <p class="text-xs font-medium tracking-wider text-muted-foreground uppercase">Bring appearances</p>
                    <p class="mt-1 text-3xl font-bold tabular-nums">{{ stat?.match_bring_count ?? 0 }}</p>
                </div>
                <div class="rounded-xl border border-border bg-card p-5">
                    <p class="text-xs font-medium tracking-wider text-muted-foreground uppercase">Game record</p>
                    <p class="mt-1 text-3xl font-bold tabular-nums">
                        <span class="text-green-700 dark:text-green-400">{{ stat?.game_wins ?? 0 }}</span>
                        <span class="mx-1 text-xl text-muted-foreground">–</span>
                        <span class="text-destructive">{{ stat?.game_losses ?? 0 }}</span>
                    </p>
                    <p class="mt-1 text-xs text-muted-foreground tabular-nums">
                        {{ gameWinRate !== null ? (gameWinRate * 100).toFixed(1) + '% win rate' : 'No games yet' }}
                    </p>
                </div>
                <div class="rounded-xl border border-border bg-card p-5">
                    <p class="text-xs font-medium tracking-wider text-muted-foreground uppercase">Total KOs</p>
                    <p class="mt-1 text-3xl font-bold text-rose-600 tabular-nums dark:text-rose-400">{{ stat?.ko_count ?? 0 }}</p>
                </div>
            </div>

            <!-- Games table -->
            <div class="rounded-xl border border-border bg-card">
                <div class="border-b border-border px-5 py-4">
                    <h2 class="font-semibold">Games from replays</h2>
                    <p class="mt-0.5 text-xs text-muted-foreground">Every game where {{ pokemon.name }} was brought, parsed from Showdown replays.</p>
                </div>

                <div v-if="games.length === 0" class="px-5 py-10 text-center text-sm text-muted-foreground">
                    No replay game data found for {{ pokemon.name }}. Replays must be submitted and usage stats rebuilt.
                </div>

                <div v-else class="overflow-x-auto">
                    <table class="w-full text-left text-sm">
                        <thead class="border-b border-border">
                            <tr>
                                <th class="px-4 py-2.5 text-xs font-medium whitespace-nowrap text-muted-foreground">Round</th>
                                <th class="px-4 py-2.5 text-xs font-medium whitespace-nowrap text-muted-foreground">Match</th>
                                <th class="px-4 py-2.5 text-xs font-medium whitespace-nowrap text-muted-foreground">Game</th>
                                <th class="px-4 py-2.5 text-xs font-medium whitespace-nowrap text-muted-foreground">Score</th>
                                <th class="px-4 py-2.5 text-xs font-medium whitespace-nowrap text-muted-foreground">Result</th>
                                <th class="px-4 py-2.5 text-xs font-medium whitespace-nowrap text-muted-foreground">KOs</th>
                                <th class="px-4 py-2.5 text-xs font-medium whitespace-nowrap text-muted-foreground">Replay</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-border">
                            <tr v-for="(g, i) in games" :key="i" class="transition-colors hover:bg-muted/40">
                                <!-- Round -->
                                <td class="px-4 py-2.5 text-muted-foreground tabular-nums">R{{ g.round }}</td>

                                <!-- Match -->
                                <td class="px-4 py-2.5">
                                    <Link
                                        :href="route('sets.show', { set_id: g.set_id })"
                                        class="font-medium whitespace-nowrap transition-colors hover:text-primary"
                                    >
                                        {{ g.team1_name ?? '?' }} vs {{ g.team2_name ?? '?' }}
                                    </Link>
                                </td>

                                <!-- Game number -->
                                <td class="px-4 py-2.5 text-muted-foreground tabular-nums">G{{ g.game_number }}</td>

                                <!-- Series score -->
                                <td class="px-4 py-2.5 whitespace-nowrap text-muted-foreground tabular-nums">
                                    <span v-if="g.team1_score !== null && g.team2_score !== null"> {{ g.team1_score }}–{{ g.team2_score }} </span>
                                    <span v-else>—</span>
                                </td>

                                <!-- Win/Loss badge -->
                                <td class="px-4 py-2.5">
                                    <span
                                        class="rounded-full px-2 py-0.5 text-xs font-semibold"
                                        :class="
                                            g.won_game
                                                ? 'bg-green-100 text-green-800 dark:bg-green-900/40 dark:text-green-300'
                                                : 'bg-red-100 text-red-700 dark:bg-red-900/40 dark:text-red-300'
                                        "
                                    >
                                        {{ g.won_game ? 'W' : 'L' }}
                                    </span>
                                </td>

                                <!-- KOs scored in this game -->
                                <td class="px-4 py-2.5 tabular-nums">
                                    <span v-if="g.ko_count > 0" class="font-medium text-rose-600 dark:text-rose-400">{{ g.ko_count }}</span>
                                    <span v-else class="text-muted-foreground">0</span>
                                </td>

                                <!-- Replay link -->
                                <td class="px-4 py-2.5">
                                    <a
                                        v-if="g.replay_url"
                                        :href="g.replay_url"
                                        target="_blank"
                                        rel="noopener noreferrer"
                                        class="inline-flex items-center gap-1 text-sm text-primary hover:underline"
                                    >
                                        Watch <ExternalLink class="size-3" />
                                    </a>
                                    <span v-else class="text-xs text-muted-foreground">—</span>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </AppLayout>
</template>
