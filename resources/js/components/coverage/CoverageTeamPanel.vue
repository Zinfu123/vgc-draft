<script setup lang="ts">
import CoverageRosterTray from '@/components/coverage/CoverageRosterTray.vue';
import CoverageSlotChip from '@/components/coverage/CoverageSlotChip.vue';
import CoverageSlotEditor from '@/components/coverage/CoverageSlotEditor.vue';
import type { CoverageSlot, LoadedRoster, PokedexHit, RosterMon, Side } from '@/components/coverage/coverageTypes';
import { computed } from 'vue';

const props = defineProps<{
    title: string;
    hint: string;
    side: Side;
    slots: CoverageSlot[];
    roster: LoadedRoster | null;
    rosterLoading: boolean;
    activeIndex: number | null;
    typeOptions: string[];
}>();

const emit = defineEmits<{
    select: [index: number | null];
    toggleRoster: [mon: RosterMon];
    pick: [index: number, hit: PokedexHit];
    tera: [index: number, type: string];
    toggleMove: [index: number, key: string];
    remove: [index: number];
}>();

const selectedDexIds = computed(() => props.slots.map((s) => s.pokedexId).filter((id): id is number => id !== null));
const full = computed(() => selectedDexIds.value.length >= 6);
const activeSlot = computed(() => (props.activeIndex !== null ? props.slots[props.activeIndex] : null));
</script>

<template>
    <section class="min-w-0 space-y-3">
        <div>
            <h2 class="font-display text-lg font-semibold">{{ title }}</h2>
            <p class="text-xs text-muted-foreground">{{ hint }}</p>
        </div>

        <p v-if="rosterLoading" class="text-xs text-muted-foreground">Loading roster…</p>
        <CoverageRosterTray
            v-else-if="roster"
            :roster="roster"
            :selected-dex-ids="selectedDexIds"
            :full="full"
            @toggle="(mon) => emit('toggleRoster', mon)"
        />

        <div class="grid grid-cols-3 gap-2 sm:grid-cols-6 lg:grid-cols-3 xl:grid-cols-6">
            <CoverageSlotChip
                v-for="(slot, i) in slots"
                :key="i"
                :entry="slot"
                :index="i"
                :active="activeIndex === i"
                :empty-label="side === 'ally' ? 'Slot' : 'Opp'"
                @select="emit('select', activeIndex === i ? null : i)"
            />
        </div>

        <CoverageSlotEditor
            v-if="activeSlot && activeIndex !== null"
            :entry="activeSlot"
            :side="side"
            :index="activeIndex"
            :type-options="typeOptions"
            @pick="(hit) => emit('pick', activeIndex!, hit)"
            @tera="(type) => emit('tera', activeIndex!, type)"
            @toggle-move="(key) => emit('toggleMove', activeIndex!, key)"
            @remove="emit('remove', activeIndex!)"
            @close="emit('select', null)"
        />
    </section>
</template>
