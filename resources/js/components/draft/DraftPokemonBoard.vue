<script setup lang="ts">
import type { DraftBoardPokemon } from '@/components/draft/draftRoomTypes';
import PokemonCard from '@/components/pokemon/PokemonCard.vue';
import { Ban, CheckCircle, ShieldBan, Swords } from 'lucide-vue-next';
import { computed } from 'vue';

const props = defineProps<{
    /** Pokémon already filtered by the board filter. */
    pokemon: DraftBoardPokemon[];
    isPreDraft: boolean;
    isBanPhase: boolean;
    isMyTurn: boolean;
    minCostToBan: number;
    currentActorName: string;
    borderClass: string;
    /** Phone layout: "tap" wording, fixed columns, press feedback instead of hover. */
    touch: boolean;
    isOpenable: (pokemon: DraftBoardPokemon) => boolean;
    isWishlistStolen: (pokemon: DraftBoardPokemon) => boolean;
}>();

const emit = defineEmits<{
    select: [pokemon: DraftBoardPokemon];
}>();

const costHeaders = computed(() => [...new Set(props.pokemon.map((p) => p.cost))].sort((a, b) => b - a));

const pokemonByCost = computed(() => {
    const groups = new Map<number, DraftBoardPokemon[]>();
    for (const pokemon of props.pokemon) {
        const group = groups.get(pokemon.cost);
        if (group) {
            group.push(pokemon);
        } else {
            groups.set(pokemon.cost, [pokemon]);
        }
    }

    return groups;
});

const verb = computed(() => (props.touch ? 'tap' : 'click'));
</script>

<template>
    <div class="overflow-hidden rounded-xl border-2 shadow-sm" :class="props.borderClass">
        <div v-if="props.isPreDraft" class="bg-muted/40 px-5 py-3 dark:bg-muted/20">
            <h2 class="text-sm font-semibold text-gray-900 dark:text-white">Draft has not started yet</h2>
            <p class="mt-1 text-sm text-gray-600 dark:text-gray-400">
                {{ props.touch ? 'Tap' : 'Click' }} an available Pokémon to manage your wishlist. When the draft begins, you can draft here on your
                turn.
            </p>
        </div>
        <div
            v-else-if="props.isMyTurn"
            class="px-5 py-3"
            :class="props.isBanPhase ? 'bg-orange-50 dark:bg-orange-900/20' : 'bg-blue-50 dark:bg-blue-900/20'"
        >
            <h2
                class="flex items-center gap-2 font-semibold"
                :class="props.isBanPhase ? 'text-orange-800 dark:text-orange-300' : 'text-blue-800 dark:text-blue-300'"
            >
                <ShieldBan v-if="props.isBanPhase" class="size-5" />
                <Swords v-else class="size-5" />
                <span v-if="props.isBanPhase">Your turn to ban &mdash; {{ verb }} a Pokémon (min cost: {{ props.minCostToBan }})</span>
                <span v-else>Your turn to pick &mdash; {{ verb }} a Pokémon to draft it</span>
            </h2>
        </div>
        <div v-else class="px-5 py-3" :class="props.isBanPhase ? 'bg-orange-50 dark:bg-orange-900/20' : 'bg-blue-50 dark:bg-blue-900/20'">
            <p class="text-sm" :class="props.isBanPhase ? 'text-orange-700 dark:text-orange-400' : 'text-blue-700 dark:text-blue-400'">
                Waiting for
                <span class="font-semibold">{{ props.currentActorName }}</span>
                to {{ props.isBanPhase ? 'ban' : 'pick' }}...
            </p>
        </div>
        <div class="bg-white p-4 dark:bg-gray-900/20">
            <div v-if="props.pokemon.length === 0" class="py-10 text-center text-sm text-gray-400 dark:text-gray-500">
                No Pokémon match your filters.
            </div>
            <div v-else class="flex flex-col gap-6">
                <div v-for="costHeader in costHeaders" :key="costHeader" class="flex flex-col gap-3">
                    <div
                        class="sticky top-0 z-10 rounded-md border border-gray-200 bg-gray-100 px-4 py-2 text-sm font-semibold text-gray-700 dark:border-white/10 dark:bg-gray-800 dark:text-gray-300"
                    >
                        Cost: {{ costHeader }}
                        <span
                            v-if="props.isBanPhase && costHeader < props.minCostToBan"
                            class="ml-2 text-xs font-normal text-orange-500 dark:text-orange-400"
                            >(not eligible to ban)</span
                        >
                    </div>
                    <div
                        class="grid grid-cols-2 gap-3"
                        :class="props.touch ? 'sm:grid-cols-3' : 'sm:grid-cols-[repeat(auto-fill,minmax(10.5rem,1fr))] sm:gap-4'"
                    >
                        <div
                            v-for="pokemon in pokemonByCost.get(costHeader) ?? []"
                            :key="pokemon.id"
                            class="relative overflow-hidden rounded-lg"
                            :class="
                                props.isOpenable(pokemon)
                                    ? props.touch
                                        ? 'cursor-pointer transition-all active:scale-[0.98] sm:hover:scale-105 sm:hover:shadow-md'
                                        : 'cursor-pointer transition-all hover:scale-105 hover:shadow-md'
                                    : 'cursor-default'
                            "
                            @click="emit('select', pokemon)"
                        >
                            <PokemonCard :pokemon="pokemon" />
                            <div
                                v-if="pokemon.banned"
                                class="absolute inset-0 flex flex-col items-center justify-center gap-1 rounded-lg bg-red-900/75"
                            >
                                <Ban class="size-7 text-white" />
                                <span class="text-xs font-bold tracking-wide text-white uppercase">Banned</span>
                            </div>
                            <div
                                v-else-if="pokemon.is_drafted"
                                class="absolute inset-0 flex flex-col items-center justify-center gap-1 rounded-lg px-1"
                                :class="props.isWishlistStolen(pokemon) ? 'bg-red-950/70' : 'bg-gray-900/60'"
                            >
                                <CheckCircle class="size-7" :class="props.isWishlistStolen(pokemon) ? 'text-red-400' : 'text-green-400'" />
                                <span class="text-center text-xs leading-tight font-bold tracking-wide text-white uppercase">
                                    Drafted By<br />{{ pokemon.drafted_by_team_name ?? '' }}
                                </span>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</template>
