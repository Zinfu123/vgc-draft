<script setup lang="ts">
import type { DraftMon } from '@/components/match-prep/matchPrepTypes';
import { onPokemonSpriteError, resolvePokemonSprite } from '@/lib/pokemonSprite';
import { Check } from 'lucide-vue-next';

defineProps<{
    mon: DraftMon;
    selected: boolean;
    disabled?: boolean;
    size?: 'sm' | 'md';
}>();

defineEmits<{ toggle: [] }>();
</script>

<template>
    <button
        type="button"
        class="relative flex shrink-0 flex-col items-center rounded-lg border px-1 py-1 transition-colors outline-none focus-visible:ring-2 focus-visible:ring-ring disabled:cursor-not-allowed disabled:opacity-35"
        :class="[size === 'sm' ? 'w-14' : 'w-16', selected ? 'border-primary bg-primary/10' : 'border-transparent bg-muted/40 hover:border-border']"
        :disabled="disabled && !selected"
        :aria-pressed="selected"
        :title="mon.nickname_label ? `${mon.species_label} (${mon.nickname_label})` : mon.species_label"
        @click="$emit('toggle')"
    >
        <img
            :src="resolvePokemonSprite({ name: mon.species_label.toLowerCase(), sprite_url: mon.sprite_url })"
            :alt="mon.species_label"
            :class="size === 'sm' ? 'size-8' : 'size-9'"
            class="object-contain"
            loading="lazy"
            @error="onPokemonSpriteError($event, mon.species_label)"
        />
        <span class="w-full truncate text-center text-[10px] leading-tight">{{ mon.species_label }}</span>
        <Check v-if="selected" class="absolute top-0.5 right-0.5 size-3 text-primary" />
    </button>
</template>
