<script setup lang="ts">
import { formatMonName, type TradeMon } from '@/components/trade/tradeTypes';
import { onPokemonSpriteError, resolvePokemonSprite } from '@/lib/pokemonSprite';

withDefaults(
    defineProps<{
        mons: TradeMon[];
        /** Draft points that go along with the Pokémon, shown as an extra chip. */
        points?: number;
        /** Word shown before the points, e.g. "paid" in free agency history. */
        pointsVerb?: string;
        emptyLabel?: string;
    }>(),
    { points: 0, pointsVerb: '', emptyLabel: 'Nothing' },
);
</script>

<template>
    <ul class="flex flex-wrap items-center gap-1.5">
        <li v-for="mon in mons" :key="mon.id" class="flex items-center gap-1 rounded-full bg-muted/60 py-0.5 pr-2.5 pl-0.5 text-xs">
            <img
                :src="resolvePokemonSprite(mon)"
                alt=""
                class="size-7 object-contain"
                loading="lazy"
                @error="onPokemonSpriteError($event, mon.name)"
            />
            <span class="capitalize">{{ formatMonName(mon.name) }}</span>
        </li>
        <li v-if="points > 0" class="rounded-full bg-amber-500/15 px-2.5 py-1 text-xs font-medium text-amber-700 dark:text-amber-300">
            {{ pointsVerb ? `${pointsVerb} ` : '' }}{{ points }} draft pts
        </li>
        <li v-if="mons.length === 0 && points <= 0" class="text-xs text-muted-foreground">{{ emptyLabel }}</li>
    </ul>
</template>
