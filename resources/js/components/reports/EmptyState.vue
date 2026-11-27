<script setup lang="ts">
import { Inbox } from 'lucide-vue-next';
import type { Component } from 'vue';

/** Reporte o lista vacía: qué pasa y, si hace falta, qué hacer. */
withDefaults(
    defineProps<{ message: string; hint?: string; icon?: Component }>(),
    { hint: undefined, icon: () => Inbox },
);
</script>

<template>
    <div
        role="status"
        class="flex flex-col items-center gap-3 px-6 py-14 text-center"
    >
        <span
            aria-hidden="true"
            class="grid size-14 place-items-center rounded-full bg-muted text-muted-foreground"
        >
            <component :is="icon" class="size-7" />
        </span>
        <p class="text-base font-semibold text-foreground">{{ message }}</p>
        <p v-if="hint" class="max-w-sm text-sm text-muted-foreground">
            {{ hint }}
        </p>
        <slot />
    </div>
</template>
