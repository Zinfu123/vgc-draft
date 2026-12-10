<script setup lang="ts">
import type { LeagueDetailSection } from '@/components/league/LeagueDetailLayout.vue';
import LeagueDetailLayout from '@/components/league/LeagueDetailLayout.vue';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Head, router, useForm, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';

const LEAGUE_STATUS_STAGING = 3;

interface League {
    id: number;
    name: string;
    logo?: string;
    draft_date: string;
    set_start_date: string;
    league_owner: number;
    status: number;
    playoffs_enabled: boolean;
}

interface Team {
    id: number;
    name: string;
    coach: string;
    user_id: number;
}

interface Draft {
    id: number | null;
    round_number: number;
    pick_number: number;
    status: number;
}

interface MatchConfigData {
    id: number;
    league_id: number;
    number_of_pools: number;
    frequency_type: number;
    frequency_value: number;
    status: number;
    require_team_match_pokepaste_before_results?: boolean;
    require_replays_before_results?: boolean;
}

const props = defineProps<{
    league: League;
    section: LeagueDetailSection;
    teams: Team[];
    draft: Draft | null;
    adminFlag: boolean | number;
    matchConfig: MatchConfigData | null;
}>();

const hasMatchConfig = computed(() => Boolean(props.matchConfig?.id));

const matchConfigForm = useForm({
    number_of_pools: props.matchConfig?.number_of_pools ?? 1,
    frequency_type: props.matchConfig?.frequency_type ?? 2,
    frequency_value: props.matchConfig?.frequency_value || null,
    // New leagues start with team sheets required, matching how existing leagues have run.
    require_team_match_pokepaste_before_results: hasMatchConfig.value
        ? Boolean(props.matchConfig?.require_team_match_pokepaste_before_results)
        : true,
    require_replays_before_results: Boolean(props.matchConfig?.require_replays_before_results),
});

const handleMatchConfigSubmit = () => {
    matchConfigForm.put(route('leagues.admin.match-config.update', { league: props.league.id }), { preserveScroll: true });
};

const page = usePage();
const poolsError = computed(() => (page.props.errors as Record<string, string | undefined>).pools ?? null);
const setsError = computed(() => (page.props.errors as Record<string, string | undefined>).sets ?? null);

const createPools = () => {
    router.post(route('pools.create'), { league_id: props.league.id, command: 'create' });
};

const teamsToPools = () => {
    router.post(route('pools.assign-teams-to-pools'), { league_id: props.league.id });
};

const createSets = () => {
    router.post(route('sets.create', { league: props.league.id }), { league_id: props.league.id });
};

const isStaging = computed(() => props.league.status === LEAGUE_STATUS_STAGING);

const startRegularSeasonForm = useForm({});

const handleStartRegularSeason = (): void => {
    startRegularSeasonForm.post(route('leagues.start-regular-season', { league: props.league.id }));
};
</script>

<template>
    <LeagueDetailLayout :league="league" section="commissioner" :teams="teams" :draft="draft" :adminFlag="adminFlag" :matchConfig="matchConfig">
        <Head :title="`Match Config · ${league.name}`" />

        <div class="flex flex-col gap-8">
            <section class="flex flex-col gap-6">
                <div class="border-b border-border pb-3">
                    <h2 class="text-xl font-semibold">Match Configuration</h2>
                    <p class="mt-0.5 text-sm text-muted-foreground">Configure how matches are scheduled and pooled.</p>
                </div>

                <form class="flex flex-col gap-4" @submit.prevent="handleMatchConfigSubmit">
                    <div class="flex flex-col gap-1.5">
                        <label class="text-sm font-medium" for="number_of_pools">Number of Pools</label>
                        <Input id="number_of_pools" v-model="matchConfigForm.number_of_pools" type="number" min="1" class="max-w-xs" />
                        <p v-if="matchConfigForm.errors.number_of_pools" class="text-sm text-destructive">
                            {{ matchConfigForm.errors.number_of_pools }}
                        </p>
                    </div>
                    <div class="flex flex-col gap-1.5">
                        <label class="text-sm font-medium" for="frequency_type">Frequency Type</label>
                        <select
                            id="frequency_type"
                            v-model="matchConfigForm.frequency_type"
                            class="max-w-xs rounded-md border border-input bg-background px-3 py-2 text-sm focus:ring-2 focus:ring-ring focus:outline-none dark:bg-background"
                        >
                            <option :value="1">Daily</option>
                            <option :value="2">Weekly</option>
                            <option :value="3">Single Day</option>
                            <option :value="4">Custom</option>
                        </select>
                        <p v-if="matchConfigForm.errors.frequency_type" class="text-sm text-destructive">
                            {{ matchConfigForm.errors.frequency_type }}
                        </p>
                    </div>
                    <div v-if="matchConfigForm.frequency_type === 4" class="flex flex-col gap-1.5">
                        <label class="text-sm font-medium" for="frequency_value">Frequency Value</label>
                        <Input id="frequency_value" v-model="matchConfigForm.frequency_value" type="number" min="1" class="max-w-xs" />
                        <p v-if="matchConfigForm.errors.frequency_value" class="text-sm text-destructive">
                            {{ matchConfigForm.errors.frequency_value }}
                        </p>
                    </div>
                    <fieldset class="flex flex-col gap-3 pt-2">
                        <legend class="text-sm font-medium">Match reporting</legend>
                        <p class="text-sm text-muted-foreground">
                            Saved replays always decide the score when one team has won two games. These rules decide what coaches need before a
                            result counts.
                        </p>
                        <label class="flex items-start gap-3 text-sm">
                            <Checkbox v-model="matchConfigForm.require_team_match_pokepaste_before_results" class="mt-0.5" />
                            <span>
                                <span class="font-medium">Require team sheets</span>
                                <span class="block text-muted-foreground">
                                    Both coaches need the six Pokémon they brought on their match paste. Saving replays fills this in automatically.
                                </span>
                            </span>
                        </label>
                        <label class="flex items-start gap-3 text-sm">
                            <Checkbox v-model="matchConfigForm.require_replays_before_results" class="mt-0.5" />
                            <span>
                                <span class="font-medium">Require replays</span>
                                <span class="block text-muted-foreground"
                                    >Coaches can't enter a score by hand until at least one replay is saved.</span
                                >
                            </span>
                        </label>
                    </fieldset>
                    <div class="flex pt-2">
                        <Button type="submit" :disabled="matchConfigForm.processing">
                            {{ hasMatchConfig ? 'Save Match Config' : 'Create Match Config' }}
                        </Button>
                    </div>
                </form>
            </section>

            <section
                v-if="isStaging"
                class="flex flex-col gap-4 rounded-lg border border-amber-200 bg-amber-50 px-4 py-4 dark:border-amber-900 dark:bg-amber-950/40"
            >
                <div>
                    <h2 class="text-lg font-semibold">Start regular season</h2>
                    <p class="mt-1 text-sm text-muted-foreground">
                        This league is still in staging. Match results cannot be submitted until the regular season begins. It will start
                        automatically on {{ league.set_start_date }} if the draft is complete, or you can start it now.
                    </p>
                    <p v-if="startRegularSeasonForm.errors.league" class="mt-2 text-sm text-destructive">
                        {{ startRegularSeasonForm.errors.league }}
                    </p>
                </div>
                <div>
                    <Button :disabled="startRegularSeasonForm.processing" @click="handleStartRegularSeason">
                        {{ startRegularSeasonForm.processing ? 'Starting…' : 'Start regular season now' }}
                    </Button>
                </div>
            </section>

            <section class="flex flex-col gap-4">
                <div class="border-b border-border pb-3">
                    <h2 class="text-xl font-semibold">Pools</h2>
                    <p class="mt-0.5 text-sm text-muted-foreground">Create pools and assign teams to them.</p>
                </div>
                <div class="flex flex-wrap gap-3">
                    <Button variant="outline" @click="createPools">Create Pools</Button>
                    <Button variant="outline" @click="teamsToPools">Assign Teams to Pools</Button>
                </div>
                <p v-if="poolsError" class="text-sm text-destructive" role="alert">{{ poolsError }}</p>
            </section>

            <section class="flex flex-col gap-4">
                <div class="border-b border-border pb-3">
                    <h2 class="text-xl font-semibold">Sets</h2>
                    <p class="mt-0.5 text-sm text-muted-foreground">
                        Sets are created automatically when the regular season starts. Use this only if the league has no sets yet.
                    </p>
                </div>
                <div>
                    <Button variant="outline" @click="createSets">Create Sets</Button>
                </div>
                <p v-if="setsError" class="text-sm text-destructive" role="alert">{{ setsError }}</p>
            </section>
        </div>
    </LeagueDetailLayout>
</template>
