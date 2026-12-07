<script setup lang="ts">
import { onPokemonSpriteError, pokemonSpriteUrl } from '@/lib/pokemonSprite';
import { computed } from 'vue';

interface Pokemon {
    name: string;
    sprite_url: string;
    type1: string;
    type2: string;
    cost: number;
}

interface props {
    pokemon: Pokemon;
    cost?: number;
}

const props = defineProps<props>();

const primaryType = computed(() => props.pokemon.type1?.toLowerCase() ?? 'normal');

const secondaryType = computed(() => {
    const type2 = props.pokemon.type2?.toLowerCase();

    return type2 && type2 !== '-' ? type2 : null;
});

const types = computed(() => (secondaryType.value ? [primaryType.value, secondaryType.value] : [primaryType.value]));

const displayCost = computed(() => props.pokemon.cost ?? props.cost);

/**
 * Card surface: the card colour with a wash of the Pokémon's type colours,
 * so dual types read at a glance without a full-bleed fill.
 */
const surfaceStyle = computed(() => {
    const first = `var(--${primaryType.value}type)`;
    const second = secondaryType.value ? `var(--${secondaryType.value}type)` : first;

    return {
        backgroundImage: [
            `radial-gradient(circle at 50% 58%, color-mix(in oklch, ${first} 45%, transparent) 0%, transparent 62%)`,
            `linear-gradient(135deg, color-mix(in oklch, ${first} 30%, var(--card)) 0%, var(--card) 55%, color-mix(in oklch, ${second} 30%, var(--card)) 100%)`,
        ].join(', '),
    };
});

const accentStyle = computed(() => {
    const first = `var(--${primaryType.value}type)`;
    const second = secondaryType.value ? `var(--${secondaryType.value}type)` : first;

    return { backgroundImage: `linear-gradient(90deg, ${first} 0%, ${first} 50%, ${second} 50%, ${second} 100%)` };
});
</script>

<template>
    <div
        class="group/pokemon @container relative flex aspect-square w-full flex-col overflow-hidden rounded-xl border border-border/80 bg-card text-card-foreground shadow-sm transition-shadow hover:shadow-md"
        :style="surfaceStyle"
    >
        <div class="h-1 w-full shrink-0" :style="accentStyle" aria-hidden="true" />

        <div class="flex items-start justify-between gap-1 px-2 pt-1.5 @[9rem]:px-3 @[9rem]:pt-2 @[13rem]:px-4 @[13rem]:pt-3">
            <p class="min-w-0 truncate text-[11px] leading-tight font-semibold capitalize @[9rem]:text-sm @[13rem]:text-base">
                {{ props.pokemon.name }}
            </p>
            <span
                v-if="displayCost !== undefined && displayCost !== null"
                class="shrink-0 rounded-full bg-primary px-1.5 py-px text-[10px] leading-tight font-bold text-primary-foreground tabular-nums @[9rem]:px-2 @[9rem]:text-xs @[13rem]:text-sm"
                :title="`Cost ${displayCost}`"
            >
                {{ displayCost }}
            </span>
        </div>

        <div class="flex min-h-0 flex-1 items-center justify-center px-2">
            <img
                :src="pokemonSpriteUrl(props.pokemon.name)"
                :alt="props.pokemon.name"
                class="max-h-full w-[78%] object-contain drop-shadow-[0_4px_6px_rgb(0_0_0/0.35)] transition-transform duration-200 group-hover/pokemon:scale-105"
                loading="lazy"
                @error="onPokemonSpriteError($event, props.pokemon.name)"
            />
        </div>

        <div class="flex flex-wrap justify-center gap-1 px-1.5 pb-1.5 @[9rem]:pb-2 @[13rem]:pb-3">
            <span
                v-for="type in types"
                :key="type"
                class="rounded-full px-1.5 py-px text-[9px] leading-tight font-semibold tracking-wide text-white uppercase shadow-sm [text-shadow:0_1px_1px_rgb(0_0_0/0.5)] @[9rem]:px-2 @[9rem]:text-[10px] @[13rem]:px-2.5 @[13rem]:text-xs"
                :style="{ backgroundColor: `var(--${type}type)` }"
            >
                {{ type }}
            </span>
        </div>
    </div>
</template>
