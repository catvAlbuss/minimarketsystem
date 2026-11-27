<script setup lang="ts">
/** Cifra del período dentro de la franja de resumen (la primera es la principal). */
defineProps<{ label: string; value: string; hint?: string }>();
</script>

<template>
    <div
        class="flex items-baseline justify-between gap-3 px-4 py-3 sm:block sm:px-5 sm:py-4"
    >
        <p class="text-sm font-medium text-muted-foreground">
            {{ label }}
        </p>
        <div class="text-right sm:mt-1.5 sm:text-left">
            <p class="figure-poster text-3xl text-foreground sm:text-4xl">
                {{ value }}
            </p>
            <p v-if="hint" class="mt-1 text-sm text-muted-foreground">
                {{ hint }}
            </p>
        </div>
    </div>
</template>
