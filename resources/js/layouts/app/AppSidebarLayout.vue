<script setup lang="ts">
import AppTopNav from '@/components/AppTopNav.vue';
import DraftStartedBanner from '@/components/DraftStartedBanner.vue';
import V2PreviewBanner from '@/components/V2PreviewBanner.vue';
import type { BreadcrumbItem } from '@/types';

withDefaults(defineProps<{ breadcrumbs?: BreadcrumbItem[] }>(), {
    breadcrumbs: () => [],
});
</script>

<template>
    <div class="flex min-h-screen w-full flex-col">
        <AppTopNav :breadcrumbs="breadcrumbs">
            <slot name="nav" />
        </AppTopNav>
        <V2PreviewBanner />
        <DraftStartedBanner />
        <main class="flex w-full flex-1 flex-col overflow-x-hidden">
            <slot />
        </main>
    </div>
</template>
