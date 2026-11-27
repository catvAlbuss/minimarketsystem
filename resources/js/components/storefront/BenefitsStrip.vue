<script setup lang="ts">
import { Clock, ShieldCheck, Store, Truck, Wallet } from 'lucide-vue-next';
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
    /** La tienda cobra en línea (Culqi): se menciona el pago con tarjeta en la web. */
    onlinePayments: boolean;
}>();

const minDeliveryFee = computed(
    () =>
        props.deliveryConfig.base_fee +
        props.deliveryConfig.min_km * props.deliveryConfig.fee_per_km,
);

const item = 'flex items-center gap-3 px-4 py-3.5 sm:px-5 sm:py-4';
const badge =
    'flex size-11 shrink-0 items-center justify-center rounded-full bg-brand/10 text-brand dark:bg-secondary dark:text-foreground';
</script>

<template>
    <ul
        class="grid grid-cols-1 divide-y divide-border rounded-2xl border border-border bg-card text-card-foreground sm:grid-cols-2 sm:divide-y-0 lg:grid-cols-4 lg:divide-x"
        aria-label="Lo que ofrece la tienda"
    >
        <li :class="item">
            <span :class="badge"
                ><Truck class="size-5" aria-hidden="true"
            /></span>
            <p class="leading-tight">
                <span class="block font-bold">Delivery a tu casa</span>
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
        <li :class="item">
            <span :class="badge"
                ><Store class="size-5" aria-hidden="true"
            /></span>
            <p class="leading-tight">
                <span class="block font-bold">Recojo en tienda</span>
                <span class="text-sm text-muted-foreground"
                    >Sin costo de envío</span
                >
            </p>
        </li>
        <li :class="item">
            <span :class="badge"
                ><Clock class="size-5" aria-hidden="true"
            /></span>
            <p class="leading-tight">
                <span class="block font-bold">Horario</span>
                <span class="text-sm text-muted-foreground">{{
                    openingHours ?? 'Mira el horario de cada sede'
                }}</span>
            </p>
        </li>
        <li :class="item">
            <span :class="badge">
                <ShieldCheck
                    v-if="onlinePayments"
                    class="size-5"
                    aria-hidden="true"
                />
                <Wallet v-else class="size-5" aria-hidden="true" />
            </span>
            <p class="leading-tight">
                <span class="block font-bold">{{
                    onlinePayments
                        ? 'Pago seguro en línea'
                        : 'Paga como quieras'
                }}</span>
                <span class="text-sm text-muted-foreground">{{
                    onlinePayments
                        ? 'Tarjeta o Yape al comprar, o paga al recibir'
                        : 'Yape, Plin, efectivo o tarjeta'
                }}</span>
            </p>
        </li>
    </ul>
</template>
