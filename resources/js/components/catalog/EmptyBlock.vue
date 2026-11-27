<script setup lang="ts">
import type { Component } from 'vue';

/** Estado vacío o de error de una lista: qué pasa y qué hacer, con la acción a mano. */
withDefaults(
    defineProps<{
        title: string;
        text?: string;
        icon?: Component;
        tone?: 'muted' | 'danger';
    }>(),
    { text: '', icon: undefined, tone: 'muted' },
);
</script>

<template>
    <div
        class="flex flex-col items-center gap-3 px-6 py-12 text-center"
        :role="tone === 'danger' ? 'alert' : undefined"
    >
        <component
            :is="icon"
            v-if="icon"
            aria-hidden="true"
            class="size-10"
            :class="
                tone === 'danger' ? 'text-destructive' : 'text-muted-foreground'
            "
            :stroke-width="1.5"
        />
        <p class="plate-title text-xl text-foreground">{{ title }}</p>
        <p v-if="text" class="max-w-prose text-sm text-muted-foreground">
            {{ text }}
        </p>
        <div
            v-if="$slots.default"
            class="mt-1 flex flex-wrap justify-center gap-2"
        >
            <slot />
        </div>
    </div>
</template>
