<script setup lang="ts">
import AppLogo from '@/components/AppLogo.vue';
import { Sheet, SheetContent, SheetDescription, SheetHeader, SheetTitle, SheetTrigger } from '@/components/ui/sheet';
import { appPrimaryNavItems, appReferenceNavItems, isNavItemActive } from '@/config/appNav';
import { Link, router, usePage } from '@inertiajs/vue3';
import { Menu } from 'lucide-vue-next';
import { onBeforeUnmount, ref } from 'vue';

const page = usePage();
const isOpen = ref(false);

const groups = [
    { label: 'Play', items: appPrimaryNavItems },
    { label: 'Reference', items: appReferenceNavItems },
];

const removeNavigateListener = router.on('navigate', () => {
    isOpen.value = false;
});

onBeforeUnmount(() => removeNavigateListener());
</script>

<template>
    <Sheet v-model:open="isOpen">
        <SheetTrigger
            class="inline-flex h-9 w-9 shrink-0 items-center justify-center rounded-md text-muted-foreground transition-colors hover:bg-accent hover:text-accent-foreground focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none lg:hidden"
        >
            <Menu class="size-5" />
            <span class="sr-only">Open menu</span>
        </SheetTrigger>

        <SheetContent side="left" class="flex w-72 flex-col gap-0 p-0">
            <SheetHeader class="border-b border-border px-4 py-3">
                <SheetTitle class="flex items-center">
                    <AppLogo />
                </SheetTitle>
                <SheetDescription class="sr-only">Site navigation</SheetDescription>
            </SheetHeader>

            <nav class="flex flex-1 flex-col gap-4 overflow-y-auto p-3" aria-label="Main">
                <div v-for="group in groups" :key="group.label" class="flex flex-col gap-1">
                    <p class="px-3 text-xs font-semibold tracking-wider text-muted-foreground uppercase">{{ group.label }}</p>
                    <Link
                        v-for="item in group.items"
                        :key="item.href"
                        :href="item.href"
                        class="flex items-center gap-3 rounded-md px-3 py-2.5 text-sm font-medium transition-colors"
                        :class="isNavItemActive(item.href, page.url) ? 'bg-accent text-accent-foreground' : 'text-foreground hover:bg-accent/60'"
                        :aria-current="isNavItemActive(item.href, page.url) ? 'page' : undefined"
                    >
                        <component :is="item.icon" class="size-4 text-muted-foreground" />
                        {{ item.title }}
                    </Link>
                </div>
            </nav>
        </SheetContent>
    </Sheet>
</template>
