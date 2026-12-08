<script setup lang="ts">
import { bestHit, cellClass, type CoverageSlot, multLabel } from '@/components/coverage/coverageTypes';
import { onPokemonSpriteError, resolvePokemonSprite } from '@/lib/pokemonSprite';
import { computed } from 'vue';

/**
 * Attacker rows × defender columns, each cell the attacker's best multiplier
 * (from its picked moves, or its own types when none are picked).
 */
const props = defineProps<{
    attackers: CoverageSlot[];
    defenders: CoverageSlot[];
    /** True when the table is read from the defenders' side (their hits on you). */
    defending: boolean;
}>();

const grid = computed(() =>
    props.attackers.map((attacker) => ({
        attacker,
        hits: props.defenders.map((defender) => bestHit(attacker, defender)),
    })),
);

function sprite(slot: CoverageSlot): string {
    return resolvePokemonSprite({ name: slot.label.toLowerCase(), sprite_url: slot.spriteUrl });
}
</script>

<template>
    <div class="-mx-3 overflow-x-auto sm:mx-0">
        <table class="w-full min-w-[20rem] border-separate border-spacing-0 text-xs">
            <thead>
                <tr>
                    <th class="sticky left-0 z-10 bg-card px-2 py-1 text-left font-semibold text-muted-foreground">
                        {{ defending ? 'Their attacker' : 'Your attacker' }}
                    </th>
                    <th v-for="(d, i) in defenders" :key="i" class="px-0.5 py-1 font-medium" :title="d.label">
                        <img
                            :src="sprite(d)"
                            :alt="d.label"
                            class="mx-auto size-8 object-contain"
                            loading="lazy"
                            @error="onPokemonSpriteError($event, d.label)"
                        />
                        <span class="mx-auto hidden max-w-[4.5rem] truncate sm:block">{{ d.label }}</span>
                    </th>
                </tr>
            </thead>
            <tbody>
                <tr v-for="(row, ri) in grid" :key="ri">
                    <td class="sticky left-0 z-10 border-t border-border/50 bg-card px-2 py-1">
                        <span class="flex items-center gap-1.5">
                            <img
                                :src="sprite(row.attacker)"
                                :alt="row.attacker.label"
                                class="size-7 shrink-0 object-contain"
                                loading="lazy"
                                @error="onPokemonSpriteError($event, row.attacker.label)"
                            />
                            <span class="hidden max-w-[7rem] truncate font-medium sm:inline">{{ row.attacker.label }}</span>
                        </span>
                    </td>
                    <td v-for="(hit, ci) in row.hits" :key="ci" class="border-t border-border/50 p-0.5 text-center">
                        <span
                            class="inline-flex h-6 min-w-8 items-center justify-center rounded px-1 font-semibold tabular-nums"
                            :class="cellClass(hit.mult, defending)"
                            :title="hit.attack ? `${row.attacker.label}: ${hit.attack.label} → ${defenders[ci].label} (${multLabel(hit.mult)})` : ''"
                            >{{ hit.mult === 1 ? '·' : multLabel(hit.mult) }}</span
                        >
                    </td>
                </tr>
            </tbody>
        </table>
    </div>
</template>
