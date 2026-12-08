<script setup lang="ts">
import { formatMonName, type TradeMon } from '@/components/trade/tradeTypes';
import { onPokemonSpriteError, resolvePokemonSprite } from '@/lib/pokemonSprite';
import { Check } from 'lucide-vue-next';

defineProps<{
    mon: TradeMon;
    selected: boolean;
}>();

defineEmits<{ toggle: [id: number] }>();
</script>

<template>
    <button
        type="button"
        class="relative flex min-w-0 flex-col items-center rounded-lg border px-1 pt-1 pb-1.5 text-center transition-colors focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
        :class="
            selected
                ? 'border-primary bg-primary/10 ring-1 ring-primary/50'
                : 'border-border/70 bg-background/40 hover:border-primary/40 hover:bg-accent/40'
        "
        :aria-pressed="selected"
        :title="mon.cost !== undefined ? `${mon.name} · ${mon.cost} pts` : mon.name"
        @click="$emit('toggle', mon.id)"
    >
        <span v-if="selected" class="absolute top-1 right-1 flex size-4 items-center justify-center rounded-full bg-primary text-primary-foreground">
            <Check class="size-3" aria-hidden="true" />
        </span>
        <img
            :src="resolvePokemonSprite(mon)"
            alt=""
            class="size-11 object-contain sm:size-12"
            loading="lazy"
            @error="onPokemonSpriteError($event, mon.name)"
        />
        <span class="w-full truncate text-[11px] leading-tight capitalize">{{ formatMonName(mon.name) }}</span>
        <span v-if="mon.cost !== undefined" class="text-[10px] leading-tight text-muted-foreground tabular-nums">{{ mon.cost }} pts</span>
    </button>
</template>
