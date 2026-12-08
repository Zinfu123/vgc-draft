<script setup lang="ts">
import TeamLogo from '@/components/league/TeamLogo.vue';
import type { RosterEntry } from '@/components/roster/rosterTypes';
import { onPokemonSpriteError, resolvePokemonSprite } from '@/lib/pokemonSprite';
import { Link } from '@inertiajs/vue3';

const props = defineProps<{
    entry: RosterEntry;
    draftPoints: number | null;
    isSearching: boolean;
}>();

function isHighlighted(pokemonId: number): boolean {
    return props.entry.matchedPokemonIds.includes(pokemonId);
}
</script>

<template>
    <Link
        :href="route('leagues.team', { league: entry.team.league_id, team: entry.team.id })"
        class="group flex h-full min-w-0 flex-col gap-4 rounded-xl border bg-card p-4 shadow-sm transition-all outline-none hover:-translate-y-0.5 hover:border-primary/40 hover:shadow-md focus-visible:ring-2 focus-visible:ring-ring sm:p-5"
        :class="[
            entry.isMine ? 'border-primary/50 bg-gradient-to-b from-primary/[0.08] to-card' : 'border-border/80',
            isSearching && !entry.isMatch ? 'opacity-40' : '',
        ]"
    >
        <div class="flex items-center gap-3">
            <TeamLogo :name="entry.team.name" :logo="entry.team.logo ?? entry.team.coach_discord_avatar_url" size-class="size-12" />
            <div class="min-w-0 flex-1">
                <div class="flex items-center gap-2">
                    <h3 class="truncate font-display leading-tight font-semibold group-hover:text-primary">{{ entry.team.name }}</h3>
                    <span
                        v-if="entry.isMine"
                        class="shrink-0 rounded-full bg-primary px-2 py-0.5 text-[10px] font-semibold text-primary-foreground uppercase"
                        >You</span
                    >
                </div>
                <p class="truncate text-xs text-muted-foreground">Coach {{ entry.team.coach }}</p>
            </div>
            <span class="shrink-0 font-display text-sm font-semibold text-muted-foreground tabular-nums">#{{ entry.rank }}</span>
        </div>

        <dl class="grid grid-cols-3 gap-2 text-center">
            <div class="rounded-lg bg-muted/40 px-2 py-1.5">
                <dt class="text-[10px] font-medium tracking-wide text-muted-foreground uppercase">Record</dt>
                <dd class="font-display text-sm font-semibold tabular-nums">{{ entry.team.set_wins }}–{{ entry.team.set_losses }}</dd>
            </div>
            <div class="rounded-lg bg-muted/40 px-2 py-1.5">
                <dt class="text-[10px] font-medium tracking-wide text-muted-foreground uppercase">VP</dt>
                <dd class="font-display text-sm font-semibold tabular-nums">{{ entry.team.victory_points }}</dd>
            </div>
            <div class="rounded-lg bg-muted/40 px-2 py-1.5">
                <dt class="text-[10px] font-medium tracking-wide text-muted-foreground uppercase">Points</dt>
                <dd class="font-display text-sm font-semibold tabular-nums">
                    {{ entry.team.points_spent }}<span v-if="draftPoints" class="text-muted-foreground">/{{ draftPoints }}</span>
                </dd>
            </div>
        </dl>

        <ul v-if="entry.team.pokemon.length > 0" class="grid grid-cols-4 gap-x-1 gap-y-2 sm:grid-cols-5">
            <li
                v-for="mon in entry.team.pokemon"
                :key="mon.id"
                class="flex min-w-0 flex-col items-center rounded-lg px-0.5 py-1"
                :class="isHighlighted(mon.id) ? 'bg-primary/15 ring-1 ring-primary/50' : ''"
                :title="`${mon.name} · ${mon.cost} pts`"
            >
                <img
                    :src="resolvePokemonSprite(mon)"
                    :alt="mon.name"
                    class="size-12 object-contain drop-shadow-sm sm:size-14"
                    loading="lazy"
                    @error="onPokemonSpriteError($event, mon.name)"
                />
                <span class="w-full truncate text-center text-[11px] leading-tight capitalize">{{ mon.name.replace(/-/g, ' ') }}</span>
                <span class="text-[10px] leading-tight text-muted-foreground tabular-nums">{{ mon.cost }}</span>
            </li>
        </ul>
        <p v-else class="rounded-lg border border-dashed border-border/60 px-3 py-4 text-center text-xs text-muted-foreground">
            No Pokémon drafted yet
        </p>
    </Link>
</template>
