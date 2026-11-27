<script setup lang="ts">
import { computed } from 'vue';
import EmptyState from '@/components/reports/EmptyState.vue';
import ReportLayout from '@/components/reports/ReportLayout.vue';
import StatCard from '@/components/reports/StatCard.vue';
import { formatInteger, formatMoney, toNumber } from '@/lib/format';
import reports from '@/routes/reports';

type ProviderRow = {
    id_provider: number;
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
</script>

<template>
    <ReportLayout
        title="Proveedores"
        description="Los 20 proveedores con más compras en el período."
        :period="props.period"
        :href="reports.providers.url()"
    >
        <template #stats>
            <StatCard label="Compras" :value="formatInteger(totals.buys)" />
            <StatCard
                label="Monto comprado"
                :value="formatMoney(totals.spent)"
            />
            <StatCard
                label="Proveedores"
                :value="formatInteger(topProviders.length)"
            />
        </template>

        <EmptyState
            v-if="topProviders.length === 0"
            message="Todavía no hay compras registradas."
        />
        <table v-else class="w-full text-sm">
            <thead
                class="bg-slate-50 text-left text-xs text-slate-500 uppercase dark:bg-slate-900 dark:text-slate-400"
            >
                <tr>
                    <th scope="col" class="px-4 py-3 font-semibold">
                        Proveedor
                    </th>
                    <th scope="col" class="px-4 py-3 font-semibold">RUC</th>
                    <th scope="col" class="px-4 py-3 text-right font-semibold">
                        Compras
                    </th>
                    <th scope="col" class="px-4 py-3 text-right font-semibold">
                        Monto
                    </th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
                <tr v-for="row in topProviders" :key="row.id_provider">
                    <td class="px-4 py-3 font-medium">
                        {{
                            row.provider?.company_name ?? 'Proveedor eliminado'
                        }}
                    </td>
                    <td class="px-4 py-3 text-slate-500 tabular-nums">
                        {{ row.provider?.ruc ?? '—' }}
                    </td>
                    <td class="px-4 py-3 text-right tabular-nums">
                        {{ formatInteger(row.total_buys) }}
                    </td>
                    <td class="px-4 py-3 text-right font-medium tabular-nums">
                        {{ formatMoney(row.total_spent) }}
                    </td>
                </tr>
            </tbody>
        </table>
    </ReportLayout>
</template>
