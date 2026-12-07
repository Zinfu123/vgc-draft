import type { NavMainGroup } from '@/types';
import { BarChart3, BookOpen, CalendarDays, ClipboardList, LayoutDashboard, LayoutList, Shield, Trophy } from 'lucide-vue-next';

export const appNavGroups: NavMainGroup[] = [
    {
        label: 'Home & play',
        items: [
            { title: 'Dashboard', href: '/dashboard', icon: LayoutDashboard },
            { title: 'Calendar', href: '/calendar', icon: CalendarDays },
            { title: 'Leagues', href: '/leagues', icon: Trophy },
            { title: 'Match prep', href: '/match-prep', icon: ClipboardList },
        ],
    },
    {
        label: 'Reference',
        items: [
            { title: 'Pokedex', href: '/pokedex', icon: BookOpen },
            { title: 'Team coverage', href: '/team-coverage', icon: Shield },
            { title: 'Pool templates', href: '/pool-templates', icon: LayoutList },
            { title: 'Usage stats', href: '/usage-stats', icon: BarChart3 },
        ],
    },
];

/** Items shown as icon buttons in the top bar. */
export const appQuickNavItems = appNavGroups[0].items.filter((item) => item.href !== '/match-prep');

/** Items shown in the References dropdown. */
export const appReferenceNavItems = appNavGroups.find((group) => group.label === 'Reference')?.items ?? [];

export const appNavFlatItems = appNavGroups.flatMap((g) => g.items);
