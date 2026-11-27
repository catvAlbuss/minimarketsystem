<script setup lang="ts">
import { Clock, Store, Truck, Wallet } from 'lucide-vue-next';
import { computed } from 'vue';
import type { DeliveryConfig } from '@/composables/useStorefront';
import { soles } from './format';

/**
 * Franja de confianza bajo la portada: solo datos que la tienda realmente ofrece
 * (tarifa de delivery del servidor, horario de la marca, medios de pago del checkout).
 */
const props = defineProps<{
    deliveryConfig: DeliveryConfig;
    /** La tarifa ya llegó del servidor (si no, no se muestra un monto supuesto). */
    deliveryReady: boolean;
    openingHours: string | null;
}>();

const minDeliveryFee = computed(
    () =>
        props.deliveryConfig.base_fee +
        props.deliveryConfig.min_km * props.deliveryConfig.fee_per_km,
);
</script>

<template>
    <ul
        class="grid grid-cols-1 divide-y divide-border rounded-lg border border-border bg-card text-card-foreground sm:grid-cols-2 sm:divide-y-0 lg:grid-cols-4 lg:divide-x"
        aria-label="Lo que ofrece la tienda"
    >
        <li class="flex items-start gap-3 px-4 py-3.5">
            <Truck class="mt-0.5 size-5 shrink-0" aria-hidden="true" />
            <p class="leading-tight">
                <span class="block font-semibold">Delivery</span>
                <span
                    v-if="deliveryReady"
                    class="text-sm text-muted-foreground tabular-nums"
                    >Desde {{ soles(minDeliveryFee) }}, hasta
                    {{ deliveryConfig.max_km }} km</span
                >
                <span v-else class="text-sm text-muted-foreground"
                    >Calcula el costo al pagar</span
                >
            </p>
        </li>
        <li class="flex items-start gap-3 px-4 py-3.5">
            <Store class="mt-0.5 size-5 shrink-0" aria-hidden="true" />
            <p class="leading-tight">
                <span class="block font-semibold">Recojo en tienda</span>
                <span class="text-sm text-muted-foreground"
                    >Sin costo de envío</span
                >
            </p>
        </li>
        <li class="flex items-start gap-3 px-4 py-3.5">
            <Clock class="mt-0.5 size-5 shrink-0" aria-hidden="true" />
            <p class="leading-tight">
                <span class="block font-semibold">Horario</span>
                <span class="text-sm text-muted-foreground">{{
                    openingHours ?? 'Mira el horario de cada sede'
                }}</span>
            </p>
        </li>
        <li class="flex items-start gap-3 px-4 py-3.5">
            <Wallet class="mt-0.5 size-5 shrink-0" aria-hidden="true" />
            <p class="leading-tight">
                <span class="block font-semibold">Paga como quieras</span>
                <span class="text-sm text-muted-foreground"
                    >Yape, Plin, efectivo o tarjeta</span
                >
            </p>
        </li>
    </ul>
</template>
