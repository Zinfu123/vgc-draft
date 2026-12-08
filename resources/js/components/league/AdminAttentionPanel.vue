<script setup lang="ts">
import { Skeleton } from '@/components/ui/skeleton';
import { Deferred, Link } from '@inertiajs/vue3';
import { CircleAlert, CircleCheck, Info } from 'lucide-vue-next';

export interface AttentionItem {
    key: string;
    severity: 'warning' | 'info';
    message: string;
    count: number;
    action: { label: string; href: string } | null;
}

defineProps<{ items?: AttentionItem[] }>();
</script>

<template>
    <section class="flex flex-col gap-3" aria-labelledby="needs-attention-heading">
        <h2 id="needs-attention-heading" class="text-xl font-semibold">Needs attention</h2>

        <Deferred data="attentionItems">
            <template #fallback>
                <div class="flex flex-col gap-2">
                    <Skeleton class="h-12 w-full animate-pulse" />
                    <Skeleton class="h-12 w-full animate-pulse" />
                </div>
            </template>

            <div
                v-if="!items || items.length === 0"
                class="flex items-center gap-2 rounded-lg border border-green-200 bg-green-50 px-4 py-3 text-sm text-green-800 dark:border-green-800 dark:bg-green-950/40 dark:text-green-300"
            >
                <CircleCheck class="size-4 shrink-0" />
                All clear. Nothing needs an admin right now.
            </div>

            <ul v-else class="flex flex-col gap-2">
                <li
                    v-for="item in items"
                    :key="item.key"
                    class="flex flex-col gap-2 rounded-lg border px-4 py-3 text-sm sm:flex-row sm:items-center sm:justify-between"
                    :class="
                        item.severity === 'warning'
                            ? 'border-amber-200 bg-amber-50 text-amber-900 dark:border-amber-800 dark:bg-amber-950/40 dark:text-amber-200'
                            : 'border-border bg-muted/40 text-foreground'
                    "
                >
                    <span class="flex items-start gap-2">
                        <CircleAlert v-if="item.severity === 'warning'" class="mt-0.5 size-4 shrink-0" />
                        <Info v-else class="mt-0.5 size-4 shrink-0 text-muted-foreground" />
                        {{ item.message }}
                    </span>
                    <Link v-if="item.action" :href="item.action.href" class="shrink-0 font-medium underline underline-offset-4 hover:no-underline">
                        {{ item.action.label }}
                    </Link>
                </li>
            </ul>
        </Deferred>
    </section>
</template>
