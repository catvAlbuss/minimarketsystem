<script setup lang="ts">
import type { Component } from 'vue';

/** Lista vacía: qué pasa y qué hacer ahora (la acción va en el slot). */
defineProps<{ icon: Component; title: string; text?: string }>();
</script>

<template>
    <div
        class="flex flex-col items-center gap-3 px-6 py-14 text-center"
        role="status"
    >
        <span
            class="grid size-14 place-items-center rounded-full bg-muted text-muted-foreground"
            aria-hidden="true"
        >
            <component :is="icon" class="size-7" />
        </span>
        <p class="plate-title text-xl text-foreground">{{ title }}</p>
        <p v-if="text" class="max-w-sm text-base text-muted-foreground">
            {{ text }}
        </p>
        <div v-if="$slots.default" class="mt-1">
            <slot />
        </div>
    </div>
</template>
