<script setup lang="ts">
import { computed } from 'vue';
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
</script>

<template>
    <ReportLayout
        title="Ventas por día"
        description="Ventas por día del período, sin pedidos rechazados ni expirados."
        :period="props.period"
        :href="reports.sales.url()"
    >
        <template #stats>
            <StatCard label="Ingresos" :value="formatMoney(totals.revenue)" />
            <StatCard label="Ventas" :value="formatInteger(totals.count)" />
            <StatCard
                label="Ticket promedio"
                :value="formatMoney(totals.average)"
            />
        </template>

        <EmptyState
            v-if="salesByDay.length === 0"
            message="Todavía no hay ventas registradas."
        />
        <table v-else class="w-full text-sm">
            <thead
                class="bg-slate-50 text-left text-xs text-slate-500 uppercase dark:bg-slate-900 dark:text-slate-400"
            >
                <tr>
                    <th scope="col" class="px-4 py-3 font-semibold">Fecha</th>
                    <th scope="col" class="px-4 py-3 text-right font-semibold">
                        Ventas
                    </th>
                    <th scope="col" class="px-4 py-3 text-right font-semibold">
                        Total
                    </th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
                <tr v-for="row in salesByDay" :key="row.date">
                    <td class="px-4 py-3 capitalize">
                        {{ formatDay(row.date) }}
                    </td>
                    <td class="px-4 py-3 text-right tabular-nums">
                        {{ formatInteger(row.count) }}
                    </td>
                    <td class="px-4 py-3 text-right font-medium tabular-nums">
                        {{ formatMoney(row.total) }}
                    </td>
                </tr>
            </tbody>
        </table>
    </ReportLayout>
</template>
