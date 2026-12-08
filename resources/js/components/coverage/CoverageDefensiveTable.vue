<script setup lang="ts">
import { cellClass, cellKind, type CoverageSlot, multLabel } from '@/components/coverage/coverageTypes';
import TypeChip from '@/components/coverage/TypeChip.vue';
import { onPokemonSpriteError, resolvePokemonSprite } from '@/lib/pokemonSprite';
import { multiplier } from '@/lib/typeEffectiveness';
import { computed } from 'vue';

const props = defineProps<{
    team: CoverageSlot[];
    typeOptions: string[];
}>();

const rows = computed(() =>
    props.typeOptions.map((attack) => {
        const mults = props.team.map((slot) => multiplier(attack, slot.type1, slot.type2 || null, slot.teraType || null));
        const kinds = mults.map(cellKind);

        return {
            attack,
            mults,
            weak: kinds.filter((k) => k === 'weak2' || k === 'weak4').length,
            resist: kinds.filter((k) => k === 'resistHalf' || k === 'resistQuarter' || k === 'immune').length,
        };
    }),
);

function weakClass(weak: number, resist: number): string {
    if (weak >= 3 || (weak >= 2 && resist === 0)) {
        return 'bg-red-600 text-white dark:bg-red-500';
    }
    if (weak > resist) {
        return 'bg-red-500/15 text-red-700 dark:text-red-300';
    }

    return 'text-muted-foreground';
}
</script>

<template>
    <div class="-mx-3 overflow-x-auto sm:mx-0">
        <table class="w-full min-w-[22rem] border-separate border-spacing-0 text-xs">
            <thead>
                <tr>
                    <th class="sticky left-0 z-10 bg-card px-2 py-1 text-left font-semibold text-muted-foreground">Attack</th>
                    <th v-for="(slot, i) in team" :key="i" class="px-0.5 py-1 font-medium" :title="slot.label">
                        <img
                            :src="resolvePokemonSprite({ name: slot.label.toLowerCase(), sprite_url: slot.spriteUrl })"
                            :alt="slot.label"
                            class="mx-auto size-8 object-contain"
                            loading="lazy"
                            @error="onPokemonSpriteError($event, slot.label)"
                        />
                        <span class="mx-auto hidden max-w-[4.5rem] truncate sm:block">{{ slot.label }}</span>
                    </th>
                    <th class="px-1 py-1 text-center font-semibold text-muted-foreground">Weak</th>
                    <th class="px-1 py-1 text-center font-semibold text-muted-foreground">Resist</th>
                </tr>
            </thead>
            <tbody>
                <tr v-for="row in rows" :key="row.attack">
                    <td class="sticky left-0 z-10 border-t border-border/50 bg-card px-2 py-1">
                        <TypeChip :type="row.attack" size="sm" class="w-[4.5rem] justify-center" />
                    </td>
                    <td v-for="(mult, i) in row.mults" :key="i" class="border-t border-border/50 p-0.5 text-center">
                        <span
                            class="inline-flex h-6 min-w-8 items-center justify-center rounded px-1 font-semibold tabular-nums"
                            :class="cellClass(mult, true)"
                            >{{ mult === 1 ? '·' : multLabel(mult) }}</span
                        >
                    </td>
                    <td class="border-t border-border/50 p-0.5 text-center">
                        <span
                            v-if="row.weak"
                            class="inline-flex h-6 min-w-7 items-center justify-center rounded font-bold tabular-nums"
                            :class="weakClass(row.weak, row.resist)"
                            >{{ row.weak }}</span
                        >
                    </td>
                    <td class="border-t border-border/50 p-0.5 text-center font-semibold text-emerald-700 tabular-nums dark:text-emerald-300">
                        {{ row.resist || '' }}
                    </td>
                </tr>
            </tbody>
        </table>
    </div>
</template>
