<script setup lang="ts">
import type { Component } from 'vue';

/**
 * Estado de un registro con color, icono y texto (nunca solo color). El texto va siempre en el color
 * de primer plano para mantener contraste AA en claro y oscuro; la tinta está en el fondo y el icono.
 */
withDefaults(
    defineProps<{
        label: string;
        tone?: 'ok' | 'warn' | 'danger' | 'muted' | 'now' | 'brand';
        icon?: Component;
    }>(),
    { tone: 'muted', icon: undefined },
);

const tones = {
    ok: { box: 'bg-success/12 ring-success/30', icon: 'text-success' },
    warn: { box: 'bg-warning/15 ring-warning/40', icon: 'text-warning' },
    danger: {
        box: 'bg-destructive/12 ring-destructive/35',
        icon: 'text-destructive',
    },
    muted: { box: 'bg-muted ring-border', icon: 'text-muted-foreground' },
    now: { box: 'bg-now ring-now', icon: 'text-now-foreground' },
    brand: { box: 'bg-brand/12 ring-brand/30', icon: 'text-brand' },
} as const;
</script>

<template>
    <span
        class="inline-flex items-center gap-1.5 rounded-md px-2 py-0.5 text-sm font-semibold whitespace-nowrap ring-1 ring-inset"
        :class="[
            tones[tone].box,
            tone === 'now' ? 'text-now-foreground' : 'text-foreground',
        ]"
    >
        <component
            :is="icon"
            v-if="icon"
            aria-hidden="true"
            class="size-4 shrink-0"
            :class="tones[tone].icon"
        />
        {{ label }}
    </span>
</template>
