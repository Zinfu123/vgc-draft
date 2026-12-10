<script setup lang="ts">
import type { DraftMon } from '@/components/match-prep/matchPrepTypes';
import { onPokemonSpriteError, resolvePokemonSprite } from '@/lib/pokemonSprite';
import { boosted, speedLine, tailwind, type SpeedStatSystem } from '@/lib/speedTiers';
import { computed, ref } from 'vue';

const props = defineProps<{
    myRoster: DraftMon[];
    theirRoster: DraftMon[];
    system: SpeedStatSystem;
    /** When set, "Your bring 6" can narrow your side to these. */
    bringIds?: number[];
}>();

const trickRoom = ref(false);
const onlyBring = ref(false);

/** With no opponent roster (e.g. the draft planner) there is one side, so no side colours. */
const singleSide = computed(() => props.theirRoster.length === 0);

const canFilterBring = computed(() => (props.bringIds?.length ?? 0) > 0);

interface Row {
    key: string;
    mon: DraftMon;
    mine: boolean;
    base: number;
    fast: number;
    neutral: number;
    min: number;
}

const rows = computed<Row[]>(() => {
    const mine =
        onlyBring.value && canFilterBring.value ? props.myRoster.filter((m) => props.bringIds!.includes(m.league_pokemon_id)) : props.myRoster;
    const list: Row[] = [];
    for (const [side, roster] of [
        [true, mine],
        [false, props.theirRoster],
    ] as const) {
        for (const mon of roster) {
            if (mon.base_speed === null || mon.base_speed === undefined) {
                continue;
            }
            const line = speedLine(mon.base_speed, props.system);
            list.push({ key: `${side ? 'm' : 't'}-${mon.league_pokemon_id}`, mon, mine: side, base: mon.base_speed, ...line });
        }
    }

    return trickRoom.value ? list.sort((a, b) => a.min - b.min || a.base - b.base) : list.sort((a, b) => b.fast - a.fast || b.base - a.base);
});

const missing = computed(() => [...props.myRoster, ...props.theirRoster].filter((m) => m.base_speed === null || m.base_speed === undefined).length);

const investLabel = computed(() => (props.system === 'sp' ? '32 SP' : '252 EVs'));
</script>

<template>
    <section class="rounded-xl border bg-card p-3 sm:p-4" aria-labelledby="speed-tiers-heading">
        <div class="flex flex-wrap items-center justify-between gap-2">
            <h3 id="speed-tiers-heading" class="text-sm font-semibold">Speed tiers</h3>
            <div class="flex flex-wrap items-center gap-2">
                <label v-if="canFilterBring" class="flex items-center gap-1.5 text-xs text-muted-foreground">
                    <input v-model="onlyBring" type="checkbox" class="size-3.5 accent-primary" />
                    Only my bring 6
                </label>
                <div role="tablist" aria-label="Speed order" class="inline-flex rounded-lg bg-muted p-0.5">
                    <button
                        v-for="opt in [
                            { value: false, label: 'Normal' },
                            { value: true, label: 'Trick Room' },
                        ]"
                        :key="opt.label"
                        type="button"
                        role="tab"
                        :aria-selected="trickRoom === opt.value"
                        class="rounded-md px-2.5 py-1 text-xs font-medium transition-colors"
                        :class="trickRoom === opt.value ? 'bg-background text-foreground shadow-sm' : 'text-muted-foreground hover:text-foreground'"
                        @click="trickRoom = opt.value"
                    >
                        {{ opt.label }}
                    </button>
                </div>
            </div>
        </div>
        <p class="mt-1 text-xs text-muted-foreground">
            Level 50.
            <template v-if="trickRoom">Sorted slowest first by minimum Speed (no investment, −Speed nature).</template>
            <template v-else>Max is {{ investLabel }} with a +Speed nature; Scarf/+1 and Tailwind use that number.</template>
        </p>

        <p v-if="rows.length === 0" class="mt-3 text-sm text-muted-foreground">No Speed data for these rosters yet.</p>
        <div v-else class="-mx-3 mt-2 overflow-x-auto sm:mx-0">
            <table class="w-full min-w-[30rem] text-sm tabular-nums">
                <thead class="text-xs text-muted-foreground">
                    <tr class="border-b">
                        <th scope="col" class="py-1.5 pr-2 pl-3 text-left font-medium sm:pl-0">Pokémon</th>
                        <th scope="col" class="px-1.5 text-right font-medium">Base</th>
                        <template v-if="trickRoom">
                            <th scope="col" class="px-1.5 text-right font-medium" title="No investment, −Speed nature">Min</th>
                            <th scope="col" class="px-1.5 text-right font-medium" title="Max investment, neutral nature">Neutral</th>
                        </template>
                        <template v-else>
                            <th scope="col" class="px-1.5 text-right font-medium" :title="`${investLabel}, +Speed nature`">Max</th>
                            <th scope="col" class="px-1.5 text-right font-medium" :title="`${investLabel}, neutral nature`">Neutral</th>
                            <th scope="col" class="px-1.5 text-right font-medium" title="Choice Scarf or +1 Speed">Scarf/+1</th>
                            <th scope="col" class="pr-3 pl-1.5 text-right font-medium sm:pr-0" title="Under Tailwind">Tailwind</th>
                        </template>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="row in rows" :key="row.key" class="border-b last:border-0" :class="row.mine && !singleSide ? 'bg-primary/5' : ''">
                        <td class="py-1 pr-2 pl-3 sm:pl-0">
                            <div class="flex min-w-0 items-center gap-1.5">
                                <span
                                    v-if="!singleSide"
                                    class="h-6 w-1 shrink-0 rounded-full"
                                    :class="row.mine ? 'bg-primary' : 'bg-red-500/70'"
                                    :aria-label="row.mine ? 'Yours' : 'Theirs'"
                                />
                                <img
                                    :src="resolvePokemonSprite({ name: row.mon.species_label.toLowerCase(), sprite_url: row.mon.sprite_url })"
                                    :alt="row.mon.species_label"
                                    class="size-7 shrink-0 object-contain"
                                    loading="lazy"
                                    @error="onPokemonSpriteError($event, row.mon.species_label)"
                                />
                                <span class="truncate text-xs font-medium">{{ row.mon.species_label }}</span>
                            </div>
                        </td>
                        <td class="px-1.5 text-right text-muted-foreground">{{ row.base }}</td>
                        <template v-if="trickRoom">
                            <td class="px-1.5 text-right font-semibold">{{ row.min }}</td>
                            <td class="px-1.5 text-right">{{ row.neutral }}</td>
                        </template>
                        <template v-else>
                            <td class="px-1.5 text-right font-semibold">{{ row.fast }}</td>
                            <td class="px-1.5 text-right">{{ row.neutral }}</td>
                            <td class="px-1.5 text-right">{{ boosted(row.fast) }}</td>
                            <td class="pr-3 pl-1.5 text-right sm:pr-0">{{ tailwind(row.fast) }}</td>
                        </template>
                    </tr>
                </tbody>
            </table>
        </div>
        <p v-if="missing > 0" class="mt-2 text-xs text-muted-foreground">{{ missing }} Pokémon have no Speed data for this regulation.</p>
        <div v-if="!singleSide" class="mt-2 flex gap-3 text-xs text-muted-foreground">
            <span class="flex items-center gap-1"><span class="h-3 w-1 rounded-full bg-primary" /> Yours</span>
            <span class="flex items-center gap-1"><span class="h-3 w-1 rounded-full bg-red-500/70" /> Theirs</span>
        </div>
    </section>
</template>
