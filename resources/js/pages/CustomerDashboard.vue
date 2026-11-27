<script setup lang="ts">
import { Head, Link, usePage } from '@inertiajs/vue3';
import {
    ChevronRight,
    FileText,
    Package,
    ShoppingBag,
    Truck,
} from 'lucide-vue-next';
import { computed } from 'vue';
import SaleController from '@/actions/App/Http/Controllers/SaleController';
import RoutePlate from '@/components/hyper/RoutePlate.vue';
import { primaryButtonClass } from '@/components/people/controls';
import EmptyRows from '@/components/people/EmptyRows.vue';
import FigureStrip from '@/components/people/FigureStrip.vue';
import OrderRow from '@/components/people/OrderRow.vue';
import type { CustomerOrder } from '@/components/people/orderTypes';
import AppLayout from '@/layouts/app/AppSidebarLayout.vue';
import { formatInteger, formatMoney } from '@/lib/format';
import { dashboard, home } from '@/routes';

const props = defineProps<{
    myOrders: CustomerOrder[];
    ordersCount: number;
    totalSpent: number;
    pendingDeliveries: number;
    roleLabel: string;
    userRole: string;
}>();

const page = usePage();
const firstName = computed(
    () =>
        (
            (page.props.auth as { user?: { name?: string } } | undefined)?.user
                ?.name ?? ''
        ).split(' ')[0],
);
const storeName = computed(
    () => (page.props.tenant as { name?: string } | null)?.name ?? 'la tienda',
);

const figures = computed(() => [
    { label: 'Pedidos', value: formatInteger(props.ordersCount) },
    { label: 'Total comprado', value: formatMoney(props.totalSpent) },
    {
        label: 'Envíos en camino',
        value: formatInteger(props.pendingDeliveries),
        tone: props.pendingDeliveries > 0 ? ('attention' as const) : undefined,
    },
]);

const shortcuts = [
    {
        href: SaleController.myOrders.url(),
        label: 'Mis pedidos',
        text: 'Todo lo que compraste',
        icon: Package,
    },
    {
        href: SaleController.myDeliveries.url(),
        label: 'Mis envíos',
        text: 'Dónde está tu pedido',
        icon: Truck,
    },
    {
        href: SaleController.myInvoices.url(),
        label: 'Mis comprobantes',
        text: 'Boletas y facturas',
        icon: FileText,
    },
];
</script>

<template>
    <Head title="Mi cuenta" />

    <AppLayout :breadcrumbs="[{ title: 'Mi cuenta', href: dashboard.url() }]">
        <div class="space-y-6">
            <RoutePlate
                as="h1"
                :title="firstName ? `Hola, ${firstName}` : 'Mi cuenta'"
                :subtitle="`Tus compras en ${storeName}, en un solo lugar.`"
            >
                <Link :href="home.url()" :class="primaryButtonClass">
                    <ShoppingBag class="size-5" aria-hidden="true" />
                    Seguir comprando
                </Link>
            </RoutePlate>

            <FigureStrip :figures="figures" />

            <nav
                aria-label="Mi cuenta"
                class="grid overflow-hidden rounded-lg border border-border bg-card sm:grid-cols-3"
            >
                <Link
                    v-for="(shortcut, index) in shortcuts"
                    :key="shortcut.href"
                    :href="shortcut.href"
                    class="flex min-h-16 items-center gap-3 border-border px-4 py-3 hover:bg-muted/40"
                    :class="
                        index > 0 ? 'border-t sm:border-t-0 sm:border-l' : ''
                    "
                >
                    <component
                        :is="shortcut.icon"
                        class="size-6 shrink-0 text-brand"
                        aria-hidden="true"
                    />
                    <span class="min-w-0 flex-1">
                        <span class="block font-semibold text-foreground">{{
                            shortcut.label
                        }}</span>
                        <span class="block text-sm text-muted-foreground">{{
                            shortcut.text
                        }}</span>
                    </span>
                    <ChevronRight
                        class="size-5 text-muted-foreground"
                        aria-hidden="true"
                    />
                </Link>
            </nav>

            <section
                aria-labelledby="recent-orders-title"
                class="animate-rise overflow-hidden rounded-lg border border-border bg-card"
            >
                <div
                    class="flex items-center justify-between gap-3 border-b border-border px-4 py-3 sm:px-5"
                >
                    <h2
                        id="recent-orders-title"
                        class="plate-title text-lg text-foreground"
                    >
                        Tus últimos pedidos
                    </h2>
                    <Link
                        v-if="myOrders.length"
                        :href="SaleController.myOrders.url()"
                        class="inline-flex min-h-11 items-center gap-1 text-sm font-semibold text-foreground underline-offset-4 hover:underline"
                    >
                        Ver todos
                        <ChevronRight class="size-4" aria-hidden="true" />
                    </Link>
                </div>

                <EmptyRows
                    v-if="myOrders.length === 0"
                    :icon="ShoppingBag"
                    title="Todavía no compraste"
                    text="Cuando hagas tu primer pedido, aquí verás su estado y sus productos."
                >
                    <Link :href="home.url()" :class="primaryButtonClass">
                        <ShoppingBag class="size-5" aria-hidden="true" />
                        Ir a la tienda
                    </Link>
                </EmptyRows>

                <div v-else>
                    <OrderRow
                        v-for="order in myOrders"
                        :key="order.id"
                        :order="order"
                    >
                        <Link
                            v-if="order.delivery_type === 'delivery'"
                            :href="SaleController.myDeliveries.url()"
                            class="inline-flex min-h-11 items-center gap-2 text-sm font-semibold text-foreground underline underline-offset-4"
                        >
                            <Truck class="size-4" aria-hidden="true" />
                            Seguir el envío
                        </Link>
                    </OrderRow>
                </div>
            </section>
        </div>
    </AppLayout>
</template>
