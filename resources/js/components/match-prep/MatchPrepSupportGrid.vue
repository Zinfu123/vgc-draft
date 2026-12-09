<script setup lang="ts">
import type { DraftMon } from '@/components/match-prep/matchPrepTypes';
import { onPokemonSpriteError, resolvePokemonSprite } from '@/lib/pokemonSprite';
import { SUPPORT_TAGS } from '@/lib/speedTiers';
import { computed } from 'vue';

const props = defineProps<{
    myRoster: DraftMon[];
    theirRoster: DraftMon[];
}>();

interface TagRow {
    tag: string;
    label: string;
    hint: string;
    mine: DraftMon[];
    theirs: DraftMon[];
}

/** With no opponent roster (e.g. the draft planner) the grid shows one column. */
const singleSide = computed(() => props.theirRoster.length === 0);

const rows = computed<TagRow[]>(() =>
    Object.entries(SUPPORT_TAGS)
        .map(([tag, info]) => ({
            tag,
            ...info,
            mine: props.myRoster.filter((m) => (m.support ?? []).includes(tag)),
            theirs: props.theirRoster.filter((m) => (m.support ?? []).includes(tag)),
        }))
        .filter((row) => row.mine.length > 0 || row.theirs.length > 0),
);
</script>

<template>
    <section class="rounded-xl border bg-card p-3 sm:p-4" aria-labelledby="support-heading">
        <h3 id="support-heading" class="text-sm font-semibold">Support options</h3>
        <p class="mt-1 text-xs text-muted-foreground">
            Who can run each support move or ability in this regulation (learnable, not necessarily on their set).
        </p>

        <p v-if="rows.length === 0" class="mt-3 text-sm text-muted-foreground">No support data for these rosters yet.</p>
        <div v-else class="-mx-3 mt-2 overflow-x-auto sm:mx-0">
            <table :class="singleSide ? 'min-w-[16rem]' : 'min-w-[26rem]'" class="w-full text-sm">
                <thead class="text-xs text-muted-foreground">
                    <tr class="border-b">
                        <th scope="col" class="py-1.5 pr-2 pl-3 text-left font-medium sm:pl-0">Option</th>
                        <th scope="col" class="px-1.5 text-left font-medium">{{ singleSide ? 'Pokémon' : 'Yours' }}</th>
                        <th v-if="!singleSide" scope="col" class="pr-3 pl-1.5 text-left font-medium sm:pr-0">Theirs</th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="row in rows" :key="row.tag" class="border-b align-top last:border-0">
                        <th scope="row" class="py-1.5 pr-2 pl-3 text-left text-xs font-medium sm:pl-0" :title="row.hint">{{ row.label }}</th>
                        <td
                            v-for="(side, si) in singleSide ? [row.mine] : [row.mine, row.theirs]"
                            :key="si"
                            class="px-1.5 py-1"
                            :class="si === 1 ? 'pr-3 sm:pr-0' : ''"
                        >
                            <span v-if="side.length === 0" class="text-xs text-muted-foreground">—</span>
                            <ul v-else class="flex flex-wrap gap-0.5">
                                <li v-for="mon in side" :key="mon.league_pokemon_id" :title="mon.species_label">
                                    <img
                                        :src="resolvePokemonSprite({ name: mon.species_label.toLowerCase(), sprite_url: mon.sprite_url })"
                                        :alt="mon.species_label"
                                        class="size-7 object-contain"
                                        loading="lazy"
                                        @error="onPokemonSpriteError($event, mon.species_label)"
                                    />
                                </li>
                            </ul>
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>
    </section>
</template>
