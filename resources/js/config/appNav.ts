import type { NavItem, NavMainGroup } from '@/types';
import { BarChart3, BookOpen, CalendarDays, ClipboardList, House, LayoutList, Medal, Shield, Trophy } from 'lucide-vue-next';

/** Main destinations, shown as labelled links in the top bar and the phone menu. */
export const appPrimaryNavItems: NavItem[] = [
    { title: 'Home', href: '/dashboard', icon: House },
    { title: 'Leagues', href: '/leagues', icon: Trophy },
    { title: 'Calendar', href: '/calendar', icon: CalendarDays },
    { title: 'Match prep', href: '/match-prep', icon: ClipboardList },
];

/** Look-up tools, shown in the Reference dropdown and the phone menu. */
export const appReferenceNavItems: NavItem[] = [
    { title: 'Pokédex', href: '/pokedex', icon: BookOpen },
    { title: 'Usage stats', href: '/usage-stats', icon: BarChart3 },
    { title: 'Coach records', href: '/coaches', icon: Medal },
    { title: 'Team coverage', href: '/team-coverage', icon: Shield },
    { title: 'Pool templates', href: '/pool-templates', icon: LayoutList },
];

export const appNavGroups: NavMainGroup[] = [
    { label: 'Home & play', items: appPrimaryNavItems },
    { label: 'Reference', items: appReferenceNavItems },
];

export const appNavFlatItems = appNavGroups.flatMap((g) => g.items);

/**
 * Whether a nav link should show as current for the given page URL.
 */
export function isNavItemActive(href: string, url: string): boolean {
    const path = url.split('?')[0];

    if (href === '/dashboard') {
        return path === '/dashboard';
    }

    return path === href || path.startsWith(`${href}/`);
}
