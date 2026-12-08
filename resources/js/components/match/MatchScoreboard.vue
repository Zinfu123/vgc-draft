<script setup lang="ts">
import TeamLogo from '@/components/league/TeamLogo.vue';
import { Link } from '@inertiajs/vue3';

export interface ScoreboardTeam {
    id: number;
    name: string;
    logo: string | null;
    coach: string;
    showdown: string;
    /** Show an "Add Showdown name" link (the viewer is this coach and has none). */
    promptShowdown: boolean;
}

const props = defineProps<{
    round: number;
    /** Shown instead of the round number for playoff matches, e.g. "Semifinals". */
    stageLabel?: string | null;
    team1: ScoreboardTeam;
    team2: ScoreboardTeam;
    team1Score: number | null;
    team2Score: number | null;
    isCompleted: boolean;
    winnerName: string | null;
}>();
</script>

<template>
    <div class="overflow-hidden rounded-xl border border-border bg-card shadow-sm">
        <div class="h-1 bg-brand-gradient" aria-hidden="true" />
        <div class="p-4 sm:p-6">
            <p class="mb-4 text-center text-xs font-medium tracking-wider text-muted-foreground uppercase">
                {{ props.stageLabel ?? `Round ${props.round}` }}
            </p>
            <div class="grid grid-cols-[minmax(0,1fr)_auto_minmax(0,1fr)] items-start gap-3 sm:gap-6">
                <div
                    v-for="(team, index) in [props.team1, props.team2]"
                    :key="team.id"
                    class="flex flex-col items-center gap-1.5 text-center"
                    :class="index === 1 ? 'order-3' : 'order-1'"
                >
                    <TeamLogo :name="team.name" :logo="team.logo" size-class="size-14 text-xl sm:size-16" />
                    <Link
                        :href="`/teams/${team.id}`"
                        class="mt-1 line-clamp-2 text-sm font-semibold transition-colors hover:text-primary sm:text-base"
                    >
                        {{ team.name }}
                    </Link>
                    <p class="text-xs text-muted-foreground">{{ team.coach }}</p>
                    <p v-if="team.showdown" class="font-mono text-xs text-muted-foreground">{{ team.showdown }}</p>
                    <Link v-else-if="team.promptShowdown" :href="route('profile.edit')" class="text-xs text-amber-600 underline dark:text-amber-400">
                        Add Showdown name
                    </Link>
                </div>

                <div class="order-2 flex flex-col items-center gap-1 pt-2">
                    <div class="flex items-center gap-2 sm:gap-3">
                        <span class="font-display text-4xl font-bold tabular-nums sm:text-5xl">{{ props.team1Score ?? '–' }}</span>
                        <span class="text-xl text-muted-foreground sm:text-2xl">–</span>
                        <span class="font-display text-4xl font-bold tabular-nums sm:text-5xl">{{ props.team2Score ?? '–' }}</span>
                    </div>
                    <span
                        class="mt-1 rounded-full px-2 py-0.5 text-xs font-medium whitespace-nowrap"
                        :class="
                            props.isCompleted ? 'bg-green-100 text-green-800 dark:bg-green-900 dark:text-green-200' : 'bg-muted text-muted-foreground'
                        "
                    >
                        {{ props.isCompleted ? 'Complete' : 'In progress' }}
                    </span>
                    <p v-if="props.winnerName" class="mt-1 max-w-32 text-center text-xs font-semibold">{{ props.winnerName }} wins</p>
                </div>
            </div>
        </div>
    </div>
</template>
