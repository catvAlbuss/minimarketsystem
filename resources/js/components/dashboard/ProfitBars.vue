<script setup lang="ts">
import { computed, ref } from 'vue';
import { formatMoney } from '@/lib/format';

/**
 * Ganancia neta de cada día: la barra sube si se ganó y baja si se perdió, desde la misma línea de
 * base. Hoy va marcado en el amarillo "ahora". Cada barra es enfocable y dice su cifra completa.
 */
type Day = {
    date: string;
    revenue: number;
    cost: number;
    expenses: number;
    net: number;
};

const props = defineProps<{ days: Day[] }>();

const today = new Date().toISOString().slice(0, 10);
const selected = ref<Day | null>(null);

const scale = computed(() =>
    Math.max(1, ...props.days.map((day) => Math.abs(day.net))),
);
const hasLoss = computed(() => props.days.some((day) => day.net < 0));

const dayLabel = (iso: string) => {
    const [y, m, d] = iso.split('-').map(Number);

    return new Date(y, m - 1, d).toLocaleDateString('es-PE', {
        weekday: 'short',
        day: 'numeric',
    });
};

const shown = computed(() => selected.value ?? props.days.at(-1) ?? null);
</script>

<template>
    <div>
        <div
            class="grid h-44 grid-flow-col items-stretch gap-1.5 sm:gap-2"
            role="list"
            aria-label="Ganancia de cada día"
        >
            <button
                v-for="day in days"
                :key="day.date"
                type="button"
                role="listitem"
                class="group relative flex flex-col rounded-sm outline-none focus-visible:ring-2 focus-visible:ring-ring"
                :aria-label="`${dayLabel(day.date)}: ${day.net >= 0 ? 'ganancia' : 'pérdida'} de ${formatMoney(Math.abs(day.net))}`"
                @mouseenter="selected = day"
                @focus="selected = day"
                @mouseleave="selected = null"
            >
                <!-- mitad de ganancia -->
                <span
                    class="flex flex-1 items-end"
                    :class="hasLoss ? '' : 'basis-full'"
                >
                    <span
                        v-if="day.net > 0"
                        class="w-full rounded-t-sm transition-[height] duration-500 ease-out"
                        :class="
                            day.date === today
                                ? 'bg-now'
                                : 'bg-route-green group-hover:brightness-110'
                        "
                        :style="{ height: `${(day.net / scale) * 100}%` }"
                    />
                </span>
                <span aria-hidden="true" class="h-px w-full bg-border" />
                <!-- mitad de pérdida -->
                <span v-if="hasLoss" class="flex flex-1 items-start">
                    <span
                        v-if="day.net < 0"
                        class="w-full rounded-b-sm bg-route-red transition-[height] duration-500 ease-out"
                        :style="{
                            height: `${(Math.abs(day.net) / scale) * 100}%`,
                        }"
                    />
                </span>
            </button>
        </div>
        <div
            class="mt-2 grid grid-flow-col gap-1.5 text-center text-[0.7rem] text-muted-foreground sm:gap-2"
            aria-hidden="true"
        >
            <span
                v-for="day in days"
                :key="day.date"
                :class="day.date === today ? 'font-bold text-foreground' : ''"
                >{{ dayLabel(day.date).split(' ')[1] }}</span
            >
        </div>

        <p
            v-if="shown"
            class="mt-3 flex flex-wrap items-baseline gap-x-3 gap-y-1 text-sm"
            aria-live="polite"
        >
            <span class="font-semibold text-foreground capitalize">{{
                dayLabel(shown.date)
            }}</span>
            <span
                class="figure-poster text-xl"
                :class="shown.net >= 0 ? 'text-success' : 'text-destructive'"
            >
                {{ shown.net >= 0 ? 'Ganó' : 'Perdió' }}
                {{ formatMoney(Math.abs(shown.net)) }}
            </span>
            <span class="text-muted-foreground"
                >vendió {{ formatMoney(shown.revenue) }} · costo
                {{ formatMoney(shown.cost) }} · gastos
                {{ formatMoney(shown.expenses) }}</span
            >
        </p>
    </div>
</template>
