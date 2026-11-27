<script setup lang="ts">
import { computed } from 'vue';
import { formatMoney } from '@/lib/format';

/**
 * Ingresos por día en columnas (HTML, sin librerías). El día más alto va en el color de la marca
 * fuerte; los demás, en la marca suave. Cada columna lleva su cifra para lectores de pantalla.
 */
export type DayBar = { date: string; value: number; count: number };

const props = defineProps<{ days: DayBar[] }>();

const max = computed(() => Math.max(...props.days.map((d) => d.value), 0));
const best = computed(() =>
    props.days.reduce<DayBar | null>(
        (top, day) => (top === null || day.value > top.value ? day : top),
        null,
    ),
);

const shortDay = (isoDate: string) => {
    const [year, month, day] = isoDate.slice(0, 10).split('-').map(Number);

    return new Date(year, month - 1, day).toLocaleDateString('es-PE', {
        day: 'numeric',
        month: 'short',
    });
};

/** Etiquetas del eje: primera, última y algunas intermedias. */
const labelEvery = computed(() =>
    Math.max(Math.ceil(props.days.length / 7), 1),
);
</script>

<template>
    <figure class="px-4 pt-4 pb-3 sm:px-5">
        <figcaption class="sr-only">
            Ingresos por día del período. Día más alto:
            {{
                best
                    ? `${shortDay(best.date)}, ${formatMoney(best.value)}`
                    : '—'
            }}.
        </figcaption>
        <div class="relative h-48 sm:h-60">
            <div
                aria-hidden="true"
                class="absolute inset-x-0 top-0 border-t border-dashed border-border"
            />
            <span
                aria-hidden="true"
                class="absolute top-1 right-0 bg-card pl-1 text-xs text-muted-foreground tabular-nums"
                >{{ formatMoney(max) }}</span
            >
            <ol
                class="absolute inset-0 flex items-end gap-px border-b border-border sm:gap-0.5"
            >
                <li
                    v-for="day in days"
                    :key="day.date"
                    class="group relative flex h-full min-w-0 flex-1 items-end"
                >
                    <span
                        class="block w-full rounded-t-[2px] transition-[height] duration-500 ease-out"
                        :class="
                            best && day.date === best.date
                                ? 'bg-brand'
                                : 'bg-brand/45 group-hover:bg-brand/70'
                        "
                        :style="{
                            height:
                                max > 0
                                    ? `${Math.max((day.value / max) * 100, day.value > 0 ? 1.5 : 0)}%`
                                    : '0%',
                        }"
                        :title="`${shortDay(day.date)}: ${formatMoney(day.value)} (${day.count} ventas)`"
                    />
                    <span class="sr-only"
                        >{{ shortDay(day.date) }}: {{ formatMoney(day.value) }},
                        {{ day.count }} ventas</span
                    >
                </li>
            </ol>
        </div>
        <ol
            aria-hidden="true"
            class="mt-1.5 flex gap-px text-xs text-muted-foreground tabular-nums sm:gap-0.5"
        >
            <li
                v-for="(day, index) in days"
                :key="day.date"
                class="min-w-0 flex-1 overflow-visible text-center whitespace-nowrap"
            >
                <span
                    v-if="
                        index % labelEvery === 0 ||
                        (index === days.length - 1 &&
                            index % labelEvery >= labelEvery / 2)
                    "
                    >{{ shortDay(day.date) }}</span
                >
            </li>
        </ol>
    </figure>
</template>
