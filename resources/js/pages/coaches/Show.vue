<script setup lang="ts">
import TypeChip from '@/components/coverage/TypeChip.vue';
import TeamLogo from '@/components/league/TeamLogo.vue';
import PageHeader from '@/components/PageHeader.vue';
import AppLayout from '@/layouts/AppLayout.vue';
import { onPokemonSpriteError, resolvePokemonSprite } from '@/lib/pokemonSprite';
import { type BreadcrumbItem } from '@/types';
import { Head, Link } from '@inertiajs/vue3';
import { Crown } from 'lucide-vue-next';
import { computed } from 'vue';

interface CareerRecord {
    set_wins: number;
    set_losses: number;
    game_wins: number;
    game_losses: number;
    kills: number;
    faints: number;
}

interface Season extends CareerRecord {
    team_id: number;
    team_name: string;
    team_logo: string | null;
    league_id: number;
    league_name: string;
    league_status: string;
    champion: boolean;
    dropped: boolean;
    started_at: string | null;
}

interface HeadToHead {
    user_id: number;
    name: string;
    wins: number;
    losses: number;
}

interface TopMon {
    pokedex_id: number;
    name: string;
    sprite_url: string | null;
    type1: string | null;
    type2: string | null;
    games: number;
    kills: number;
    faints: number;
}

const props = defineProps<{
    coach: { id: number; name: string; avatar_url: string | null; showdown_username: string | null };
    totals: CareerRecord & { seasons: number; titles: number; set_win_rate: number | null; game_win_rate: number | null };
    seasons: Season[];
    head_to_head: HeadToHead[];
    top_pokemon: TopMon[];
}>();

const breadcrumbs = computed<BreadcrumbItem[]>(() => [
    { title: 'Home', href: '/dashboard' },
    { title: 'Coach records', href: '/coaches' },
    { title: props.coach.name, href: route('coaches.show', props.coach.id) },
]);

const tiles = computed(() => [
    { label: 'Set record', value: `${props.totals.set_wins}–${props.totals.set_losses}`, sub: pct(props.totals.set_win_rate) },
    { label: 'Game record', value: `${props.totals.game_wins}–${props.totals.game_losses}`, sub: pct(props.totals.game_win_rate) },
    { label: 'Titles', value: String(props.totals.titles), sub: `${props.totals.seasons} ${props.totals.seasons === 1 ? 'season' : 'seasons'}` },
    { label: 'KOs / faints', value: `${props.totals.kills} / ${props.totals.faints}`, sub: diff(props.totals.kills - props.totals.faints) },
]);

function pct(value: number | null): string {
    return value === null ? 'No decided sets' : `${value}% won`;
}

function diff(value: number): string {
    return `${value > 0 ? '+' : ''}${value} differential`;
}
</script>

<template>
    <AppLayout :breadcrumbs="breadcrumbs">
        <Head :title="`${coach.name} · Coach records`" />

        <div class="mx-auto w-full max-w-6xl space-y-6 px-4 py-8 sm:px-6 lg:px-8">
            <div class="flex items-center gap-4">
                <img v-if="coach.avatar_url" :src="coach.avatar_url" alt="" class="size-14 rounded-full object-cover" />
                <span v-else class="flex size-14 items-center justify-center rounded-full bg-muted text-xl font-semibold">{{
                    coach.name.slice(0, 1).toUpperCase()
                }}</span>
                <PageHeader eyebrow="Coach" :title="coach.name">
                    <template v-if="coach.showdown_username">Showdown: {{ coach.showdown_username }}</template>
                </PageHeader>
            </div>

            <dl class="grid grid-cols-2 gap-3 lg:grid-cols-4">
                <div v-for="tile in tiles" :key="tile.label" class="rounded-xl border bg-card p-3 sm:p-4">
                    <dt class="text-xs text-muted-foreground">{{ tile.label }}</dt>
                    <dd class="mt-1 font-display text-2xl font-semibold tabular-nums">{{ tile.value }}</dd>
                    <dd class="text-xs text-muted-foreground">{{ tile.sub }}</dd>
                </div>
            </dl>

            <section aria-labelledby="coach-seasons" class="rounded-xl border bg-card p-3 sm:p-4">
                <h2 id="coach-seasons" class="mb-2 text-sm font-semibold">Seasons</h2>
                <div class="-mx-3 overflow-x-auto sm:mx-0">
                    <table class="w-full min-w-[34rem] text-sm tabular-nums">
                        <thead class="text-xs text-muted-foreground">
                            <tr class="border-b">
                                <th scope="col" class="py-1.5 pr-2 pl-3 text-left font-medium sm:pl-0">League</th>
                                <th scope="col" class="px-2 text-left font-medium">Team</th>
                                <th scope="col" class="px-2 text-right font-medium">Sets</th>
                                <th scope="col" class="px-2 text-right font-medium">Games</th>
                                <th scope="col" class="pr-3 pl-2 text-right font-medium sm:pr-0">KOs / faints</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="season in seasons" :key="season.team_id" class="border-b last:border-0">
                                <td class="py-2 pr-2 pl-3 sm:pl-0">
                                    <Link :href="route('leagues.dashboard', season.league_id)" class="font-medium hover:underline">{{
                                        season.league_name
                                    }}</Link>
                                    <p class="flex items-center gap-1.5 text-xs text-muted-foreground">
                                        <span
                                            v-if="season.champion"
                                            class="inline-flex items-center gap-0.5 font-semibold text-amber-600 dark:text-amber-400"
                                            ><Crown class="size-3" /> Champion</span
                                        >
                                        <span>{{ season.league_status }}</span>
                                        <span v-if="season.dropped">· Dropped</span>
                                    </p>
                                </td>
                                <td class="px-2 py-2">
                                    <span class="flex min-w-0 items-center gap-2">
                                        <TeamLogo :name="season.team_name" :logo="season.team_logo" size-class="size-7" />
                                        <span class="truncate">{{ season.team_name }}</span>
                                    </span>
                                </td>
                                <td class="px-2 py-2 text-right font-semibold">{{ season.set_wins }}–{{ season.set_losses }}</td>
                                <td class="px-2 py-2 text-right">{{ season.game_wins }}–{{ season.game_losses }}</td>
                                <td class="py-2 pr-3 pl-2 text-right sm:pr-0">{{ season.kills }} / {{ season.faints }}</td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </section>

            <div class="grid gap-6 lg:grid-cols-2">
                <section aria-labelledby="coach-h2h" class="rounded-xl border bg-card p-3 sm:p-4">
                    <h2 id="coach-h2h" class="mb-2 text-sm font-semibold">Head to head</h2>
                    <p v-if="head_to_head.length === 0" class="text-sm text-muted-foreground">No decided sets yet.</p>
                    <ul v-else class="divide-y text-sm">
                        <li v-for="row in head_to_head" :key="row.user_id" class="flex items-center justify-between gap-2 py-1.5">
                            <Link :href="route('coaches.show', row.user_id)" class="truncate hover:underline">{{ row.name }}</Link>
                            <span
                                class="font-semibold tabular-nums"
                                :class="
                                    row.wins > row.losses
                                        ? 'text-emerald-600 dark:text-emerald-400'
                                        : row.wins < row.losses
                                          ? 'text-red-600 dark:text-red-400'
                                          : ''
                                "
                                >{{ row.wins }}–{{ row.losses }}</span
                            >
                        </li>
                    </ul>
                </section>

                <section aria-labelledby="coach-mons" class="rounded-xl border bg-card p-3 sm:p-4">
                    <h2 id="coach-mons" class="mb-2 text-sm font-semibold">Most brought Pokémon</h2>
                    <p v-if="top_pokemon.length === 0" class="text-sm text-muted-foreground">No replay data yet.</p>
                    <ul v-else class="space-y-1">
                        <li v-for="mon in top_pokemon" :key="mon.pokedex_id" class="flex items-center gap-2 rounded-lg bg-muted/40 p-1.5">
                            <img
                                :src="resolvePokemonSprite({ name: mon.name.toLowerCase(), sprite_url: mon.sprite_url })"
                                :alt="mon.name"
                                class="size-8 shrink-0 object-contain"
                                loading="lazy"
                                @error="onPokemonSpriteError($event, mon.name)"
                            />
                            <div class="min-w-0 flex-1">
                                <p class="truncate text-sm font-medium">{{ mon.name }}</p>
                                <p class="flex gap-0.5">
                                    <TypeChip v-if="mon.type1" :type="mon.type1" />
                                    <TypeChip v-if="mon.type2 && mon.type2 !== '-'" :type="mon.type2" />
                                </p>
                            </div>
                            <span class="text-right text-xs text-muted-foreground tabular-nums">
                                <span class="block font-semibold text-foreground">{{ mon.games }} games</span>
                                {{ mon.kills }} KOs · {{ mon.faints }} faints
                            </span>
                        </li>
                    </ul>
                </section>
            </div>
        </div>
    </AppLayout>
</template>
