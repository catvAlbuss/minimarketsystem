<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { ScanBarcode, ShoppingBag, Wallet } from 'lucide-vue-next';
import { computed } from 'vue';
import DayRoute from '@/components/hyper/DayRoute.vue';
import type { RouteStop } from '@/components/hyper/DayRoute.vue';
import RoutePlate from '@/components/hyper/RoutePlate.vue';
import { formatMoney } from '@/lib/format';

export type CashierData = {
    session: {
        id: number;
        opened_at: string;
        opening_amount: number;
        expected_cash: number;
        totals: Record<string, { count: number; total: number }>;
        expenses_total: number;
    } | null;
    my_sales_today: number;
    my_revenue_today: number;
    pending_orders: number;
};

const props = defineProps<{ data: CashierData; userName: string }>();

const time = (iso: string) =>
    new Date(iso).toLocaleTimeString('es-PE', {
        hour: '2-digit',
        minute: '2-digit',
    });

/** El turno de caja como ruta: abrir → vender → gastos → cerrar. */
const stops = computed<RouteStop[]>(() => {
    const session = props.data.session;
    if (!session) {
        return [
            {
                key: 'open',
                label: 'Abrir caja',
                state: 'now',
                note: 'Empieza aquí',
            },
            { key: 'sales', label: 'Vender', state: 'pending' },
            { key: 'expenses', label: 'Gastos', state: 'pending' },
            { key: 'close', label: 'Cerrar caja', state: 'pending' },
        ];
    }
    const sold = Object.values(session.totals ?? {}).reduce(
        (sum, method) => sum + method.total,
        0,
    );

    return [
        {
            key: 'open',
            label: 'Caja abierta',
            state: 'done',
            time: time(session.opened_at),
            amount: formatMoney(session.opening_amount),
            note: 'fondo',
        },
        {
            key: 'sales',
            label: 'Ventas',
            state: 'now',
            amount: formatMoney(sold),
            note: `${props.data.my_sales_today} hoy`,
        },
        {
            key: 'expenses',
            label: 'Gastos',
            state: session.expenses_total > 0 ? 'done' : 'pending',
            amount: formatMoney(session.expenses_total),
        },
        {
            key: 'close',
            label: 'Cerrar caja',
            state: 'pending',
            amount: formatMoney(session.expected_cash),
            note: 'debe haber',
        },
    ];
});
</script>

<template>
    <div class="space-y-8">
        <RoutePlate
            as="h1"
            :title="`Hola, ${userName}`"
            :subtitle="
                data.session
                    ? 'Tu caja está abierta. ¡A vender!'
                    : 'Abre tu caja para empezar el día.'
            "
        />

        <!-- Lo que hago ahora: botones grandes -->
        <section
            aria-label="Qué hacer"
            class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3"
        >
            <Link
                href="/sales"
                class="flex min-h-28 items-center gap-4 rounded-lg bg-brand p-5 text-brand-foreground shadow-sm transition-transform hover:-translate-y-0.5"
            >
                <ScanBarcode class="size-10 shrink-0" />
                <span>
                    <span class="plate-title block text-3xl">Vender</span>
                    <span class="text-sm opacity-90"
                        >Escanea o busca un producto</span
                    >
                </span>
            </Link>
            <Link
                href="/cash"
                class="flex min-h-28 items-center gap-4 rounded-lg border bg-card p-5 transition-colors hover:bg-accent"
            >
                <Wallet class="size-10 shrink-0 text-brand" />
                <span>
                    <span class="plate-title block text-3xl">{{
                        data.session ? 'Mi caja' : 'Abrir caja'
                    }}</span>
                    <span class="text-sm text-muted-foreground">
                        {{
                            data.session
                                ? `Debe haber ${formatMoney(data.session.expected_cash)}`
                                : 'Con tu fondo inicial'
                        }}
                    </span>
                </span>
            </Link>
            <Link
                v-if="data.pending_orders > 0"
                href="/sales/history?status=pending_activation"
                class="flex min-h-28 items-center gap-4 rounded-lg bg-now p-5 text-now-foreground transition-transform hover:-translate-y-0.5"
            >
                <ShoppingBag class="size-10 shrink-0" />
                <span>
                    <span class="plate-title block text-3xl"
                        >{{ data.pending_orders }} pedido{{
                            data.pending_orders > 1 ? 's' : ''
                        }}</span
                    >
                    <span class="text-sm">online por confirmar</span>
                </span>
            </Link>
        </section>

        <section class="rounded-lg border bg-card p-5 sm:p-6">
            <RoutePlate
                title="Tu turno"
                :subtitle="`Hoy vendiste ${formatMoney(data.my_revenue_today)} en ${data.my_sales_today} ventas`"
            />
            <div class="mt-6">
                <DayRoute :stops="stops" />
            </div>
        </section>
    </div>
</template>
