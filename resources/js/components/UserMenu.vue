<script setup lang="ts">
import { Avatar, AvatarFallback, AvatarImage } from '@/components/ui/avatar';
import { DropdownMenu, DropdownMenuContent, DropdownMenuTrigger } from '@/components/ui/dropdown-menu';
import UserMenuContent from '@/components/UserMenuContent.vue';
import { useInitials } from '@/composables/useInitials';
import type { User } from '@/types';
import { computed } from 'vue';

const props = defineProps<{ user: User }>();

const { getInitials } = useInitials();

const avatarSrc = computed(() => {
    if (props.user.avatar && props.user.avatar !== '') {
        return props.user.avatar;
    }
    return props.user.discord_avatar_url || null;
});
</script>

<template>
    <DropdownMenu>
        <DropdownMenuTrigger
            class="inline-flex h-9 w-9 cursor-pointer items-center justify-center rounded-full focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
        >
            <Avatar class="size-8 overflow-hidden rounded-full">
                <AvatarImage v-if="avatarSrc" :src="avatarSrc" :alt="user.name" />
                <AvatarFallback class="rounded-full bg-neutral-200 text-xs font-semibold text-black dark:bg-neutral-700 dark:text-white">
                    {{ getInitials(user.name) }}
                </AvatarFallback>
            </Avatar>
            <span class="sr-only">Account menu</span>
        </DropdownMenuTrigger>

        <DropdownMenuContent align="end" class="w-56">
            <UserMenuContent :user="user" />
        </DropdownMenuContent>
    </DropdownMenu>
</template>
