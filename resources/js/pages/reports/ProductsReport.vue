<script setup lang="ts">
import { PackageSearch } from 'lucide-vue-next';
import { computed } from 'vue';
import BarList from '@/components/reports/BarList.vue';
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

const items = computed(() =>
    props.topProducts.map((row) => ({
        key: row.id_products,
        label: row.product?.name ?? 'Producto eliminado',
        value: toNumber(row.total_sold),
        display: `${formatInteger(row.total_sold)} u.`,
        detail: `${row.product?.code ?? '—'} · ${formatMoney(row.total_revenue)} vendidos`,
    })),
);
</script>

<template>
    <ReportLayout
        title="Productos más vendidos"
        description="Los 20 productos que más salieron en el período, por unidades."
        :period="props.period"
        :href="reports.products.url()"
    >
        <template #stats>
            <StatCard label="Unidades" :value="formatInteger(totals.units)" />
            <StatCard label="Ingresos" :value="formatMoney(totals.revenue)" />
            <StatCard
                label="Productos en la lista"
                :value="formatInteger(topProducts.length)"
            />
        </template>

        <EmptyState
            v-if="topProducts.length === 0"
            :icon="PackageSearch"
            message="No se vendieron productos en este período."
            hint="Elige otro período para ver qué se vende más."
        />
        <template v-else>
            <h2
                class="plate-title border-b border-border px-4 py-3 text-lg text-foreground sm:px-5"
            >
                Ranking por unidades
            </h2>
            <BarList :items="items" />
        </template>
    </ReportLayout>
</template>
