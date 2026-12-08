<script setup lang="ts">
import { type CoverageSlot, damagingMoves, displayName, moveKey, type PokedexHit, type Side } from '@/components/coverage/coverageTypes';
import TypeChip from '@/components/coverage/TypeChip.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { onPokemonSpriteError, resolvePokemonSprite } from '@/lib/pokemonSprite';
import { normalizeTypeName } from '@/lib/typeEffectiveness';
import { Search, X } from 'lucide-vue-next';
import { computed, ref, watch } from 'vue';

const props = defineProps<{
    entry: CoverageSlot;
    side: Side;
    index: number;
    typeOptions: string[];
}>();

const emit = defineEmits<{
    pick: [hit: PokedexHit];
    tera: [type: string];
    toggleMove: [key: string];
    remove: [];
    close: [];
}>();

const query = ref('');
const hits = ref<PokedexHit[]>([]);
const searching = ref(false);
let timer: ReturnType<typeof setTimeout> | null = null;
let requestId = 0;

watch(
    () => props.index,
    () => {
        query.value = '';
        hits.value = [];
        moveFilter.value = '';
    },
);

function onQuery(): void {
    if (timer) {
        clearTimeout(timer);
    }
    timer = setTimeout(() => void runSearch(), 150);
}

async function runSearch(): Promise<void> {
    const q = query.value.trim();
    if (q.length < 2) {
        hits.value = [];

        return;
    }
    const current = ++requestId;
    searching.value = true;
    try {
        const params = new URLSearchParams({ search: q, per_page: '12' });
        const res = await fetch(route('team-coverage.pokedex-search') + '?' + params.toString(), {
            credentials: 'same-origin',
            headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
        });
        if (!res.ok || current !== requestId) {
            return;
        }
        const body = (await res.json()) as { data?: PokedexHit[] };
        hits.value = body.data ?? [];
    } finally {
        if (current === requestId) {
            searching.value = false;
        }
    }
}

function pick(hit: PokedexHit): void {
    emit('pick', hit);
    query.value = '';
    hits.value = [];
}

const moveFilter = ref('');
const pickedKeys = computed(() => props.entry.moveIds.filter((m): m is string => m !== null));
const allMoves = computed(() => damagingMoves(props.entry));
const pickedMoves = computed(() => pickedKeys.value.map((k) => allMoves.value.find((m) => moveKey(m) === k)).filter((m) => m !== undefined));
const ownTypes = computed(() => new Set([props.entry.type1, props.entry.type2, props.entry.teraType].map((t) => normalizeTypeName(t ?? ''))));

const visibleMoves = computed(() => {
    const q = moveFilter.value.trim().toLowerCase();
    const list = q
        ? allMoves.value.filter(
              (m) =>
                  m.move_name.toLowerCase().includes(q) ||
                  String(m.type_slug ?? '')
                      .toLowerCase()
                      .includes(q),
          )
        : allMoves.value;

    return list.slice(0, q ? 60 : 24);
});

const movesFull = computed(() => pickedKeys.value.length >= 4);
</script>

<template>
    <div class="space-y-4 rounded-xl border bg-card p-3 sm:p-4">
        <div class="flex items-center gap-2">
            <img
                v-if="entry.pokedexId"
                :src="resolvePokemonSprite({ name: entry.label.toLowerCase(), sprite_url: entry.spriteUrl })"
                :alt="entry.label"
                class="size-10 object-contain"
                @error="onPokemonSpriteError($event, entry.label)"
            />
            <div class="min-w-0 flex-1">
                <p class="truncate text-sm font-semibold">
                    {{ entry.label || (side === 'ally' ? `Slot ${index + 1}` : `Opponent ${index + 1}`) }}
                </p>
                <p v-if="entry.pokedexId" class="flex gap-1">
                    <TypeChip v-if="entry.type1" :type="entry.type1" />
                    <TypeChip v-if="entry.type2" :type="entry.type2" />
                </p>
            </div>
            <Button v-if="entry.pokedexId" type="button" variant="ghost" size="sm" class="h-8 px-2 text-xs text-destructive" @click="emit('remove')">
                Remove
            </Button>
            <Button type="button" variant="ghost" size="icon" class="size-8" aria-label="Close editor" @click="emit('close')">
                <X class="size-4" />
            </Button>
        </div>

        <div class="space-y-1.5">
            <Label :for="`coverage-search-${side}`" class="text-xs text-muted-foreground">{{
                entry.pokedexId ? 'Swap for another Pokémon' : 'Find a Pokémon'
            }}</Label>
            <div class="relative">
                <Search class="pointer-events-none absolute top-1/2 left-2.5 size-4 -translate-y-1/2 text-muted-foreground" />
                <Input
                    :id="`coverage-search-${side}`"
                    v-model="query"
                    type="search"
                    placeholder="Type a name…"
                    class="pl-8"
                    autocomplete="off"
                    @input="onQuery"
                />
            </div>
            <ul v-if="hits.length" class="max-h-64 divide-y overflow-auto rounded-lg border bg-popover text-sm">
                <li v-for="hit in hits" :key="hit.id">
                    <button type="button" class="flex w-full items-center gap-2 px-2 py-1.5 text-left hover:bg-accent" @click="pick(hit)">
                        <img
                            :src="resolvePokemonSprite(hit)"
                            :alt="hit.name"
                            class="size-7 shrink-0 object-contain"
                            loading="lazy"
                            @error="onPokemonSpriteError($event, hit.name)"
                        />
                        <span class="min-w-0 flex-1 truncate">{{ displayName(hit.name) }}</span>
                        <TypeChip :type="hit.type1" />
                        <TypeChip v-if="hit.type2" :type="hit.type2" />
                    </button>
                </li>
            </ul>
            <p v-else-if="searching" class="text-xs text-muted-foreground">Searching…</p>
        </div>

        <template v-if="entry.pokedexId">
            <div class="space-y-1.5">
                <Label :for="`coverage-tera-${side}`" class="text-xs text-muted-foreground">Tera type</Label>
                <select
                    :id="`coverage-tera-${side}`"
                    :value="entry.teraType"
                    class="h-9 w-full rounded-md border border-input bg-background px-2 text-sm text-foreground shadow-xs sm:w-56"
                    @change="emit('tera', ($event.target as HTMLSelectElement).value)"
                >
                    <option value="" class="bg-background text-foreground">None</option>
                    <option v-for="t in typeOptions" :key="t" :value="t" class="bg-background text-foreground">{{ t }}</option>
                </select>
            </div>

            <div v-if="side === 'ally'" class="space-y-2">
                <div class="flex items-baseline justify-between gap-2">
                    <Label :for="`coverage-moves-${side}`" class="text-xs text-muted-foreground">Attacking moves ({{ pickedKeys.length }}/4)</Label>
                    <span class="text-[11px] text-muted-foreground">No moves picked = its own types are used</span>
                </div>
                <div v-if="pickedMoves.length" class="flex flex-wrap gap-1.5">
                    <button
                        v-for="mv in pickedMoves"
                        :key="moveKey(mv)"
                        type="button"
                        class="inline-flex items-center gap-1 rounded-full border border-primary/40 bg-primary/10 py-0.5 pr-1.5 pl-1 text-xs"
                        :aria-label="`Remove ${mv.move_name}`"
                        @click="emit('toggleMove', moveKey(mv))"
                    >
                        <TypeChip :type="String(mv.type_slug)" />
                        {{ mv.move_name }}
                        <X class="size-3 text-muted-foreground" />
                    </button>
                </div>
                <p v-if="entry.loadingLearnset" class="text-xs text-muted-foreground">Loading moves…</p>
                <template v-else-if="allMoves.length">
                    <Input :id="`coverage-moves-${side}`" v-model="moveFilter" type="search" placeholder="Filter moves by name or type…" />
                    <ul class="grid max-h-72 grid-cols-1 gap-1 overflow-auto sm:grid-cols-2">
                        <li v-for="mv in visibleMoves" :key="moveKey(mv)">
                            <button
                                type="button"
                                class="flex w-full items-center gap-2 rounded-md border px-2 py-1.5 text-left text-sm transition-colors disabled:opacity-40"
                                :class="
                                    pickedKeys.includes(moveKey(mv))
                                        ? 'border-primary bg-primary/10'
                                        : 'border-transparent bg-muted/40 hover:border-border'
                                "
                                :disabled="movesFull && !pickedKeys.includes(moveKey(mv))"
                                @click="emit('toggleMove', moveKey(mv))"
                            >
                                <TypeChip :type="String(mv.type_slug)" />
                                <span class="min-w-0 flex-1 truncate">{{ mv.move_name }}</span>
                                <span
                                    v-if="ownTypes.has(normalizeTypeName(String(mv.type_slug)))"
                                    class="text-[10px] font-semibold text-primary uppercase"
                                    >STAB</span
                                >
                                <span class="w-8 text-right text-xs text-muted-foreground tabular-nums">{{ mv.power ?? '—' }}</span>
                            </button>
                        </li>
                    </ul>
                    <p v-if="!moveFilter && allMoves.length > visibleMoves.length" class="text-[11px] text-muted-foreground">
                        Showing the strongest {{ visibleMoves.length }} of {{ allMoves.length }}. Filter to find others.
                    </p>
                </template>
                <p v-else class="text-xs text-muted-foreground">No damaging moves found for this version.</p>
            </div>
        </template>
    </div>
</template>
