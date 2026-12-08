<script setup lang="ts">
import SetListItem from '@/components/match/SetListItem.vue';
import { computed, ref, watch } from 'vue';

interface SetRow {
    id: number;
    league_id: number;
    pool_id: number;
    round: number;
    team1: {
        id: number;
        name: string;
        logo: string;
        user: {
            name: string;
        };
    };
    team2: {
        id: number;
        name: string;
        logo: string;
        user: {
            name: string;
        };
    } | null;
}

type SetMap = Record<number, SetRow[]>;

interface Props {
    set: SetMap;
    /** Which round to select when none is chosen or the current round is missing. `last` = furthest progressed round. */
    initialRound?: 'first' | 'last';
}

const props = withDefaults(defineProps<Props>(), {
    initialRound: 'last',
});

const roundKeys = computed(() =>
    Object.keys(props.set)
        .map((k) => Number(k))
        .filter((n) => !Number.isNaN(n))
        .sort((a, b) => a - b)
        .map(String),
);

const selectedRound = ref<string>('');

function defaultRoundKey(keys: string[]): string {
    if (keys.length === 0) {
        return '';
    }

    return props.initialRound === 'first' ? keys[0]! : keys[keys.length - 1]!;
}

watch(
    roundKeys,
    (keys) => {
        if (keys.length === 0) {
            selectedRound.value = '';

            return;
        }

        if (!keys.includes(selectedRound.value)) {
            selectedRound.value = defaultRoundKey(keys);
        }
    },
    { immediate: true },
);

const currentMatches = computed(() => props.set[Number(selectedRound.value)] ?? []);
</script>

<template>
    <div v-if="roundKeys.length > 0" class="flex w-full flex-col gap-3" role="region" aria-label="Match schedule by round">
        <div class="flex items-center gap-3">
            <select
                v-model="selectedRound"
                aria-label="Select round"
                class="flex h-9 w-full max-w-[14rem] rounded-md border border-input bg-background px-3 py-1 text-sm shadow-sm ring-offset-background focus-visible:ring-1 focus-visible:ring-ring focus-visible:outline-none"
            >
                <option v-for="key in roundKeys" :key="key" :value="key">
                    Round {{ key }} &nbsp;·&nbsp; {{ set[Number(key)]?.length ?? 0 }} match{{ (set[Number(key)]?.length ?? 0) === 1 ? '' : 'es' }}
                </option>
            </select>

            <p class="text-xs text-muted-foreground">of {{ roundKeys.length }}</p>
        </div>

        <ul role="list" class="divide-y divide-border overflow-hidden rounded-xl border border-border/80 bg-card shadow-sm">
            <li v-for="item in currentMatches" :key="item.id">
                <SetListItem :set="item" />
            </li>
        </ul>
    </div>
</template>
