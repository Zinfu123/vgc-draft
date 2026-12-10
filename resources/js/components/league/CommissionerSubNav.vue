<script setup lang="ts">
import { Link, router, usePage } from '@inertiajs/vue3';
import { ChevronRight } from 'lucide-vue-next';
import { computed } from 'vue';

interface League {
    id: number;
    playoffs_enabled: boolean;
    status: number;
}

interface NavLink {
    label: string;
    href: string;
}

interface NavGroup {
    key: 'overview' | 'setup' | 'season' | 'wrap-up';
    label: string | null;
    links: NavLink[];
}

const props = defineProps<{ league: League }>();

/** LeagueStatus values: setup happens during Registration (2) and Staging (3). */
const SETUP_STATUSES = [2, 3];

const page = usePage();
const currentPath = computed(() => page.url.split('?')[0]);

const groups = computed<NavGroup[]>(() => {
    const league = { league: props.league.id };

    return [
        {
            key: 'overview',
            label: null,
            links: [{ label: 'Overview', href: route('leagues.admin.league-admins', league) }],
        },
        {
            key: 'setup',
            label: 'Setup',
            links: [
                { label: 'League settings', href: route('leagues.create-edit', { command: 'edit', league_id: props.league.id }) },
                { label: 'Rules summary', href: route('leagues.admin.rules', league) },
                { label: 'Pool builder', href: route('leagues.admin.pool-builder', league) },
                { label: 'Pokémon pool', href: route('leagues.admin.pokemon-pool', league) },
                { label: 'Draft settings', href: route('leagues.admin.draft', league) },
                { label: 'Match config', href: route('leagues.admin.match-config', league) },
                { label: 'Discord', href: route('leagues.admin.discord', league) },
            ],
        },
        {
            key: 'season',
            label: 'In season',
            links: [
                { label: 'Overdue matches', href: route('leagues.admin.overdue-matches', league) },
                { label: 'Reopen match', href: route('leagues.admin.reopen-match', league) },
                { label: 'Trade slots', href: route('leagues.admin.trades', league) },
            ],
        },
        {
            key: 'wrap-up',
            label: 'Wrap-up',
            links: [
                ...(props.league.playoffs_enabled ? [{ label: 'Playoffs', href: route('leagues.admin.playoffs', league) }] : []),
                { label: 'Finalize', href: route('leagues.admin.winner', league) },
            ],
        },
    ];
});

function pathOf(href: string): string {
    return href.replace(/^https?:\/\/[^/]+/, '').split('?')[0];
}

function isActive(link: NavLink): boolean {
    return pathOf(link.href) === currentPath.value;
}

const activeHref = computed(() => groups.value.flatMap((g) => g.links).find(isActive)?.href ?? '');

/** Once the season is under way, Setup folds away unless you're on one of its pages. */
function isGroupOpen(group: NavGroup): boolean {
    if (group.key !== 'setup') {
        return true;
    }

    return SETUP_STATUSES.includes(props.league.status) || group.links.some(isActive);
}

function onSelect(event: Event): void {
    const href = (event.target as HTMLSelectElement).value;

    if (href) {
        router.visit(href);
    }
}
</script>

<template>
    <div>
        <label class="flex flex-col gap-1.5 md:hidden">
            <span class="text-xs font-semibold tracking-wider text-muted-foreground uppercase">Commissioner</span>
            <select
                :value="activeHref"
                class="rounded-md border border-input bg-background px-3 py-2 text-sm shadow-sm focus:ring-2 focus:ring-ring focus:outline-none"
                @change="onSelect"
            >
                <option v-if="!activeHref" value="" disabled>Choose a page</option>
                <template v-for="group in groups" :key="group.key">
                    <template v-if="!group.label">
                        <option v-for="link in group.links" :key="link.href" :value="link.href">{{ link.label }}</option>
                    </template>
                    <optgroup v-else :label="group.label">
                        <option v-for="link in group.links" :key="link.href" :value="link.href">{{ link.label }}</option>
                    </optgroup>
                </template>
            </select>
        </label>

        <nav class="hidden flex-col gap-4 md:flex" aria-label="Commissioner">
            <template v-for="group in groups" :key="group.key">
                <div v-if="!group.label" class="flex flex-col gap-0.5">
                    <Link
                        v-for="link in group.links"
                        :key="link.href"
                        :href="link.href"
                        class="rounded-md px-3 py-1.5 text-sm font-medium transition-colors"
                        :class="
                            isActive(link) ? 'bg-accent text-accent-foreground' : 'text-muted-foreground hover:bg-accent/60 hover:text-foreground'
                        "
                        :aria-current="isActive(link) ? 'page' : undefined"
                    >
                        {{ link.label }}
                    </Link>
                </div>
                <details v-else class="group/section flex flex-col" :open="isGroupOpen(group)">
                    <summary
                        class="flex cursor-pointer list-none items-center gap-1 px-3 pb-1 text-xs font-semibold tracking-wider text-muted-foreground uppercase [&::-webkit-details-marker]:hidden"
                    >
                        <ChevronRight class="size-3.5 transition-transform group-open/section:rotate-90" />
                        {{ group.label }}
                    </summary>
                    <div class="flex flex-col gap-0.5">
                        <Link
                            v-for="link in group.links"
                            :key="link.href"
                            :href="link.href"
                            class="rounded-md px-3 py-1.5 text-sm font-medium transition-colors"
                            :class="
                                isActive(link) ? 'bg-accent text-accent-foreground' : 'text-muted-foreground hover:bg-accent/60 hover:text-foreground'
                            "
                            :aria-current="isActive(link) ? 'page' : undefined"
                        >
                            {{ link.label }}
                        </Link>
                    </div>
                </details>
            </template>
        </nav>
    </div>
</template>
