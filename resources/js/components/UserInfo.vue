<script setup lang="ts">
import { computed } from 'vue';
import { Avatar, AvatarFallback, AvatarImage } from '@/components/ui/avatar';
import { useInitials } from '@/composables/useInitials';
import type { User } from '@/types';

type Props = {
    user: User;
    showEmail?: boolean;
};

const props = withDefaults(defineProps<Props>(), {
    showEmail: false,
});

const { getInitials } = useInitials();

const showAvatar = computed(
    () => props.user.avatar && props.user.avatar !== '',
);
</script>

<template>
    <Avatar
        class="h-9 w-9 overflow-hidden rounded-md"
    >
        <AvatarImage
            v-if="showAvatar"
            :src="user.avatar!"
            :alt="`Foto de ${user.name}`"
        />
        <AvatarFallback
            class="rounded-md bg-now font-semibold text-now-foreground"
        >
            {{ getInitials(user.name) }}
        </AvatarFallback>
    </Avatar>

    <div class="grid flex-1 text-left text-sm leading-tight">
        <span
            class="truncate font-semibold"
            >{{ user.name }}</span
        >
        <span
            v-if="showEmail"
            class="truncate text-xs opacity-70"
            >{{ user.email }}</span
        >
    </div>
</template>
