<script setup lang="ts">
import { onBeforeUnmount, onMounted, ref } from 'vue';

/** Hora y fecha de Lima, actualizadas cada 15 s (la caja trabaja contra el reloj). */
const now = ref(new Date());
let timer: ReturnType<typeof setInterval> | undefined;
onMounted(() => (timer = setInterval(() => (now.value = new Date()), 15000)));
onBeforeUnmount(() => clearInterval(timer));

const time = () =>
    now.value.toLocaleTimeString('es-PE', {
        hour: '2-digit',
        minute: '2-digit',
        timeZone: 'America/Lima',
    });
const day = () =>
    now.value.toLocaleDateString('es-PE', {
        weekday: 'short',
        day: 'numeric',
        month: 'short',
        timeZone: 'America/Lima',
    });
</script>

<template>
    <time
        :datetime="now.toISOString()"
        class="grid text-right leading-tight"
        aria-live="off"
    >
        <span class="plate-title text-xl tabular-nums">{{ time() }}</span>
        <span class="text-xs text-muted-foreground capitalize">{{
            day()
        }}</span>
    </time>
</template>
