<script setup lang="ts">
import type { LatestDraftAction } from '@/components/draft/draftRoomTypes';
import PokemonCard from '@/components/pokemon/PokemonCard.vue';
import { onPokemonSpriteError, pokemonSpriteUrl } from '@/lib/pokemonSprite';
import { SkipForward } from 'lucide-vue-next';

const props = defineProps<{
    action: LatestDraftAction | null;
}>();
</script>

<template>
    <div class="overflow-hidden rounded-xl border border-gray-200 bg-white shadow-sm dark:border-white/10 dark:bg-gray-800/50">
        <div class="border-b border-gray-100 px-5 py-3 dark:border-white/10">
            <h2 class="text-xs font-semibold tracking-wider text-gray-500 uppercase dark:text-gray-400">Last Action</h2>
        </div>
        <div v-if="props.action" class="flex items-center gap-4 px-5 py-4">
            <img
                v-if="props.action.data.team?.logo"
                :src="props.action.data.team.logo"
                class="size-12 rounded-full bg-gray-200 object-cover dark:bg-gray-700"
                alt=""
            />
            <div class="min-w-0 flex-1">
                <p class="truncate text-sm font-medium text-gray-900 dark:text-white">{{ props.action.data.team?.name }}</p>
                <template v-if="props.action.kind === 'ban_skip'">
                    <p class="text-xs text-gray-500 dark:text-gray-400">was skipped</p>
                    <p class="font-semibold text-amber-600 dark:text-amber-400">Round {{ props.action.data.round_number }} ban</p>
                </template>
                <template v-else-if="props.action.kind === 'ban'">
                    <p class="text-xs text-gray-500 dark:text-gray-400">banned</p>
                    <p class="font-semibold text-red-600 capitalize dark:text-red-400">{{ props.action.data.pokedex?.name }}</p>
                </template>
                <template v-else-if="props.action.kind === 'draft_skip'">
                    <p class="text-xs text-gray-500 dark:text-gray-400">was skipped</p>
                    <p class="font-semibold text-amber-600 dark:text-amber-400">
                        Round {{ props.action.data.round_number }}, pick {{ props.action.data.pick_number }}
                    </p>
                </template>
                <template v-else>
                    <p class="text-xs text-gray-500 dark:text-gray-400">picked</p>
                    <p class="font-semibold text-blue-600 capitalize dark:text-blue-400">
                        {{ props.action.data.league_pokemon.pokemon.name }}
                    </p>
                </template>
            </div>
            <div
                v-if="props.action.kind === 'ban_skip' || props.action.kind === 'draft_skip'"
                class="flex size-16 items-center justify-center rounded-lg bg-amber-50 text-amber-600 dark:bg-amber-900/30 dark:text-amber-400"
            >
                <SkipForward class="size-8" />
            </div>
            <template v-else-if="props.action.kind === 'ban'">
                <img
                    v-if="props.action.data.pokedex"
                    :src="pokemonSpriteUrl(props.action.data.pokedex.name)"
                    :alt="props.action.data.pokedex.name"
                    class="size-16 rounded-lg bg-gray-100 object-contain dark:bg-gray-700"
                    @error="onPokemonSpriteError($event, props.action.data.pokedex.name)"
                />
            </template>
            <div v-else class="w-40 shrink-0">
                <PokemonCard
                    :pokemon="{
                        ...props.action.data.league_pokemon.pokemon,
                        cost: props.action.data.league_pokemon.cost,
                    }"
                />
            </div>
        </div>
        <div v-else class="flex items-center justify-center px-5 py-8 text-sm text-gray-400 dark:text-gray-500">No actions yet</div>
    </div>
</template>
