<script setup lang="ts">
import { computed } from 'vue';
import EmptyState from '@/components/reports/EmptyState.vue';
import ReportLayout from '@/components/reports/ReportLayout.vue';
import StatCard from '@/components/reports/StatCard.vue';
import { formatInteger, formatMoney, toNumber } from '@/lib/format';
import reports from '@/routes/reports';

type StaffRow = {
    id: number;
    name: string;
    lastname: string;
    sales_count: number | string;
    sales_sum_total: number | string | null;
};

const props = defineProps<{
    staffPerformance: StaffRow[];
    period: { from: string; to: string };
}>();

const totals = computed(() => ({
    sales: props.staffPerformance.reduce(
        (sum, row) => sum + toNumber(row.sales_count),
        0,
    ),
    revenue: props.staffPerformance.reduce(
        (sum, row) => sum + toNumber(row.sales_sum_total),
        0,
    ),
}));
</script>

<template>
    <ReportLayout
        title="Rendimiento del personal"
        description="Ventas registradas por cada persona del equipo en el período."
        :period="props.period"
        :href="reports.staff.url()"
    >
        <template #stats>
            <StatCard label="Ventas" :value="formatInteger(totals.sales)" />
            <StatCard label="Ingresos" :value="formatMoney(totals.revenue)" />
            <StatCard
                label="Personas con ventas"
                :value="formatInteger(staffPerformance.length)"
            />
        </template>

        <EmptyState
            v-if="staffPerformance.length === 0"
            message="Todavía nadie registró ventas."
        />
        <table v-else class="w-full text-sm">
            <thead
                class="bg-slate-50 text-left text-xs text-slate-500 uppercase dark:bg-slate-900 dark:text-slate-400"
            >
                <tr>
                    <th scope="col" class="px-4 py-3 font-semibold">Persona</th>
                    <th scope="col" class="px-4 py-3 text-right font-semibold">
                        Ventas
                    </th>
                    <th scope="col" class="px-4 py-3 text-right font-semibold">
                        Ingresos
                    </th>
                    <th scope="col" class="px-4 py-3 text-right font-semibold">
                        Promedio por venta
                    </th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
                <tr v-for="row in staffPerformance" :key="row.id">
                    <td class="px-4 py-3 font-medium">
                        {{ row.name }} {{ row.lastname }}
                    </td>
                    <td class="px-4 py-3 text-right tabular-nums">
                        {{ formatInteger(row.sales_count) }}
                    </td>
                    <td class="px-4 py-3 text-right font-medium tabular-nums">
                        {{ formatMoney(row.sales_sum_total) }}
                    </td>
                    <td class="px-4 py-3 text-right tabular-nums">
                        {{
                            formatMoney(
                                toNumber(row.sales_count) > 0
                                    ? toNumber(row.sales_sum_total) /
                                          toNumber(row.sales_count)
                                    : 0,
                            )
                        }}
                    </td>
                </tr>
            </tbody>
        </table>
    </ReportLayout>
</template>
