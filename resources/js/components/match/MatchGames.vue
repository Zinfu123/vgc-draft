<script setup lang="ts">
import { onPokemonSpriteError, pokemonSpriteUrl } from '@/lib/pokemonSprite';
import { ExternalLink } from 'lucide-vue-next';

export interface GamePokemon {
    id: number;
    name: string;
    knockouts: number;
    fainted: boolean;
}

export interface MatchGame {
    game_number: number;
    winner_team_id: number | null;
    team1: GamePokemon[];
    team2: GamePokemon[];
}

const props = defineProps<{
    games: MatchGame[];
    team1: { id: number; name: string };
    team2: { id: number; name: string };
    /** Replay URL per game number. */
    replayUrls: Record<number, string>;
}>();

const sides = ['team1', 'team2'] as const;
</script>

<template>
    <section class="rounded-xl border border-border bg-card p-4 sm:p-6">
        <h2 class="font-semibold">Games</h2>
        <p class="mb-4 text-sm text-muted-foreground">Pokémon that took the field in each game, read from the replays. Faded ones fainted.</p>
        <div class="grid grid-cols-1 gap-4 lg:grid-cols-3">
            <article v-for="game in props.games" :key="game.game_number" class="overflow-hidden rounded-lg border border-border">
                <header class="flex items-center justify-between gap-2 border-b border-border bg-muted/40 px-3 py-2">
                    <p class="text-sm font-semibold">Game {{ game.game_number }}</p>
                    <a
                        v-if="props.replayUrls[game.game_number]"
                        :href="props.replayUrls[game.game_number]"
                        target="_blank"
                        rel="noopener noreferrer"
                        class="inline-flex items-center gap-1 text-xs text-primary hover:underline"
                    >
                        Replay <ExternalLink class="size-3" />
                    </a>
                </header>
                <div class="divide-y divide-border">
                    <div v-for="side in sides" :key="side" class="px-3 py-2.5">
                        <div class="mb-2 flex items-center justify-between gap-2">
                            <p class="truncate text-sm font-medium">{{ props[side].name }}</p>
                            <span
                                v-if="game.winner_team_id === props[side].id"
                                class="shrink-0 rounded-full bg-green-100 px-2 py-0.5 text-[11px] font-semibold text-green-800 dark:bg-green-900/50 dark:text-green-300"
                            >
                                Won
                            </span>
                        </div>
                        <ul class="grid grid-cols-4 gap-1.5">
                            <li
                                v-for="mon in game[side]"
                                :key="`${side}-${mon.id}`"
                                class="relative flex flex-col items-center rounded-md bg-muted/40 p-1"
                                :title="`${mon.name}${mon.knockouts ? ` · ${mon.knockouts} KO` : ''}${mon.fainted ? ' · fainted' : ''}`"
                            >
                                <img
                                    :src="pokemonSpriteUrl(mon.name)"
                                    :alt="mon.name"
                                    class="size-12 object-contain"
                                    :class="{ 'opacity-35 grayscale': mon.fainted }"
                                    loading="lazy"
                                    @error="onPokemonSpriteError($event, mon.name)"
                                />
                                <span class="w-full truncate text-center text-[10px] capitalize" :class="mon.fainted ? 'text-muted-foreground' : ''">
                                    {{ mon.name }}
                                </span>
                                <span
                                    v-if="mon.knockouts > 0"
                                    class="absolute top-0.5 right-0.5 rounded bg-primary px-1 text-[10px] leading-4 font-bold text-primary-foreground"
                                >
                                    {{ mon.knockouts }} KO
                                </span>
                            </li>
                        </ul>
                    </div>
                </div>
            </article>
        </div>
    </section>
</template>
