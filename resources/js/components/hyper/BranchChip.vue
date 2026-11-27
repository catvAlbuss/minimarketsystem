<script setup lang="ts">
/** Sede con su tinta de ruta: el mismo color la identifica en toda la app. */
defineProps<{ name: string; ink: string }>();
</script>

<template>
    <span
        class="inline-flex items-center gap-1.5 rounded-md bg-secondary px-2 py-0.5 text-sm font-semibold text-secondary-foreground"
    >
        <span
            aria-hidden="true"
            class="size-2.5 rounded-sm"
            :style="{ background: ink }"
        />
        {{ name }}
    </span>
</template>
