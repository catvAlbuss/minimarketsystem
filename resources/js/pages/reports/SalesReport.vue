<script setup lang="ts">
import { ReceiptText } from 'lucide-vue-next';
import { computed } from 'vue';
import DayBars from '@/components/reports/DayBars.vue';
import EmptyState from '@/components/reports/EmptyState.vue';
import ReportLayout from '@/components/reports/ReportLayout.vue';
import StatCard from '@/components/reports/StatCard.vue';
import { formatDay, formatInteger, formatMoney, toNumber } from '@/lib/format';
import reports from '@/routes/reports';

type DayRow = { date: string; count: number | string; total: number | string };

const props = defineProps<{
    salesByDay: DayRow[];
    period: { from: string; to: string };
}>();

const totals = computed(() => {
    const revenue = props.salesByDay.reduce(
        (sum, row) => sum + toNumber(row.total),
        0,
    );
    const count = props.salesByDay.reduce(
        (sum, row) => sum + toNumber(row.count),
        0,
    );

    return { revenue, count, average: count > 0 ? revenue / count : 0 };
});

const days = computed(() =>
    [...props.salesByDay]
        .sort((a, b) => a.date.localeCompare(b.date))
        .map((row) => ({
            date: row.date,
            value: toNumber(row.total),
            count: toNumber(row.count),
        })),
);

const bestDay = computed(() =>
    days.value.reduce<(typeof days.value)[number] | null>(
        (top, day) => (top === null || day.value > top.value ? day : top),
        null,
    ),
);

// La tabla muestra primero lo más reciente.
const rows = computed(() => [...days.value].reverse());
</script>

<template>
    <ReportLayout
        title="Ventas por día"
        description="Cuánto vendiste cada día. No cuenta pedidos rechazados ni expirados."
        :period="props.period"
        :href="reports.sales.url()"
    >
        <template #stats>
            <StatCard label="Ingresos" :value="formatMoney(totals.revenue)" />
            <StatCard label="Ventas" :value="formatInteger(totals.count)" />
            <StatCard
                label="Ticket promedio"
                :value="formatMoney(totals.average)"
                hint="Lo que gasta un cliente por compra"
            />
        </template>

        <EmptyState
            v-if="salesByDay.length === 0"
            :icon="ReceiptText"
            message="No hubo ventas en este período."
            hint="Elige otro período o registra una venta en la caja."
        />
        <template v-else>
            <div
                class="flex flex-wrap items-baseline justify-between gap-2 border-b border-border px-4 py-3 sm:px-5"
            >
                <h2 class="plate-title text-lg text-foreground">
                    Ingresos por día
                </h2>
                <p v-if="bestDay" class="text-sm text-muted-foreground">
                    Mejor día:
                    <strong class="font-semibold text-foreground capitalize">{{
                        formatDay(bestDay.date)
                    }}</strong>
                    con
                    <strong
                        class="font-semibold text-foreground tabular-nums"
                        >{{ formatMoney(bestDay.value) }}</strong
                    >
                </p>
            </div>

            <DayBars :days="days" />

            <h2
                class="plate-title border-t border-border px-4 pt-4 pb-2 text-lg text-foreground sm:px-5"
            >
                Detalle
            </h2>
            <table class="w-full text-base">
                <thead
                    class="border-b border-border bg-muted/50 text-left text-sm text-muted-foreground"
                >
                    <tr>
                        <th
                            scope="col"
                            class="px-4 py-2.5 font-semibold sm:px-5"
                        >
                            Día
                        </th>
                        <th
                            scope="col"
                            class="px-4 py-2.5 text-right font-semibold"
                        >
                            Ventas
                        </th>
                        <th
                            scope="col"
                            class="px-4 py-2.5 text-right font-semibold sm:px-5"
                        >
                            Total
                        </th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-border">
                    <tr v-for="row in rows" :key="row.date">
                        <td class="px-4 py-2.5 capitalize sm:px-5">
                            {{ formatDay(row.date) }}
                        </td>
                        <td class="px-4 py-2.5 text-right tabular-nums">
                            {{ formatInteger(row.count) }}
                        </td>
                        <td
                            class="px-4 py-2.5 text-right font-semibold tabular-nums sm:px-5"
                        >
                            {{ formatMoney(row.value) }}
                        </td>
                    </tr>
                </tbody>
            </table>
        </template>
    </ReportLayout>
</template>
