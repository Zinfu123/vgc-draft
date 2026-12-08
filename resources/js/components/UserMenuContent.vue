<script setup lang="ts">
import UserInfo from '@/components/UserInfo.vue';
import { DropdownMenuGroup, DropdownMenuItem, DropdownMenuLabel, DropdownMenuSeparator } from '@/components/ui/dropdown-menu';
import type { User } from '@/types';
import { Link, router, usePage } from '@inertiajs/vue3';
import { LayoutList, LogOut, MessageSquarePlus, Settings } from 'lucide-vue-next';
import { computed } from 'vue';

interface Props {
    user: User;
}

const handleLogout = () => {
    router.flushAll();
};

defineProps<Props>();

const page = usePage();
const feedbackUrl = computed(() => (page.props as { feedbackUrl?: string | null }).feedbackUrl ?? null);
const isSiteAdmin = computed(() => Boolean((page.props.auth as { isSiteAdmin?: boolean } | undefined)?.isSiteAdmin));
</script>

<template>
    <DropdownMenuLabel class="p-0 font-normal">
        <div class="flex items-center gap-2 px-1 py-1.5 text-left text-sm">
            <UserInfo :user="user" :show-email="true" />
        </div>
    </DropdownMenuLabel>
    <DropdownMenuSeparator />
    <DropdownMenuGroup>
        <DropdownMenuItem :as-child="true">
            <Link class="block w-full" :href="route('profile.edit')" prefetch as="button">
                <Settings class="mr-2 h-4 w-4" />
                Settings
            </Link>
        </DropdownMenuItem>
        <DropdownMenuItem v-if="feedbackUrl" :as-child="true">
            <a class="block w-full" :href="feedbackUrl" target="_blank" rel="noopener noreferrer">
                <MessageSquarePlus class="mr-2 h-4 w-4" />
                Send feedback
            </a>
        </DropdownMenuItem>
    </DropdownMenuGroup>
    <template v-if="isSiteAdmin">
        <DropdownMenuSeparator />
        <DropdownMenuLabel class="text-xs font-semibold tracking-wider text-muted-foreground uppercase">Site admin</DropdownMenuLabel>
        <DropdownMenuItem :as-child="true">
            <Link class="block w-full" :href="route('pool-templates.manage')" as="button">
                <LayoutList class="mr-2 h-4 w-4" />
                Manage pool templates
            </Link>
        </DropdownMenuItem>
    </template>
    <DropdownMenuSeparator />
    <DropdownMenuItem :as-child="true">
        <Link class="block w-full" method="post" :href="route('logout')" @click="handleLogout" as="button">
            <LogOut class="mr-2 h-4 w-4" />
            Log out
        </Link>
    </DropdownMenuItem>
</template>
