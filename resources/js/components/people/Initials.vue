<script setup lang="ts">
import { computed } from 'vue';
import { getInitials } from '@/composables/useInitials';

/** Iniciales de una persona o empresa, sobre la tinta de la marca (o de su sede). */
const props = withDefaults(defineProps<{ name: string; ink?: string }>(), {
    ink: 'var(--brand)',
});

const initials = computed(() => getInitials(props.name) || '?');
</script>

<template>
    <span
        aria-hidden="true"
        class="plate-title grid size-10 shrink-0 place-items-center rounded-full text-base"
        :style="{
            background: `color-mix(in oklch, ${ink} 16%, var(--card))`,
            color: `color-mix(in oklch, ${ink} 70%, var(--foreground))`,
        }"
    >
        {{ initials }}
    </span>
</template>
