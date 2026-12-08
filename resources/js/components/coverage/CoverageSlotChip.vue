<script setup lang="ts">
import type { CoverageSlot } from '@/components/coverage/coverageTypes';
import TypeChip from '@/components/coverage/TypeChip.vue';
import { onPokemonSpriteError, resolvePokemonSprite } from '@/lib/pokemonSprite';
import { Plus } from 'lucide-vue-next';

defineProps<{
    entry: CoverageSlot;
    index: number;
    active: boolean;
    emptyLabel: string;
}>();

defineEmits<{ select: [] }>();
</script>

<template>
    <button
        type="button"
        class="relative flex h-[5.5rem] w-full min-w-0 flex-col items-center justify-center gap-0.5 rounded-xl border px-1 transition-colors outline-none focus-visible:ring-2 focus-visible:ring-ring"
        :class="
            active
                ? 'border-primary bg-primary/10 ring-1 ring-primary'
                : entry.pokedexId
                  ? 'border-border bg-card hover:border-primary/50'
                  : 'border-dashed border-muted-foreground/30 hover:border-muted-foreground/60'
        "
        :aria-pressed="active"
        @click="$emit('select')"
    >
        <template v-if="entry.pokedexId">
            <img
                :src="resolvePokemonSprite({ name: entry.label.toLowerCase(), sprite_url: entry.spriteUrl })"
                :alt="entry.label"
                class="size-10 object-contain"
                loading="lazy"
                @error="onPokemonSpriteError($event, entry.label)"
            />
            <span class="w-full truncate text-center text-[11px] leading-tight font-medium">{{ entry.label }}</span>
            <span class="flex gap-0.5">
                <TypeChip v-if="entry.teraType" :type="entry.teraType">Tera {{ entry.teraType }}</TypeChip>
                <template v-else>
                    <TypeChip v-if="entry.type1" :type="entry.type1" />
                    <TypeChip v-if="entry.type2" :type="entry.type2" />
                </template>
            </span>
            <span
                v-if="entry.moveIds.some((m) => m !== null)"
                class="absolute top-1 right-1 rounded-full bg-muted px-1 text-[9px] font-semibold text-muted-foreground tabular-nums"
                :title="`${entry.moveIds.filter((m) => m !== null).length} moves picked`"
                >{{ entry.moveIds.filter((m) => m !== null).length }}</span
            >
        </template>
        <template v-else>
            <Plus class="size-5 text-muted-foreground" />
            <span class="text-[11px] text-muted-foreground">{{ emptyLabel }} {{ index + 1 }}</span>
        </template>
    </button>
</template>
