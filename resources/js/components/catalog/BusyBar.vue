<script setup lang="ts">
/**
 * Barra de carga fina sobre una lista mientras llega la página siguiente o el filtro. Ocupa siempre su
 * alto (2 px): no mueve el layout al aparecer.
 */
defineProps<{ active: boolean }>();
</script>

<template>
    <div class="relative h-0.5 overflow-hidden" aria-hidden="true">
        <span
            v-if="active"
            class="busy-bar absolute inset-y-0 left-0 w-1/3 rounded-full bg-brand"
        />
    </div>
</template>

<style scoped>
.busy-bar {
    animation: busy-slide 1.1s cubic-bezier(0.16, 1, 0.3, 1) infinite;
}

@keyframes busy-slide {
    from {
        transform: translateX(-100%);
    }
    to {
        transform: translateX(300%);
    }
}
</style>
