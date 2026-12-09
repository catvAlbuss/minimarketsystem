<script setup lang="ts">
import { Truck } from 'lucide-vue-next';
import { computed } from 'vue';
import BarList from '@/components/reports/BarList.vue';
import EmptyState from '@/components/reports/EmptyState.vue';
import ReportLayout from '@/components/reports/ReportLayout.vue';
import StatCard from '@/components/reports/StatCard.vue';
import { formatInteger, formatMoney, toNumber } from '@/lib/format';
import reports from '@/routes/reports';

type ProviderRow = {
    id_provider: number | null;
    total_buys: number | string;
    total_spent: number | string;
    provider: { id: number; company_name: string; ruc: string } | null;
};

const props = defineProps<{
    topProviders: ProviderRow[];
    period: { from: string; to: string };
}>();

const totals = computed(() => ({
    buys: props.topProviders.reduce(
        (sum, row) => sum + toNumber(row.total_buys),
        0,
    ),
    spent: props.topProviders.reduce(
        (sum, row) => sum + toNumber(row.total_spent),
        0,
    ),
}));

// El servidor ordena por número de compras; las barras comparan el monto.
const items = computed(() =>
    props.topProviders.map((row) => ({
        key: row.id_provider ?? 0,
        label:
            row.id_provider === null
                ? 'Compras directas (sin proveedor)'
                : (row.provider?.company_name ?? 'Proveedor eliminado'),
        value: toNumber(row.total_spent),
        display: formatMoney(row.total_spent),
        detail: `RUC ${row.provider?.ruc ?? '—'} · ${formatInteger(row.total_buys)} ${toNumber(row.total_buys) === 1 ? 'compra' : 'compras'}`,
    })),
);
</script>

<template>
    <ReportLayout
        title="Proveedores"
        description="A quién le compraste más en el período y cuánto le pagaste."
        :period="props.period"
        :href="reports.providers.url()"
    >
        <template #stats>
            <StatCard
                label="Monto comprado"
                :value="formatMoney(totals.spent)"
            />
            <StatCard label="Compras" :value="formatInteger(totals.buys)" />
            <StatCard
                label="Proveedores"
                :value="formatInteger(topProviders.length)"
            />
        </template>

        <EmptyState
            v-if="topProviders.length === 0"
            :icon="Truck"
            message="No registraste compras en este período."
            hint="Las compras se registran en el módulo Compras."
        />
        <template v-else>
            <h2
                class="plate-title border-b border-border px-4 py-3 text-lg text-foreground sm:px-5"
            >
                Los que más te venden
            </h2>
            <BarList :items="items" />
        </template>
    </ReportLayout>
</template>
