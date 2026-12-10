<script setup lang="ts">
import { type AppPageProps } from '@/types';
import { Link, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';

const page = usePage<AppPageProps>();
const devTools = computed(() => page.props.devTools ?? null);
</script>

<template>
    <div
        v-if="devTools"
        class="flex items-center justify-center gap-2 bg-amber-100 px-4 py-1 text-xs text-amber-900 dark:bg-amber-950 dark:text-amber-200"
        data-testid="dev-tools-banner"
    >
        <span v-if="devTools.isTestUser">Dev test coach: {{ page.props.auth.user?.name }}</span>
        <span v-else>Dev tools unlocked</span>
        <Link :href="route('dev-tools.index')" class="font-semibold underline">Switch user</Link>
    </div>
</template>
