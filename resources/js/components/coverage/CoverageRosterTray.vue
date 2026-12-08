<script setup lang="ts">
import { displayName, type LoadedRoster, type RosterMon } from '@/components/coverage/coverageTypes';
import { onPokemonSpriteError, resolvePokemonSprite } from '@/lib/pokemonSprite';
import { Check } from 'lucide-vue-next';

defineProps<{
    roster: LoadedRoster;
    selectedDexIds: number[];
    full: boolean;
}>();

defineEmits<{ toggle: [mon: RosterMon] }>();
</script>

<template>
    <div class="space-y-1.5">
        <p class="text-xs text-muted-foreground">
            <span class="font-medium text-foreground">{{ roster.teamName }}</span> · tap to add or remove.
            <span v-if="full" class="text-amber-600 dark:text-amber-400">All six slots are full.</span>
        </p>
        <ul class="-mx-1 flex gap-1 overflow-x-auto px-1 pb-1 sm:flex-wrap sm:overflow-visible">
            <li v-for="mon in roster.mons" :key="(mon.pokedex_id ?? 0) + mon.name" class="shrink-0">
                <button
                    type="button"
                    class="relative flex w-16 flex-col items-center rounded-lg border px-1 py-1 transition-colors outline-none focus-visible:ring-2 focus-visible:ring-ring disabled:opacity-40"
                    :class="
                        mon.pokedex_id !== null && selectedDexIds.includes(mon.pokedex_id)
                            ? 'border-primary bg-primary/10'
                            : 'border-transparent bg-muted/40 hover:border-border'
                    "
                    :disabled="mon.pokedex_id === null || (full && !selectedDexIds.includes(mon.pokedex_id))"
                    :aria-pressed="mon.pokedex_id !== null && selectedDexIds.includes(mon.pokedex_id)"
                    :title="mon.cost !== undefined ? `${displayName(mon.name)} · ${mon.cost} pts` : displayName(mon.name)"
                    @click="$emit('toggle', mon)"
                >
                    <img
                        :src="resolvePokemonSprite(mon)"
                        :alt="mon.name"
                        class="size-9 object-contain"
                        loading="lazy"
                        @error="onPokemonSpriteError($event, mon.name)"
                    />
                    <span class="w-full truncate text-center text-[10px] leading-tight">{{ displayName(mon.name) }}</span>
                    <Check
                        v-if="mon.pokedex_id !== null && selectedDexIds.includes(mon.pokedex_id)"
                        class="absolute top-0.5 right-0.5 size-3 text-primary"
                    />
                </button>
            </li>
        </ul>
    </div>
</template>
