<script setup lang="ts">
import { BadgeCheck, UsersRound } from 'lucide-vue-next';
import { computed } from 'vue';
import BarList from '@/components/reports/BarList.vue';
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

/**
 * "Apto": vendió igual o más que el promedio del equipo en el período. Para el resto no hay etiqueta
 * negativa: solo cuánto le falta para llegar al promedio.
 */
const teamAverage = computed(() =>
    props.staffPerformance.length > 0
        ? totals.value.revenue / props.staffPerformance.length
        : 0,
);

const items = computed(() =>
    [...props.staffPerformance]
        .sort(
            (a, b) => toNumber(b.sales_sum_total) - toNumber(a.sales_sum_total),
        )
        .map((row) => {
            const revenue = toNumber(row.sales_sum_total);
            const count = toNumber(row.sales_count);
            const fit = revenue > 0 && revenue >= teamAverage.value;

            return {
                key: row.id,
                label: `${row.name} ${row.lastname ?? ''}`.trim(),
                value: revenue,
                display: formatMoney(revenue),
                fit,
                detail: [
                    `${formatInteger(count)} ${count === 1 ? 'venta' : 'ventas'}`,
                    `${formatMoney(count > 0 ? revenue / count : 0)} por venta`,
                    fit
                        ? null
                        : `le faltan ${formatMoney(teamAverage.value - revenue)} para el promedio`,
                ]
                    .filter(Boolean)
                    .join(' · '),
            };
        }),
);

const fitCount = computed(() => items.value.filter((i) => i.fit).length);
</script>

<template>
    <ReportLayout
        title="Rendimiento del personal"
        description="Cuánto vendió cada persona del equipo en el período."
        :period="props.period"
        :href="reports.staff.url()"
    >
        <template #stats>
            <StatCard label="Ingresos" :value="formatMoney(totals.revenue)" />
            <StatCard
                label="Aptos"
                :value="`${formatInteger(fitCount)} de ${formatInteger(staffPerformance.length)}`"
                hint="Vendieron el promedio del equipo o más"
            />
            <StatCard label="Ventas" :value="formatInteger(totals.sales)" />
        </template>

        <EmptyState
            v-if="staffPerformance.length === 0"
            :icon="UsersRound"
            message="Nadie registró ventas en este período."
            hint="Elige otro período para ver el rendimiento del equipo."
        />
        <template v-else>
            <div
                class="flex flex-wrap items-baseline justify-between gap-2 border-b border-border px-4 py-3 sm:px-5"
            >
                <h2 class="plate-title text-lg text-foreground">
                    Ventas por persona
                </h2>
                <p class="text-sm text-muted-foreground">
                    Promedio del equipo:
                    <strong
                        class="font-semibold text-foreground tabular-nums"
                        >{{ formatMoney(teamAverage) }}</strong
                    >
                </p>
            </div>
            <BarList
                :items="items"
                :ranked="false"
                :reference="teamAverage"
                reference-label="La línea marca el promedio del equipo. «Apto» = llegó al promedio o lo superó."
            >
                <template #badge="{ item }">
                    <span
                        v-if="items.find((i) => i.key === item.key)?.fit"
                        class="ml-2 inline-flex translate-y-[-1px] items-center gap-1 rounded-md bg-success/12 px-1.5 py-0.5 align-middle text-sm font-semibold text-foreground"
                    >
                        <BadgeCheck
                            class="size-4 text-success"
                            aria-hidden="true"
                        />
                        Apto
                    </span>
                </template>
            </BarList>
        </template>
    </ReportLayout>
</template>
