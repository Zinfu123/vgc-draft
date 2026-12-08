<script setup lang="ts">
import { computed, ref, watch } from 'vue';

const props = withDefaults(
    defineProps<{
        name: string;
        logo?: string | null;
        /** Tailwind size classes, e.g. "size-10". */
        sizeClass?: string;
    }>(),
    { logo: null, sizeClass: 'size-10' },
);

const failed = ref(false);
watch(
    () => props.logo,
    () => {
        failed.value = false;
    },
);

const initial = computed(() => props.name.trim().charAt(0).toUpperCase() || '?');
</script>

<template>
    <img
        v-if="props.logo && !failed"
        :src="props.logo"
        alt=""
        class="shrink-0 rounded-full bg-muted object-cover ring-1 ring-border"
        :class="props.sizeClass"
        @error="failed = true"
    />
    <span
        v-else
        class="flex shrink-0 items-center justify-center rounded-full bg-primary/10 font-display font-semibold text-primary ring-1 ring-primary/20"
        :class="props.sizeClass"
        aria-hidden="true"
        >{{ initial }}</span
    >
</template>
