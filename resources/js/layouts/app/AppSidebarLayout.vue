<script setup lang="ts">
import AppTopNav from '@/components/AppTopNav.vue';
import DevToolsBanner from '@/components/DevToolsBanner.vue';
import DraftStartedBanner from '@/components/DraftStartedBanner.vue';
import type { BreadcrumbItem } from '@/types';

withDefaults(defineProps<{ breadcrumbs?: BreadcrumbItem[] }>(), {
    breadcrumbs: () => [],
});
</script>

<template>
    <div class="flex min-h-screen w-full flex-col">
        <DevToolsBanner />
        <AppTopNav :breadcrumbs="breadcrumbs">
            <slot name="nav" />
        </AppTopNav>
        <DraftStartedBanner />
        <!-- overflow-x-clip (not hidden) so position: sticky inside pages keeps working. -->
        <main class="flex w-full flex-1 flex-col overflow-x-clip">
            <slot />
        </main>
    </div>
</template>
