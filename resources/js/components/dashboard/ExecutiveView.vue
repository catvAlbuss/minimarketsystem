<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import {
    AlertTriangle,
    ArrowDownRight,
    ArrowUpRight,
    CheckCircle2,
    PackageX,
    ShoppingBag,
    Wallet,
} from 'lucide-vue-next';
import { computed } from 'vue';
import ProfitBars from '@/components/dashboard/ProfitBars.vue';
import BranchChip from '@/components/hyper/BranchChip.vue';
import RoutePlate from '@/components/hyper/RoutePlate.vue';
import { formatMoney } from '@/lib/format';
import { routeInk } from '@/lib/routeColors';

type Summary = {
    revenue: number;
    cost: number;
    gross: number;
    expenses: number;
    net: number;
    sales: number;
    margin: number | null;
};

export type ExecutiveData = {
    today: Summary;
    month: Summary;
    previous_month: Summary;
    days: {
        date: string;
        revenue: number;
        cost: number;
        expenses: number;
        net: number;
    }[];
    branches: {
        id: number;
        name: string;
        active: boolean;
        revenue: number;
        gross: number;
        expenses: number;
        net: number;
        cash_difference: number;
        open_cash: number;
    }[];
    cash: {
        closed: number;
        balanced: number;
        shortage: number;
        surplus: number;
        open: number;
        recent: {
            id: number;
            branch: string | null;
            branch_id: number;
            cashier: string;
            closed_at: string;
            difference: number;
        }[];
    };
    staff: {
        id: number;
        name: string;
        sales: number;
        revenue: number;
        closings: number;
        cash_off: number;
        fit: boolean;
    }[];
    providers: { name: string; spent: number; buys: number }[];
    expenses: Record<string, number>;
    expense_labels: Record<string, string>;
    alerts: { pending_orders: number; out_of_stock: number };
    /** Lo invertido este mes y lo que hay en el almacén (docs/04 §15). */
    investment?: {
        month: number;
        stock: {
            at_cost: number;
            at_price: number;
            to_earn: number;
            without_cost: number;
        };
    };
};

const props = defineProps<{
    data: ExecutiveData;
    branchIds: number[];
    userName: string;
}>();

const todayLabel = new Date().toLocaleDateString('es-PE', {
    weekday: 'long',
    day: 'numeric',
    month: 'long',
});

const monthDelta = computed(() => {
    const before = props.data.previous_month.net;
    if (before === 0) return null;

    return ((props.data.month.net - before) / Math.abs(before)) * 100;
});

const cashState = computed(() => {
    const { closed, balanced, open } = props.data.cash;
    if (closed === 0) {
        return open > 0
            ? {
                  tone: 'now',
                  text: `${open} caja${open > 1 ? 's' : ''} abierta${open > 1 ? 's' : ''}`,
              }
            : { tone: 'muted', text: 'Sin cierres este mes' };
    }
    if (balanced === closed) {
        return { tone: 'ok', text: 'Todas las cajas cuadran' };
    }

    return {
        tone: 'bad',
        text: `${closed - balanced} de ${closed} cierres no cuadran`,
    };
});

const expenseRows = computed(() => {
    const entries = Object.entries(props.data.expenses).sort(
        (a, b) => b[1] - a[1],
    );
    const max = Math.max(1, ...entries.map(([, total]) => total));

    return entries.map(([key, total]) => ({
        key,
        label: props.data.expense_labels[key] ?? key,
        total,
        width: (total / max) * 100,
    }));
});

const differenceText = (value: number) =>
    Math.abs(value) <= 1
        ? 'Cuadra'
        : value < 0
          ? `Falta ${formatMoney(Math.abs(value))}`
          : `Sobra ${formatMoney(value)}`;
</script>

<template>
    <div class="space-y-8">
        <RoutePlate
            as="h1"
            :title="`Hola, ${userName}`"
            :subtitle="`Así va tu negocio hoy, ${todayLabel}.`"
        />

        <!-- Lo primero: ¿gano o pierdo hoy? ¿la caja cuadra? -->
        <section aria-label="Hoy" class="grid gap-4 lg:grid-cols-[1.4fr_1fr]">
            <div class="rounded-lg border bg-card p-5 sm:p-6">
                <p class="text-sm font-semibold text-muted-foreground">
                    Ganancia de hoy
                </p>
                <p
                    class="figure-poster mt-2 text-6xl sm:text-7xl"
                    :class="
                        data.today.net >= 0
                            ? 'text-success'
                            : 'text-destructive'
                    "
                >
                    {{ formatMoney(data.today.net) }}
                </p>
                <p class="mt-2 flex items-center gap-1.5 font-semibold">
                    <ArrowUpRight
                        v-if="data.today.net >= 0"
                        class="size-5 text-success"
                    />
                    <ArrowDownRight v-else class="size-5 text-destructive" />
                    {{ data.today.net >= 0 ? 'Vas ganando' : 'Vas perdiendo' }}
                </p>
                <dl class="mt-5 grid grid-cols-3 gap-3 border-t pt-4 text-sm">
                    <div>
                        <dt class="text-muted-foreground">Vendiste</dt>
                        <dd class="tabular text-lg font-semibold">
                            {{ formatMoney(data.today.revenue) }}
                        </dd>
                    </div>
                    <div>
                        <dt class="text-muted-foreground">Te costó</dt>
                        <dd class="tabular text-lg font-semibold">
                            {{ formatMoney(data.today.cost) }}
                        </dd>
                    </div>
                    <div>
                        <dt class="text-muted-foreground">Gastos</dt>
                        <dd class="tabular text-lg font-semibold">
                            {{ formatMoney(data.today.expenses) }}
                        </dd>
                    </div>
                </dl>
            </div>

            <div class="grid gap-4">
                <Link
                    href="/cash"
                    class="flex items-center gap-4 rounded-lg border bg-card p-5 transition-colors hover:bg-accent"
                >
                    <span
                        class="grid size-12 shrink-0 place-items-center rounded-md"
                        :class="{
                            'bg-success/15 text-success':
                                cashState.tone === 'ok',
                            'bg-destructive/15 text-destructive':
                                cashState.tone === 'bad',
                            'bg-now text-now-foreground':
                                cashState.tone === 'now',
                            'bg-muted text-muted-foreground':
                                cashState.tone === 'muted',
                        }"
                    >
                        <CheckCircle2
                            v-if="cashState.tone === 'ok'"
                            class="size-6"
                        />
                        <AlertTriangle
                            v-else-if="cashState.tone === 'bad'"
                            class="size-6"
                        />
                        <Wallet v-else class="size-6" />
                    </span>
                    <span>
                        <span
                            class="block text-sm font-semibold text-muted-foreground"
                            >La caja</span
                        >
                        <span class="plate-title block text-2xl">{{
                            cashState.text
                        }}</span>
                    </span>
                </Link>

                <div
                    v-if="
                        data.alerts.pending_orders > 0 ||
                        data.alerts.out_of_stock > 0
                    "
                    class="grid gap-2 rounded-lg bg-now p-4 text-now-foreground"
                    role="status"
                >
                    <Link
                        v-if="data.alerts.pending_orders > 0"
                        href="/sales/history?status=pending_activation"
                        class="flex items-center gap-2 font-semibold underline-offset-4 hover:underline"
                    >
                        <ShoppingBag class="size-5" />
                        {{ data.alerts.pending_orders }} pedido{{
                            data.alerts.pending_orders > 1 ? 's' : ''
                        }}
                        online por confirmar
                    </Link>
                    <Link
                        v-if="data.alerts.out_of_stock > 0"
                        href="/buys"
                        class="flex items-center gap-2 font-semibold underline-offset-4 hover:underline"
                    >
                        <PackageX class="size-5" />
                        {{ data.alerts.out_of_stock }} producto{{
                            data.alerts.out_of_stock > 1 ? 's' : ''
                        }}
                        sin stock
                    </Link>
                </div>

                <div class="rounded-lg border bg-card p-5">
                    <p class="text-sm font-semibold text-muted-foreground">
                        Ganancia del mes
                    </p>
                    <p
                        class="figure-poster mt-1 text-4xl"
                        :class="
                            data.month.net >= 0
                                ? 'text-foreground'
                                : 'text-destructive'
                        "
                    >
                        {{ formatMoney(data.month.net) }}
                    </p>
                    <p class="mt-1 text-sm text-muted-foreground">
                        <template v-if="monthDelta !== null">
                            <span
                                :class="
                                    monthDelta >= 0
                                        ? 'font-semibold text-success'
                                        : 'font-semibold text-destructive'
                                "
                            >
                                {{ monthDelta >= 0 ? '+' : ''
                                }}{{ monthDelta.toFixed(0) }} %
                            </span>
                            frente a los mismos días del mes pasado
                        </template>
                        <template v-else
                            >Primer mes con datos para comparar.</template
                        >
                        <template v-if="data.month.margin !== null">
                            · margen {{ data.month.margin }} %</template
                        >
                    </p>
                </div>
            </div>
        </section>

        <!-- Mi negocio: lo invertido, lo ganado y lo que queda por ganar -->
        <section
            v-if="data.investment"
            aria-label="Tu inversión"
            class="space-y-3"
        >
            <RoutePlate
                title="Tu inversión"
                subtitle="Este mes, y lo que tienes hoy en el almacén."
            />
            <dl class="grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
                <div class="rounded-lg border bg-card p-4">
                    <dt class="text-sm font-semibold text-muted-foreground">
                        Invertiste en mercadería
                    </dt>
                    <dd class="figure-poster mt-1 text-3xl">
                        {{ formatMoney(data.investment.month) }}
                    </dd>
                    <dd class="mt-1 text-sm text-muted-foreground">
                        Lo que llegó este mes
                    </dd>
                </div>
                <div class="rounded-lg border bg-card p-4">
                    <dt class="text-sm font-semibold text-muted-foreground">
                        Ganaste vendiendo
                    </dt>
                    <dd
                        class="figure-poster mt-1 text-3xl"
                        :class="
                            data.month.gross >= 0
                                ? 'text-success'
                                : 'text-destructive'
                        "
                    >
                        {{ formatMoney(data.month.gross) }}
                    </dd>
                    <dd class="mt-1 text-sm text-muted-foreground">
                        Vendiste {{ formatMoney(data.month.revenue) }} que te
                        costó {{ formatMoney(data.month.cost) }}
                    </dd>
                </div>
                <div class="rounded-lg border bg-card p-4">
                    <dt class="text-sm font-semibold text-muted-foreground">
                        En tu almacén
                    </dt>
                    <dd class="figure-poster mt-1 text-3xl">
                        {{ formatMoney(data.investment.stock.at_cost) }}
                    </dd>
                    <dd class="mt-1 text-sm text-muted-foreground">
                        Lo que te costó lo que tienes. Vendido todo:
                        {{ formatMoney(data.investment.stock.at_price) }}
                    </dd>
                </div>
                <div class="rounded-lg border bg-card p-4">
                    <dt class="text-sm font-semibold text-muted-foreground">
                        Por ganar
                    </dt>
                    <dd class="figure-poster mt-1 text-3xl text-success">
                        {{ formatMoney(data.investment.stock.to_earn) }}
                    </dd>
                    <dd class="mt-1 text-sm text-muted-foreground">
                        Si vendes todo lo del almacén
                    </dd>
                </div>
            </dl>
            <Link
                v-if="data.investment.stock.without_cost > 0"
                href="/products?without_cost=1"
                class="flex flex-wrap items-center gap-2 rounded-lg bg-now p-4 font-semibold text-now-foreground underline-offset-4 hover:underline"
            >
                <AlertTriangle class="size-5 shrink-0" />
                {{ data.investment.stock.without_cost }} producto{{
                    data.investment.stock.without_cost > 1 ? 's' : ''
                }}
                sin costo: la ganancia sale incompleta. Complétalos aquí →
            </Link>
        </section>

        <!-- Últimos 14 días -->
        <section class="rounded-lg border bg-card p-5 sm:p-6">
            <RoutePlate
                title="Ganancia de cada día"
                subtitle="Últimos 14 días. Toca una barra para ver el detalle."
            />
            <div class="mt-5">
                <ProfitBars :days="data.days" />
            </div>
        </section>

        <!-- Sedes como rutas -->
        <section class="space-y-3">
            <RoutePlate title="Sedes" subtitle="Este mes" />
            <ul class="grid gap-3 md:grid-cols-2 xl:grid-cols-3">
                <li
                    v-for="branch in data.branches"
                    :key="branch.id"
                    class="overflow-hidden rounded-lg border bg-card"
                >
                    <div
                        class="h-1.5"
                        :style="{ background: routeInk(branch.id, branchIds) }"
                    />
                    <div class="p-4">
                        <div class="flex items-center justify-between gap-2">
                            <BranchChip
                                :name="branch.name"
                                :ink="routeInk(branch.id, branchIds)"
                            />
                            <span
                                v-if="!branch.active"
                                class="text-xs font-semibold text-muted-foreground"
                                >Cerrada</span
                            >
                            <span
                                v-else-if="branch.open_cash > 0"
                                class="rounded bg-now px-1.5 text-xs font-bold text-now-foreground"
                                >Caja abierta</span
                            >
                        </div>
                        <p
                            class="figure-poster mt-3 text-3xl"
                            :class="
                                branch.net >= 0
                                    ? 'text-foreground'
                                    : 'text-destructive'
                            "
                        >
                            {{ formatMoney(branch.net) }}
                        </p>
                        <p class="text-sm text-muted-foreground">
                            ganancia neta
                        </p>
                        <dl class="mt-3 grid grid-cols-2 gap-2 text-sm">
                            <div>
                                <dt class="text-muted-foreground">Ventas</dt>
                                <dd class="tabular font-semibold">
                                    {{ formatMoney(branch.revenue) }}
                                </dd>
                            </div>
                            <div>
                                <dt class="text-muted-foreground">Caja</dt>
                                <dd
                                    class="font-semibold"
                                    :class="
                                        Math.abs(branch.cash_difference) <= 1
                                            ? 'text-success'
                                            : 'text-destructive'
                                    "
                                >
                                    {{ differenceText(branch.cash_difference) }}
                                </dd>
                            </div>
                        </dl>
                    </div>
                </li>
            </ul>
        </section>

        <div class="grid gap-8 xl:grid-cols-2">
            <!-- Cierres de caja -->
            <section class="space-y-3">
                <RoutePlate
                    title="Cierres de caja"
                    :subtitle="`${data.cash.balanced} de ${data.cash.closed} cuadraron este mes`"
                >
                    <Link
                        href="/cash"
                        class="text-sm font-semibold text-brand hover:underline"
                        >Ver caja</Link
                    >
                </RoutePlate>
                <p
                    v-if="data.cash.recent.length === 0"
                    class="rounded-lg border border-dashed p-6 text-center text-muted-foreground"
                >
                    Todavía no hay cierres de caja este mes.
                </p>
                <ul v-else class="divide-y rounded-lg border bg-card">
                    <li
                        v-for="row in data.cash.recent"
                        :key="row.id"
                        class="flex items-center justify-between gap-3 px-4 py-3"
                    >
                        <span class="min-w-0">
                            <span class="block truncate font-semibold">{{
                                row.cashier
                            }}</span>
                            <span class="text-sm text-muted-foreground"
                                >{{ row.branch }} ·
                                {{
                                    new Date(row.closed_at).toLocaleString(
                                        'es-PE',
                                        {
                                            day: '2-digit',
                                            month: 'short',
                                            hour: '2-digit',
                                            minute: '2-digit',
                                        },
                                    )
                                }}</span
                            >
                        </span>
                        <span
                            class="shrink-0 font-semibold"
                            :class="
                                Math.abs(row.difference) <= 1
                                    ? 'text-success'
                                    : 'text-destructive'
                            "
                        >
                            {{ differenceText(row.difference) }}
                        </span>
                    </li>
                </ul>
            </section>

            <!-- Personal -->
            <section class="space-y-3">
                <RoutePlate
                    title="Personal"
                    subtitle="Ventas del mes y estado de sus cajas"
                />
                <p
                    v-if="data.staff.length === 0"
                    class="rounded-lg border border-dashed p-6 text-center text-muted-foreground"
                >
                    Sin ventas del personal este mes.
                </p>
                <div v-else class="overflow-x-auto rounded-lg border bg-card">
                    <table class="w-full text-sm">
                        <thead class="text-left text-muted-foreground">
                            <tr>
                                <th class="px-4 py-2.5 font-semibold">
                                    Persona
                                </th>
                                <th
                                    class="px-4 py-2.5 text-right font-semibold"
                                >
                                    Vendió
                                </th>
                                <th class="px-4 py-2.5 font-semibold">
                                    Su caja
                                </th>
                            </tr>
                        </thead>
                        <tbody class="divide-y">
                            <tr v-for="person in data.staff" :key="person.id">
                                <td class="px-4 py-3 font-semibold">
                                    {{ person.name
                                    }}<span
                                        class="block text-xs font-normal text-muted-foreground"
                                        >{{ person.sales }} ventas</span
                                    >
                                </td>
                                <td
                                    class="tabular px-4 py-3 text-right font-semibold"
                                >
                                    {{ formatMoney(person.revenue) }}
                                </td>
                                <td class="px-4 py-3">
                                    <span
                                        v-if="person.closings === 0"
                                        class="text-muted-foreground"
                                        >Sin cierres</span
                                    >
                                    <span
                                        v-else-if="person.fit"
                                        class="inline-flex items-center gap-1 font-semibold text-success"
                                        ><CheckCircle2 class="size-4" /> Al
                                        día</span
                                    >
                                    <span
                                        v-else
                                        class="inline-flex items-center gap-1 font-semibold text-warning"
                                        ><AlertTriangle class="size-4" />
                                        Revisar ({{
                                            formatMoney(person.cash_off)
                                        }})</span
                                    >
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </section>

            <!-- Gastos -->
            <section class="space-y-3">
                <RoutePlate
                    title="Gastos del mes"
                    :subtitle="`Total ${formatMoney(data.month.expenses)}`"
                >
                    <Link
                        href="/cash"
                        class="text-sm font-semibold text-brand hover:underline"
                        >Registrar gasto</Link
                    >
                </RoutePlate>
                <p
                    v-if="expenseRows.length === 0"
                    class="rounded-lg border border-dashed p-6 text-center text-muted-foreground"
                >
                    No se registraron gastos este mes.
                </p>
                <ul v-else class="space-y-3 rounded-lg border bg-card p-4">
                    <li v-for="row in expenseRows" :key="row.key">
                        <div class="flex justify-between text-sm">
                            <span class="font-semibold">{{ row.label }}</span>
                            <span class="tabular">{{
                                formatMoney(row.total)
                            }}</span>
                        </div>
                        <div class="mt-1 h-2 rounded-full bg-muted">
                            <div
                                class="h-2 rounded-full bg-foreground/70"
                                :style="{ width: `${row.width}%` }"
                            />
                        </div>
                    </li>
                </ul>
            </section>

            <!-- Proveedores -->
            <section class="space-y-3">
                <RoutePlate
                    title="Proveedores"
                    subtitle="Compras recibidas este mes"
                />
                <p
                    v-if="data.providers.length === 0"
                    class="rounded-lg border border-dashed p-6 text-center text-muted-foreground"
                >
                    Sin compras recibidas este mes.
                </p>
                <ul v-else class="divide-y rounded-lg border bg-card">
                    <li
                        v-for="provider in data.providers"
                        :key="provider.name"
                        class="flex items-center justify-between gap-3 px-4 py-3"
                    >
                        <span class="min-w-0">
                            <span class="block truncate font-semibold">{{
                                provider.name
                            }}</span>
                            <span class="text-sm text-muted-foreground"
                                >{{ provider.buys }} compra{{
                                    provider.buys > 1 ? 's' : ''
                                }}</span
                            >
                        </span>
                        <span class="tabular shrink-0 font-semibold">{{
                            formatMoney(provider.spent)
                        }}</span>
                    </li>
                </ul>
            </section>
        </div>
    </div>
</template>
