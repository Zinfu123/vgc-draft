<script setup lang="ts">
import { typeStyle } from '@/components/coverage/coverageTypes';
import { normalizeTypeName } from '@/lib/typeEffectiveness';

defineProps<{
    type: string;
    size?: 'xs' | 'sm';
}>();
</script>

<template>
    <span
        v-if="normalizeTypeName(type)"
        class="inline-flex shrink-0 items-center rounded font-semibold text-white"
        :class="size === 'sm' ? 'px-1.5 py-0.5 text-xs' : 'px-1 py-px text-[10px] leading-tight'"
        :style="typeStyle(type)"
        ><slot>{{ type }}</slot></span
    >
</template>
