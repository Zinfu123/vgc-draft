<script setup lang="ts">
import type { Component } from 'vue';

defineProps<{
    message?: string;
    /** Alias of message, for callers that pass a title + description pair. */
    description?: string;
    title?: string;
    icon?: Component;
}>();
</script>

<template>
    <div class="flex flex-col items-center justify-center gap-2 rounded-xl border border-dashed border-border bg-card/40 px-6 py-8 text-center">
        <span v-if="icon" class="flex size-10 items-center justify-center rounded-full bg-primary/10 text-primary">
            <component :is="icon" class="size-5" aria-hidden="true" />
        </span>
        <p v-if="title" class="text-sm font-semibold text-foreground">{{ title }}</p>
        <p v-if="message || description" class="max-w-sm text-sm text-muted-foreground">{{ message ?? description }}</p>
        <div v-if="$slots.default" class="mt-2">
            <slot />
        </div>
    </div>
</template>
