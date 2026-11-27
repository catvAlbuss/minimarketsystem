<script setup lang="ts">
import { computed } from 'vue';
import EmptyState from '@/components/reports/EmptyState.vue';
import ReportLayout from '@/components/reports/ReportLayout.vue';
import StatCard from '@/components/reports/StatCard.vue';
import { formatInteger, formatMoney, toNumber } from '@/lib/format';
import reports from '@/routes/reports';

type ProductRow = {
    id_products: number;
    total_sold: number | string;
    total_revenue: number | string;
    product: { id: number; name: string; code: string } | null;
};

const props = defineProps<{
    topProducts: ProductRow[];
    period: { from: string; to: string };
}>();

const totals = computed(() => ({
    units: props.topProducts.reduce(
        (sum, row) => sum + toNumber(row.total_sold),
        0,
    ),
    revenue: props.topProducts.reduce(
        (sum, row) => sum + toNumber(row.total_revenue),
        0,
    ),
}));
</script>

<template>
    <ReportLayout
        title="Productos más vendidos"
        description="Los 20 productos con más unidades vendidas en el período."
        :period="props.period"
        :href="reports.products.url()"
    >
        <template #stats>
            <StatCard label="Unidades" :value="formatInteger(totals.units)" />
            <StatCard label="Ingresos" :value="formatMoney(totals.revenue)" />
            <StatCard
                label="Productos"
                :value="formatInteger(topProducts.length)"
            />
        </template>

        <EmptyState
            v-if="topProducts.length === 0"
            message="Todavía no hay productos vendidos."
        />
        <table v-else class="w-full text-sm">
            <thead
                class="bg-slate-50 text-left text-xs text-slate-500 uppercase dark:bg-slate-900 dark:text-slate-400"
            >
                <tr>
                    <th
                        scope="col"
                        class="w-12 px-4 py-3 text-right font-semibold"
                    >
                        #
                    </th>
                    <th scope="col" class="px-4 py-3 font-semibold">
                        Producto
                    </th>
                    <th scope="col" class="px-4 py-3 font-semibold">Código</th>
                    <th scope="col" class="px-4 py-3 text-right font-semibold">
                        Unidades
                    </th>
                    <th scope="col" class="px-4 py-3 text-right font-semibold">
                        Ingresos
                    </th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
                <tr v-for="(row, index) in topProducts" :key="row.id_products">
                    <td
                        class="px-4 py-3 text-right text-slate-400 tabular-nums"
                    >
                        {{ index + 1 }}
                    </td>
                    <td class="px-4 py-3 font-medium">
                        {{ row.product?.name ?? 'Producto eliminado' }}
                    </td>
                    <td class="px-4 py-3 text-slate-500 tabular-nums">
                        {{ row.product?.code ?? '—' }}
                    </td>
                    <td class="px-4 py-3 text-right tabular-nums">
                        {{ formatInteger(row.total_sold) }}
                    </td>
                    <td class="px-4 py-3 text-right font-medium tabular-nums">
                        {{ formatMoney(row.total_revenue) }}
                    </td>
                </tr>
            </tbody>
        </table>
    </ReportLayout>
</template>
