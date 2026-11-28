<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { MapPinned, ShoppingBag, Truck } from 'lucide-vue-next';
import OrderTrackingController from '@/actions/App/Http/Controllers/OrderTrackingController';
import SaleController from '@/actions/App/Http/Controllers/SaleController';
import EmptyRows from '@/components/people/EmptyRows.vue';
import OrderRow from '@/components/people/OrderRow.vue';
import type {
    CustomerOrder,
    CustomerOrderPage,
} from '@/components/people/orderTypes';
import SimplePager from '@/components/SimplePager.vue';
import StorePage from '@/components/storefront/StorePage.vue';
import { home } from '@/routes';

/**
 * Mis pedidos del cliente, dentro de la tienda (no en el panel): como en las grandes cadenas, la
 * cuenta del cliente es parte del sitio donde compra.
 */
defineProps<{
    orders: CustomerOrderPage;
}>();

/** El pedido online trae su enlace de seguimiento; los de caja no. */
const trackingUrl = (order: CustomerOrder) =>
    order.tracking_token
        ? OrderTrackingController.show.url(order.tracking_token)
        : null;

const action =
    'inline-flex min-h-11 items-center gap-2 text-sm font-semibold text-foreground underline underline-offset-4';
</script>

<template>
    <StorePage>
        <Head title="Mis pedidos" />

        <div class="mx-auto max-w-4xl space-y-6">
            <div class="flex flex-wrap items-end justify-between gap-4">
                <div>
                    <h1 class="plate-title text-4xl md:text-5xl">
                        Mis pedidos
                    </h1>
                    <p class="mt-2 text-muted-foreground">
                        Toca un pedido para ver sus productos.
                    </p>
                </div>
            </div>

            <section
                aria-label="Pedidos"
                class="overflow-hidden rounded-xl border border-border bg-card"
            >
                <EmptyRows
                    v-if="orders.data.length === 0"
                    :icon="ShoppingBag"
                    title="Todavía no tienes pedidos"
                    text="Elige tus productos en la tienda y pídelos con delivery o para recoger."
                >
                    <Link
                        :href="home.url()"
                        class="inline-flex h-12 items-center gap-2 rounded-md bg-brand px-5 font-semibold text-brand-foreground hover:brightness-95"
                    >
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
                            v-if="trackingUrl(order)"
                            :href="trackingUrl(order)!"
                            :class="action"
                        >
                            <MapPinned class="size-4" aria-hidden="true" />
                            Ver cómo va
                        </Link>
                        <Link
                            v-else-if="
                                order.delivery_type === 'delivery' &&
                                order.status !== 'delivered'
                            "
                            :href="SaleController.myDeliveries.url()"
                            :class="action"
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
    </StorePage>
</template>
