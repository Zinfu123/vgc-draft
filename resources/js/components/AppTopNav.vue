<script setup lang="ts">
import AppLogoIcon from '@/components/AppLogoIcon.vue';
import Breadcrumbs from '@/components/Breadcrumbs.vue';
import MobileNavSheet from '@/components/MobileNavSheet.vue';
import NotificationCenter from '@/components/NotificationCenter.vue';
import ReferencesDropdown from '@/components/ReferencesDropdown.vue';
import UserMenu from '@/components/UserMenu.vue';
import { appPrimaryNavItems, isNavItemActive } from '@/config/appNav';
import type { BreadcrumbItem, NotificationCounts, User } from '@/types';
import { Link, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';

const props = withDefaults(defineProps<{ breadcrumbs?: BreadcrumbItem[] }>(), {
    breadcrumbs: () => [],
});

const page = usePage();

const user = computed(() => page.props.auth.user as User);
const notifications = computed(() => (page.props as { notifications?: NotificationCounts | null }).notifications);

/**
 * The trail of where the user is. Pages pass their own breadcrumbs; a single crumb that just repeats a
 * top-level nav link adds nothing, so it is hidden.
 */
const contextTrail = computed(() => {
    if (props.breadcrumbs.length === 0) {
        return [];
    }

    if (props.breadcrumbs.length === 1 && appPrimaryNavItems.some((item) => item.href === props.breadcrumbs[0].href)) {
        return [];
    }

    return props.breadcrumbs;
});

const currentPageTitle = computed(() => contextTrail.value.at(-1)?.title ?? null);
</script>

<template>
    <header class="border-b border-sidebar-border/70 bg-background/85 backdrop-blur">
        <div class="h-0.5 bg-brand-gradient" aria-hidden="true" />
        <div class="flex h-14 items-center gap-2 px-3 sm:px-4 lg:gap-4 lg:px-6">
            <MobileNavSheet />

            <Link
                :href="route('dashboard')"
                class="flex shrink-0 items-center gap-2 rounded-md focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
            >
                <AppLogoIcon class="size-8" />
                <span class="sr-only">Home</span>
            </Link>

            <nav class="hidden items-center gap-1 lg:flex" aria-label="Main">
                <Link
                    v-for="item in appPrimaryNavItems"
                    :key="item.href"
                    :href="item.href"
                    class="rounded-md px-3 py-1.5 text-sm font-medium transition-colors focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                    :class="
                        isNavItemActive(item.href, page.url)
                            ? 'bg-primary/10 text-primary'
                            : 'text-muted-foreground hover:bg-accent/60 hover:text-foreground'
                    "
                    :aria-current="isNavItemActive(item.href, page.url) ? 'page' : undefined"
                >
                    {{ item.title }}
                </Link>
                <ReferencesDropdown />
            </nav>

            <div class="min-w-0 flex-1 lg:hidden">
                <p v-if="currentPageTitle" class="truncate text-sm font-semibold text-foreground">{{ currentPageTitle }}</p>
            </div>
            <div class="hidden flex-1 lg:block" />

            <div class="flex shrink-0 items-center gap-1">
                <slot />
                <NotificationCenter :notifications="notifications" />
                <UserMenu :user="user" />
            </div>
        </div>

        <div v-if="contextTrail.length > 1" class="hidden border-t border-sidebar-border/50 px-6 py-1.5 lg:block">
            <Breadcrumbs :breadcrumbs="contextTrail" />
        </div>
    </header>
</template>
