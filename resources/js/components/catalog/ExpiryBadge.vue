<script setup lang="ts">
import { CalendarClock, CalendarX } from 'lucide-vue-next';
import { computed } from 'vue';
import StateBadge from './StateBadge.vue';

/** Fecha de vencimiento: vencido o por vencer (7 días) se marcan con color, icono y texto. */
const props = defineProps<{ date: string | null | undefined }>();

const DAY = 24 * 60 * 60 * 1000;

const parsed = computed(() => {
    if (!props.date) {
        return null;
    }
    const [year, month, day] = props.date.slice(0, 10).split('-').map(Number);
    const date = new Date(year, month - 1, day);

    return Number.isNaN(date.getTime()) ? null : date;
});

const daysLeft = computed(() => {
    if (!parsed.value) {
        return null;
    }
    const today = new Date();
    today.setHours(0, 0, 0, 0);

    return Math.round((parsed.value.getTime() - today.getTime()) / DAY);
});

const label = computed(() =>
    parsed.value
        ? parsed.value.toLocaleDateString('es-PE', {
              day: '2-digit',
              month: 'short',
              year: 'numeric',
          })
        : '—',
);
</script>

<template>
    <StateBadge
        v-if="daysLeft !== null && daysLeft < 0"
        tone="danger"
        :icon="CalendarX"
        :label="`Vencido ${label}`"
    />
    <StateBadge
        v-else-if="daysLeft !== null && daysLeft <= 7"
        tone="warn"
        :icon="CalendarClock"
        :label="daysLeft === 0 ? 'Vence hoy' : `Vence en ${daysLeft} d`"
    />
    <span v-else class="whitespace-nowrap text-muted-foreground tabular-nums">{{
        label
    }}</span>
</template>
