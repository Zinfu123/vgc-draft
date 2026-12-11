<script setup lang="ts">
import TeamLogo from '@/components/league/TeamLogo.vue';
import { Link } from '@inertiajs/vue3';
import { computed } from 'vue';

export interface SetListTeam {
    id: number;
    name: string;
    logo: string | null;
    user?: { name: string } | null;
}

export interface SetListRow {
    id: number;
    round: number;
    team1: SetListTeam;
    team2: SetListTeam | null;
    team1_score?: number | null;
    team2_score?: number | null;
    winner_id?: number | null;
    status?: number;
    forfeit_team_id?: number | null;
}

const props = withDefaults(
    defineProps<{
        set: SetListRow;
        /** Larger logos and text, for a featured "next set". */
        featured?: boolean;
    }>(),
    { featured: false },
);

const isPlayed = computed(() => props.set.status === 0 && props.set.team1_score != null && props.set.team2_score != null);
const logoSize = computed(() => (props.featured ? 'size-12 text-lg' : 'size-9 text-sm'));

const nameClass = (teamId: number | undefined): string => {
    if (!isPlayed.value || !props.set.winner_id) {
        return 'text-foreground';
    }

    return props.set.winner_id === teamId ? 'text-foreground' : 'text-muted-foreground';
};
</script>

<template>
    <Link
        :href="`/match/set/${props.set.id}`"
        class="grid grid-cols-[minmax(0,1fr)_auto_minmax(0,1fr)] items-center gap-2 px-3 py-3 transition-colors hover:bg-accent/50 sm:gap-3 sm:px-4"
        :aria-label="`${props.set.team1.name} vs ${props.set.team2?.name ?? 'bye'}`"
    >
        <div class="flex min-w-0 flex-col items-start gap-1.5 sm:flex-row sm:items-center sm:gap-2.5">
            <TeamLogo :name="props.set.team1.name" :logo="props.set.team1.logo" :size-class="logoSize" />
            <div class="min-w-0">
                <p
                    class="line-clamp-2 text-sm leading-tight font-semibold"
                    :class="[nameClass(props.set.team1.id), { 'sm:text-base': props.featured }]"
                >
                    {{ props.set.team1.name }}
                </p>
                <p v-if="props.set.team1.user?.name" class="truncate text-xs text-muted-foreground">{{ props.set.team1.user.name }}</p>
            </div>
        </div>

        <div class="flex min-w-12 justify-center">
            <span v-if="isPlayed" class="flex flex-col items-center gap-0.5">
                <span class="rounded-md bg-muted px-2 py-0.5 text-sm font-bold tabular-nums">
                    {{ props.set.team1_score }}&ndash;{{ props.set.team2_score }}
                </span>
                <span v-if="props.set.forfeit_team_id" class="text-[10px] font-semibold tracking-wider text-muted-foreground uppercase">Forfeit</span>
            </span>
            <span v-else class="text-xs font-bold tracking-wider text-muted-foreground uppercase">{{ props.set.team2 ? 'vs' : 'bye' }}</span>
        </div>

        <div v-if="props.set.team2" class="flex min-w-0 flex-col items-end gap-1.5 text-right sm:flex-row-reverse sm:items-center sm:gap-2.5">
            <TeamLogo :name="props.set.team2.name" :logo="props.set.team2.logo" :size-class="logoSize" />
            <div class="min-w-0">
                <p
                    class="line-clamp-2 text-sm leading-tight font-semibold"
                    :class="[nameClass(props.set.team2.id), { 'sm:text-base': props.featured }]"
                >
                    {{ props.set.team2.name }}
                </p>
                <p v-if="props.set.team2.user?.name" class="truncate text-xs text-muted-foreground">{{ props.set.team2.user.name }}</p>
            </div>
        </div>
        <p v-else class="text-right text-sm text-muted-foreground">Bye week</p>
    </Link>
</template>
