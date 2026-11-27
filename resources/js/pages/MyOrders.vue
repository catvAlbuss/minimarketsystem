<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { ShoppingBag, Truck } from 'lucide-vue-next';
import SaleController from '@/actions/App/Http/Controllers/SaleController';
import RoutePlate from '@/components/hyper/RoutePlate.vue';
import { primaryButtonClass } from '@/components/people/controls';
import EmptyRows from '@/components/people/EmptyRows.vue';
import OrderRow from '@/components/people/OrderRow.vue';
import type { CustomerOrderPage } from '@/components/people/orderTypes';
import SimplePager from '@/components/SimplePager.vue';
import AppLayout from '@/layouts/app/AppSidebarLayout.vue';
import { dashboard, home } from '@/routes';

defineProps<{
    orders: CustomerOrderPage;
}>();
</script>

<template>
    <Head title="Mis pedidos" />

    <AppLayout
        :breadcrumbs="[
            { title: 'Mi cuenta', href: dashboard.url() },
            { title: 'Mis pedidos', href: SaleController.myOrders.url() },
        ]"
    >
        <div class="space-y-6">
            <RoutePlate
                as="h1"
                title="Mis pedidos"
                subtitle="Toca un pedido para ver sus productos."
            >
                <Link :href="home.url()" :class="primaryButtonClass">
                    <ShoppingBag class="size-5" aria-hidden="true" />
                    Seguir comprando
                </Link>
            </RoutePlate>

            <section
                aria-label="Pedidos"
                class="animate-rise overflow-hidden rounded-lg border border-border bg-card"
            >
                <EmptyRows
                    v-if="orders.data.length === 0"
                    :icon="ShoppingBag"
                    title="Todavía no tienes pedidos"
                    text="Elige tus productos en la tienda y pídelos con delivery o para recoger."
                >
                    <Link :href="home.url()" :class="primaryButtonClass">
                        <ShoppingBag class="size-5" aria-hidden="true" />
                        Ir a la tienda
                    </Link>
                </EmptyRows>

                <template v-else>
                    <OrderRow
                        v-for="order in orders.data"
                        :key="order.id"
                        :order="order"
                    >
                        <Link
                            v-if="
                                order.delivery_type === 'delivery' &&
                                order.status !== 'delivered'
                            "
                            :href="SaleController.myDeliveries.url()"
                            class="inline-flex min-h-11 items-center gap-2 text-sm font-semibold text-foreground underline underline-offset-4"
                        >
                            <Truck class="size-4" aria-hidden="true" />
                            Seguir el envío
                        </Link>
                    </OrderRow>
                    <SimplePager
                        class="border-t border-border"
                        :prev-url="orders.prev_page_url ?? null"
                        :next-url="orders.next_page_url ?? null"
                    />
                </template>
            </section>
        </div>
    </AppLayout>
</template>
