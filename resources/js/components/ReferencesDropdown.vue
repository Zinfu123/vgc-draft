<script setup lang="ts">
import { DropdownMenu, DropdownMenuContent, DropdownMenuItem, DropdownMenuTrigger } from '@/components/ui/dropdown-menu';
import { appReferenceNavItems, isNavItemActive } from '@/config/appNav';
import { Link, usePage } from '@inertiajs/vue3';
import { ChevronDown } from 'lucide-vue-next';
import { computed } from 'vue';

const page = usePage();

const isReferencePage = computed(() => appReferenceNavItems.some((item) => isNavItemActive(item.href, page.url)));
</script>

<template>
    <DropdownMenu>
        <DropdownMenuTrigger
            class="inline-flex cursor-pointer items-center gap-1 rounded-md px-3 py-1.5 text-sm font-medium transition-colors focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
            :class="isReferencePage ? 'bg-accent text-accent-foreground' : 'text-muted-foreground hover:bg-accent/60 hover:text-foreground'"
        >
            Reference
            <ChevronDown class="size-3.5" />
        </DropdownMenuTrigger>

        <DropdownMenuContent align="start" class="w-52">
            <DropdownMenuItem v-for="item in appReferenceNavItems" :key="item.href" as-child>
                <Link :href="item.href" class="flex w-full items-center gap-2">
                    <component :is="item.icon" class="size-4 text-muted-foreground" />
                    <span>{{ item.title }}</span>
                </Link>
            </DropdownMenuItem>
        </DropdownMenuContent>
    </DropdownMenu>
</template>
