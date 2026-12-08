<script setup lang="ts">
import { bestHit, cellKind, type CoverageSlot } from '@/components/coverage/coverageTypes';
import TypeChip from '@/components/coverage/TypeChip.vue';
import { onPokemonSpriteError, resolvePokemonSprite } from '@/lib/pokemonSprite';
import { multiplier } from '@/lib/typeEffectiveness';
import { computed } from 'vue';

const props = defineProps<{
    team: CoverageSlot[];
    opponents: CoverageSlot[];
    typeOptions: string[];
}>();

const typeTally = computed(() =>
    props.typeOptions.map((attack) => {
        const kinds = props.team.map((s) => cellKind(multiplier(attack, s.type1, s.type2 || null, s.teraType || null)));

        return {
            attack,
            weak: kinds.filter((k) => k === 'weak2' || k === 'weak4').length,
            resist: kinds.filter((k) => k === 'resistHalf' || k === 'resistQuarter' || k === 'immune').length,
        };
    }),
);

const weakSpots = computed(() =>
    typeTally.value.filter((t) => t.weak >= 2 && t.weak > t.resist).sort((a, b) => b.weak - b.resist - (a.weak - a.resist)),
);

const unresisted = computed(() => (props.team.length >= 3 ? typeTally.value.filter((t) => t.resist === 0).map((t) => t.attack) : []));

const walls = computed(() => props.opponents.filter((opp) => props.team.every((mine) => bestHit(mine, opp).mult <= 1)));

const threats = computed(() =>
    props.opponents
        .map((opp) => ({ opp, count: props.team.filter((mine) => bestHit(opp, mine).mult > 1).length }))
        .filter((t) => t.count >= Math.max(2, Math.ceil(props.team.length / 2)))
        .sort((a, b) => b.count - a.count),
);

function sprite(slot: CoverageSlot): string {
    return resolvePokemonSprite({ name: slot.label.toLowerCase(), sprite_url: slot.spriteUrl });
}
</script>

<template>
    <div class="grid gap-3 sm:grid-cols-2">
        <section class="rounded-xl border bg-card p-3">
            <h3 class="text-xs font-semibold tracking-wide text-muted-foreground uppercase">Your weak spots</h3>
            <p v-if="weakSpots.length === 0" class="mt-2 text-sm text-emerald-700 dark:text-emerald-300">
                No attacking type hits two or more of your team without being resisted more often.
            </p>
            <ul v-else class="mt-2 flex flex-wrap gap-1.5">
                <li
                    v-for="t in weakSpots"
                    :key="t.attack"
                    class="flex items-center gap-1 rounded-full border bg-background py-0.5 pr-2 pl-0.5 text-xs"
                >
                    <TypeChip :type="t.attack" size="sm" class="rounded-full" />
                    <span class="font-semibold text-red-700 tabular-nums dark:text-red-300">{{ t.weak }} weak</span>
                    <span class="text-muted-foreground tabular-nums">· {{ t.resist }} resist</span>
                </li>
            </ul>
            <p v-if="unresisted.length" class="mt-2 flex flex-wrap items-center gap-1 text-xs text-muted-foreground">
                Nobody resists:
                <TypeChip v-for="t in unresisted" :key="t" :type="t" />
            </p>
        </section>

        <section class="rounded-xl border bg-card p-3">
            <h3 class="text-xs font-semibold tracking-wide text-muted-foreground uppercase">Against the opponent</h3>
            <p v-if="opponents.length === 0" class="mt-2 text-sm text-muted-foreground">
                Add the opponent's Pokémon to see who walls you and who threatens you.
            </p>
            <template v-else>
                <div class="mt-2 space-y-1">
                    <p class="text-xs text-muted-foreground">Nothing on your team hits these super effectively:</p>
                    <p v-if="walls.length === 0" class="text-sm text-emerald-700 dark:text-emerald-300">
                        You can hit every one of them super effectively.
                    </p>
                    <ul v-else class="flex flex-wrap gap-1">
                        <li
                            v-for="(w, i) in walls"
                            :key="i"
                            class="flex items-center gap-1 rounded-full border bg-background py-0.5 pr-2 pl-0.5 text-xs"
                        >
                            <img :src="sprite(w)" :alt="w.label" class="size-6 object-contain" @error="onPokemonSpriteError($event, w.label)" />
                            {{ w.label }}
                        </li>
                    </ul>
                </div>
                <div v-if="threats.length" class="mt-3 space-y-1">
                    <p class="text-xs text-muted-foreground">These hit most of your team super effectively:</p>
                    <ul class="flex flex-wrap gap-1">
                        <li
                            v-for="t in threats"
                            :key="t.opp.label"
                            class="flex items-center gap-1 rounded-full border bg-background py-0.5 pr-2 pl-0.5 text-xs"
                        >
                            <img
                                :src="sprite(t.opp)"
                                :alt="t.opp.label"
                                class="size-6 object-contain"
                                @error="onPokemonSpriteError($event, t.opp.label)"
                            />
                            {{ t.opp.label }}
                            <span class="font-semibold text-red-700 tabular-nums dark:text-red-300">{{ t.count }}/{{ team.length }}</span>
                        </li>
                    </ul>
                </div>
            </template>
        </section>
    </div>
</template>
