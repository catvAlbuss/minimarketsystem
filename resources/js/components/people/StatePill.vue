<script setup lang="ts">
import { computed } from 'vue';

/** Estado activo / inactivo con punto de color y texto (el color nunca va solo). */
const props = defineProps<{ state: string }>();

const isActive = computed(() => props.state === 'active');
</script>

<template>
    <span
        class="inline-flex items-center gap-1.5 text-sm font-medium"
        :class="isActive ? 'text-foreground' : 'text-muted-foreground'"
    >
        <span
            aria-hidden="true"
            class="size-2 rounded-full"
            :class="isActive ? 'bg-success' : 'bg-muted-foreground/50'"
        />
        {{ isActive ? 'Activo' : 'Inactivo' }}
    </span>
</template>
