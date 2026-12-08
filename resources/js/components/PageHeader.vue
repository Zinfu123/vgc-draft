<script setup lang="ts">
import type { Component } from 'vue';

withDefaults(
    defineProps<{
        title: string;
        eyebrow?: string;
        description?: string;
        icon?: Component;
        /** Heading level: h1 for a page's own title, h2 when it sits inside another page shell. */
        as?: 'h1' | 'h2';
    }>(),
    { as: 'h1' },
);
</script>

<template>
    <header class="flex flex-col gap-4 sm:flex-row sm:items-end sm:justify-between">
        <div class="min-w-0 space-y-2">
            <p v-if="eyebrow" class="flex items-center gap-2 text-xs font-semibold tracking-[0.2em] text-primary uppercase">
                <component :is="icon" v-if="icon" class="size-3.5" aria-hidden="true" />
                {{ eyebrow }}
            </p>
            <component :is="as" class="text-2xl font-bold tracking-tight text-balance sm:text-3xl">{{ title }}</component>
            <div v-if="description || $slots.default" class="max-w-2xl text-sm text-muted-foreground sm:text-base">
                <slot>{{ description }}</slot>
            </div>
        </div>
        <div v-if="$slots.actions" class="flex shrink-0 flex-wrap items-center gap-2">
            <slot name="actions" />
        </div>
    </header>
</template>
