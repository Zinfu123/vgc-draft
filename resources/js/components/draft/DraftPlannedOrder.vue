<script setup lang="ts">
import TeamLogo from '@/components/league/TeamLogo.vue';
import { Button } from '@/components/ui/button';
import { Link } from '@inertiajs/vue3';
import { CalendarClock, Lock, Settings2 } from 'lucide-vue-next';
import { computed } from 'vue';

export interface PlannedOrderTeam {
    id: number;
    name: string;
    coach: string;
    logo?: string | null;
    user_id?: number | null;
    pick_position: number | null;
    pick_position_locked?: boolean | number | null;
}

const props = defineProps<{
    leagueId: number;
    teams: PlannedOrderTeam[];
    currentUserId?: number | null;
    canEdit?: boolean;
    draftStartAt?: string | null;
    draftDate?: string | null;
}>();

const ordered = computed(() =>
    [...props.teams].sort((a, b) => (a.pick_position ?? Number.MAX_SAFE_INTEGER) - (b.pick_position ?? Number.MAX_SAFE_INTEGER) || a.id - b.id),
);

const teamCount = computed(() => ordered.value.length);

function ordinal(n: number): string {
    const mod100 = n % 100;
    if (mod100 >= 11 && mod100 <= 13) {
        return `${n}th`;
    }
    const suffix = ({ 1: 'st', 2: 'nd', 3: 'rd' } as Record<number, string>)[n % 10] ?? 'th';

    return `${n}${suffix}`;
}

/** Overall pick numbers for a slot in rounds 1 and 2 of a snake draft. */
function snakePicks(slot: number): { first: number; second: number } {
    const n = teamCount.value;

    return { first: slot, second: n + (n - slot + 1) };
}

const mySlot = computed(() => {
    if (!props.currentUserId) {
        return null;
    }
    const index = ordered.value.findIndex((t) => Number(t.user_id) === Number(props.currentUserId));

    return index === -1 ? null : index + 1;
});

const myPicks = computed(() => (mySlot.value === null ? null : snakePicks(mySlot.value)));

const draftWhen = computed(() => {
    if (props.draftStartAt) {
        return new Date(props.draftStartAt).toLocaleString(undefined, {
            weekday: 'short',
            month: 'short',
            day: 'numeric',
            hour: 'numeric',
            minute: '2-digit',
        });
    }
    if (props.draftDate) {
        return new Date(props.draftDate).toLocaleDateString(undefined, { weekday: 'short', month: 'short', day: 'numeric', timeZone: 'UTC' });
    }

    return null;
});
</script>

<template>
    <section class="flex flex-col gap-4 rounded-2xl border border-border/80 bg-card/70 p-4 shadow-sm backdrop-blur-sm sm:p-6">
        <div class="flex flex-wrap items-start justify-between gap-3">
            <div class="min-w-0">
                <h3 class="font-display text-lg font-semibold">Draft order</h3>
                <p class="text-sm text-muted-foreground">
                    Snake draft: round 1 runs top to bottom, round 2 runs bottom to top, and so on. The commissioner can still change this until the
                    draft starts.
                </p>
            </div>
            <Button v-if="canEdit" variant="outline" size="sm" as-child>
                <Link :href="route('leagues.admin.draft', { league: leagueId })">
                    <Settings2 class="size-4" />
                    Edit order
                </Link>
            </Button>
        </div>

        <div class="flex flex-wrap gap-2 text-sm">
            <span v-if="draftWhen" class="inline-flex items-center gap-1.5 rounded-full bg-muted px-3 py-1 text-muted-foreground">
                <CalendarClock class="size-4" />
                Draft {{ draftWhen }}
            </span>
            <span v-if="myPicks" class="inline-flex items-center gap-1.5 rounded-full bg-primary/10 px-3 py-1 font-medium text-primary">
                You pick {{ ordinal(myPicks.first) }}, then {{ ordinal(myPicks.second) }} overall
            </span>
        </div>

        <p v-if="ordered.length === 0" class="text-sm text-muted-foreground italic">No teams have joined yet.</p>

        <ol v-else class="divide-y divide-border overflow-hidden rounded-xl border border-border">
            <li
                v-for="(team, index) in ordered"
                :key="team.id"
                class="flex items-center gap-3 px-3 py-2.5 text-sm"
                :class="mySlot === index + 1 ? 'bg-primary/5' : ''"
            >
                <span
                    class="flex size-7 shrink-0 items-center justify-center rounded-full font-mono text-xs font-semibold"
                    :class="mySlot === index + 1 ? 'bg-primary text-primary-foreground' : 'bg-muted text-muted-foreground'"
                >
                    {{ index + 1 }}
                </span>
                <TeamLogo :name="team.name" :logo="team.logo ?? null" size-class="size-8" class="shrink-0" />
                <div class="min-w-0 flex-1">
                    <p class="truncate font-medium">
                        {{ team.name }}
                        <span v-if="mySlot === index + 1" class="ml-1 text-xs font-normal text-primary">(you)</span>
                    </p>
                    <p class="truncate text-xs text-muted-foreground">{{ team.coach }}</p>
                </div>
                <span class="hidden shrink-0 text-xs text-muted-foreground tabular-nums sm:inline">
                    Round 2: pick {{ snakePicks(index + 1).second }}
                </span>
                <Lock v-if="team.pick_position_locked" class="size-3.5 shrink-0 text-muted-foreground" aria-label="Pick spot locked" />
            </li>
        </ol>
    </section>
</template>
