<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { MapPin, ShoppingBag, Truck } from 'lucide-vue-next';
import SaleController from '@/actions/App/Http/Controllers/SaleController';
import DayRoute from '@/components/hyper/DayRoute.vue';
import type { RouteStop } from '@/components/hyper/DayRoute.vue';
import RoutePlate from '@/components/hyper/RoutePlate.vue';
import { primaryButtonClass } from '@/components/people/controls';
import EmptyRows from '@/components/people/EmptyRows.vue';
import OrderRow from '@/components/people/OrderRow.vue';
import type { CustomerOrder } from '@/components/people/orderTypes';
import { formatDateTime, saleStatus } from '@/components/people/saleStatus';
import AppLayout from '@/layouts/app/AppSidebarLayout.vue';
import { dashboard, home } from '@/routes';

defineProps<{
    deliveries: CustomerOrder[];
}>();

/**
 * El envío como una ruta con paradas: lo hecho en la tinta de la marca, la parada actual en el
 * amarillo "ahora". Un pedido rechazado o expirado no tiene ruta: se estampa.
 */
const STEPS: { key: string; label: string; statuses: string[] }[] = [
    {
        key: 'received',
        label: 'Recibido',
        statuses: ['pending', 'pending_activation'],
    },
    { key: 'processing', label: 'Preparando', statuses: ['processing'] },
    { key: 'shipped', label: 'Enviado', statuses: ['shipped', 'completed'] },
    {
        key: 'on_the_way',
        label: 'En camino',
        statuses: ['in_transit', 'out_for_delivery'],
    },
    { key: 'delivered', label: 'Entregado', statuses: ['delivered'] },
];

const stopsFor = (delivery: CustomerOrder): RouteStop[] => {
    const current = Math.max(
        STEPS.findIndex((step) => step.statuses.includes(delivery.status)),
        0,
    );
    const finished = delivery.status === 'delivered';

    return STEPS.map((step, index) => ({
        key: step.key,
        label: step.label,
        time: index === 0 ? formatDateTime(delivery.created_at) : null,
        state:
            index < current || (finished && index === current)
                ? 'done'
                : index === current
                  ? 'now'
                  : 'pending',
    }));
};
</script>

<template>
    <Head title="Mis envíos" />

    <AppLayout
        :breadcrumbs="[
            { title: 'Mi cuenta', href: dashboard.url() },
            { title: 'Mis envíos', href: SaleController.myDeliveries.url() },
        ]"
    >
        <div class="space-y-6">
            <RoutePlate
                as="h1"
                title="Mis envíos"
                subtitle="Dónde está cada pedido con delivery. La parada amarilla es donde va ahora."
            />

            <EmptyRows
                v-if="deliveries.length === 0"
                class="rounded-lg border border-border bg-card"
                :icon="Truck"
                title="No tienes envíos"
                text="Cuando pidas con delivery, aquí podrás seguir tu pedido paso a paso."
            >
                <Link :href="home.url()" :class="primaryButtonClass">
                    <ShoppingBag class="size-5" aria-hidden="true" />
                    Ir a la tienda
                </Link>
            </EmptyRows>

            <ol v-else class="space-y-4">
                <li
                    v-for="delivery in deliveries"
                    :key="delivery.id"
                    class="animate-rise overflow-hidden rounded-lg border border-border bg-card"
                >
                    <div class="space-y-4 px-4 pt-4 pb-5 sm:px-5">
                        <div
                            v-if="saleStatus(delivery.status).stamp"
                            class="flex flex-wrap items-center gap-4"
                        >
                            <span
                                class="plate-title inline-block -rotate-6 rounded-md border-4 border-destructive px-3 py-1 text-3xl text-destructive"
                                >{{ saleStatus(delivery.status).stamp }}</span
                            >
                            <p class="text-base text-muted-foreground">
                                Este pedido no salió. Si ya pagaste, escribe a
                                la tienda con el número de pedido.
                            </p>
                        </div>
                        <DayRoute v-else :stops="stopsFor(delivery)" />
                        <p
                            v-if="delivery.customer_address"
                            class="flex items-start gap-2 text-base text-foreground"
                        >
                            <MapPin
                                class="mt-1 size-4 shrink-0 text-muted-foreground"
                                aria-hidden="true"
                            />
                            <span>
                                {{ delivery.customer_address }}
                                <span
                                    v-if="delivery.delivery_distance"
                                    class="text-muted-foreground tabular-nums"
                                    >· {{ delivery.delivery_distance }} km</span
                                >
                            </span>
                        </p>
                    </div>
                    <div class="border-t border-border">
                        <OrderRow :order="delivery" />
                    </div>
                </li>
            </ol>
        </div>
    </AppLayout>
</template>
