<script setup lang="ts">
import { Sheet, SheetContent, SheetDescription, SheetHeader, SheetTitle, SheetTrigger } from '@/components/ui/sheet';
import { Link, router } from '@inertiajs/vue3';
import {
    BarChart3,
    BookOpen,
    CalendarDays,
    Ellipsis,
    Gavel,
    LayoutDashboard,
    ListOrdered,
    type LucideIcon,
    Repeat,
    Shield,
    Sparkles,
    Users,
} from 'lucide-vue-next';
import { computed, onBeforeUnmount, ref } from 'vue';

export type LeagueSection =
    | 'dashboard'
    | 'rules'
    | 'team'
    | 'draft'
    | 'rosters'
    | 'schedule'
    | 'pokemon'
    | 'stats'
    | 'trades'
    | 'match-prep'
    | 'commissioner';

interface SectionLink {
    value: LeagueSection;
    label: string;
    href: string;
    icon: LucideIcon;
}

const props = defineProps<{
    leagueId: number;
    /** The section the page belongs to; null for pages such as a single match that sit under a section. */
    section: LeagueSection | null;
    isAdmin: boolean;
    /** A finished draft opens the recap page; otherwise the Draft tab opens the live board. */
    draftCompleted: boolean;
    /** Whether the viewer coaches a team here; the team tab reads "My team" for coaches and "Teams" otherwise. */
    hasTeam?: boolean;
}>();

const sections = computed<SectionLink[]>(() => {
    const league = { league: props.leagueId };
    const all: SectionLink[] = [
        { value: 'dashboard', label: 'Overview', href: route('leagues.dashboard', league), icon: LayoutDashboard },
        { value: 'team', label: props.hasTeam === false ? 'Teams' : 'My team', href: route('leagues.team', league), icon: Shield },
        {
            value: 'draft',
            label: 'Draft',
            href: props.draftCompleted ? route('leagues.draft', league) : route('draft.detail', { league_id: props.leagueId }),
            icon: ListOrdered,
        },
        { value: 'schedule', label: 'Matches', href: route('leagues.schedule', league), icon: CalendarDays },
        { value: 'rosters', label: 'Rosters', href: route('leagues.rosters', league), icon: Users },
        { value: 'pokemon', label: 'Pokémon', href: route('leagues.pokemon', league), icon: Sparkles },
        { value: 'trades', label: 'Trades', href: route('leagues.trades', league), icon: Repeat },
        { value: 'stats', label: 'Stats', href: route('leagues.stats', league), icon: BarChart3 },
        { value: 'rules', label: 'Rules', href: route('leagues.rules', league), icon: BookOpen },
    ];

    if (props.isAdmin) {
        all.push({ value: 'commissioner', label: 'Commissioner', href: route('leagues.admin', league), icon: Gavel });
    }

    return all;
});

/** The first four sections sit in the phone bottom bar; the rest go under More. */
const phonePrimary = computed(() => sections.value.slice(0, 4));
const phoneMore = computed(() => sections.value.slice(4));
const isMoreActive = computed(() => phoneMore.value.some((s) => s.value === props.section));

const moreOpen = ref(false);
const removeNavigateListener = router.on('navigate', () => {
    moreOpen.value = false;
});
onBeforeUnmount(() => removeNavigateListener());
</script>

<template>
    <div>
        <!-- Pages using this nav add bottom padding on phones (pb-20 md:pb-*) so the fixed bar doesn't cover content. -->
        <nav class="hidden border-b border-border md:block" aria-label="League sections">
            <ul class="-mb-px flex gap-1 overflow-x-auto">
                <li v-for="s in sections" :key="s.value">
                    <Link
                        :href="s.href"
                        class="inline-flex items-center border-b-2 px-3 py-2.5 text-sm font-medium whitespace-nowrap transition-colors"
                        :class="
                            section === s.value
                                ? 'border-primary text-foreground'
                                : 'border-transparent text-muted-foreground hover:border-border hover:text-foreground'
                        "
                        :aria-current="section === s.value ? 'page' : undefined"
                    >
                        {{ s.label }}
                    </Link>
                </li>
            </ul>
        </nav>

        <nav
            class="fixed inset-x-0 bottom-0 z-40 border-t border-border bg-background/95 pb-[env(safe-area-inset-bottom)] backdrop-blur md:hidden"
            aria-label="League sections"
        >
            <ul class="grid grid-cols-5">
                <li v-for="s in phonePrimary" :key="s.value">
                    <Link
                        :href="s.href"
                        class="flex flex-col items-center gap-0.5 py-2 text-[11px] font-medium"
                        :class="section === s.value ? 'text-primary' : 'text-muted-foreground'"
                        :aria-current="section === s.value ? 'page' : undefined"
                    >
                        <component :is="s.icon" class="size-5" />
                        {{ s.label }}
                    </Link>
                </li>
                <li>
                    <Sheet v-model:open="moreOpen">
                        <SheetTrigger
                            class="flex w-full flex-col items-center gap-0.5 py-2 text-[11px] font-medium"
                            :class="isMoreActive ? 'text-primary' : 'text-muted-foreground'"
                        >
                            <Ellipsis class="size-5" />
                            More
                        </SheetTrigger>
                        <SheetContent side="bottom" class="gap-0 p-0 pb-[env(safe-area-inset-bottom)]">
                            <SheetHeader class="border-b border-border px-4 py-3">
                                <SheetTitle>More league pages</SheetTitle>
                                <SheetDescription class="sr-only">Other sections of this league</SheetDescription>
                            </SheetHeader>
                            <div class="flex flex-col p-2">
                                <Link
                                    v-for="s in phoneMore"
                                    :key="s.value"
                                    :href="s.href"
                                    class="flex items-center gap-3 rounded-md px-3 py-3 text-sm font-medium"
                                    :class="section === s.value ? 'bg-accent text-accent-foreground' : 'text-foreground hover:bg-accent/60'"
                                >
                                    <component :is="s.icon" class="size-4 text-muted-foreground" />
                                    {{ s.label }}
                                </Link>
                            </div>
                        </SheetContent>
                    </Sheet>
                </li>
            </ul>
        </nav>
    </div>
</template>
