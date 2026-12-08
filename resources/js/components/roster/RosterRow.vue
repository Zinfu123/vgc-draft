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
        class="group flex flex-col gap-2 px-3 py-3 transition-colors outline-none hover:bg-accent/40 focus-visible:bg-accent/60 md:flex-row md:items-center md:gap-4 md:px-4"
        :class="[entry.isMine ? 'bg-primary/[0.06]' : '', isSearching && !entry.isMatch ? 'opacity-40' : '']"
    >
        <div class="flex min-w-0 items-center gap-3 md:w-72 md:shrink-0">
            <span class="w-6 shrink-0 text-right font-display text-sm font-semibold text-muted-foreground tabular-nums">{{ entry.rank }}</span>
            <TeamLogo :name="entry.team.name" :logo="entry.team.logo ?? entry.team.coach_discord_avatar_url" size-class="size-8" />
            <div class="min-w-0 flex-1">
                <p class="flex items-center gap-1.5 truncate text-sm font-semibold group-hover:text-primary">
                    <span class="truncate">{{ entry.team.name }}</span>
                    <span
                        v-if="entry.isMine"
                        class="shrink-0 rounded-full bg-primary px-1.5 py-px text-[9px] font-semibold text-primary-foreground uppercase"
                        >You</span
                    >
                </p>
                <p class="truncate text-xs text-muted-foreground">
                    {{ entry.team.coach }} · {{ entry.team.set_wins }}–{{ entry.team.set_losses }} · {{ entry.team.victory_points }} VP ·
                    {{ entry.team.points_spent }}<template v-if="draftPoints">/{{ draftPoints }}</template> pts
                </p>
            </div>
        </div>
        <ul class="-mx-1 flex min-w-0 flex-1 gap-0.5 overflow-x-auto px-1 pb-0.5 md:flex-wrap md:overflow-visible">
            <li
                v-for="mon in entry.team.pokemon"
                :key="mon.id"
                class="shrink-0 rounded-md"
                :class="isHighlighted(mon.id) ? 'bg-primary/15 ring-1 ring-primary/50' : ''"
                :title="`${mon.name} · ${mon.cost} pts`"
            >
                <img
                    :src="resolvePokemonSprite(mon)"
                    :alt="mon.name"
                    class="size-10 object-contain"
                    loading="lazy"
                    @error="onPokemonSpriteError($event, mon.name)"
                />
            </li>
            <li v-if="entry.team.pokemon.length === 0" class="text-xs text-muted-foreground">No Pokémon drafted yet</li>
        </ul>
    </Link>
</template>
