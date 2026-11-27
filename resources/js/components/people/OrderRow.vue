<script setup lang="ts">
import { ChevronDown, MapPin, Store, Truck } from 'lucide-vue-next';
import { computed } from 'vue';
import type { CustomerOrder } from '@/components/people/orderTypes';
import {
    formatDateTime,
    paymentLabel,
    saleStatus,
    voucherLabel,
} from '@/components/people/saleStatus';
import SaleStatusBadge from '@/components/people/SaleStatusBadge.vue';
import { formatInteger, formatMoney } from '@/lib/format';

/**
 * Un pedido del cliente como fila: número, fecha, estado y total a la vista; los productos se
 * despliegan con un toque. Lo anulado se estampa y su total va tachado.
 */
const props = withDefaults(
    defineProps<{ order: CustomerOrder; showVoucher?: boolean }>(),
    { showVoucher: false },
);

const isVoid = computed(() => saleStatus(props.order.status).tone === 'void');
const items = computed(() => props.order.sale_details ?? []);
const itemCount = computed(() =>
    items.value.reduce((sum, item) => sum + Number(item.quantity || 0), 0),
);
</script>

<template>
    <details class="group border-b border-border last:border-b-0">
        <summary
            class="flex min-h-11 cursor-pointer list-none items-start gap-3 px-4 py-4 hover:bg-muted/40 sm:items-center sm:px-5 [&::-webkit-details-marker]:hidden"
        >
            <span
                aria-hidden="true"
                class="mt-0.5 grid size-10 shrink-0 place-items-center rounded-full bg-muted text-muted-foreground sm:mt-0"
            >
                <Truck
                    v-if="order.delivery_type === 'delivery'"
                    class="size-5"
                />
                <Store v-else class="size-5" />
            </span>
            <span class="min-w-0 flex-1">
                <span class="block font-semibold text-foreground tabular-nums">
                    <template v-if="showVoucher"
                        >{{ voucherLabel(order.voucher) }}
                    </template>
                    <template v-else>Pedido </template>
                    {{ order.voucher_number ?? `#${order.id}` }}
                </span>
                <span class="block text-sm text-muted-foreground tabular-nums">
                    {{ formatDateTime(order.created_at) }} ·
                    {{ formatInteger(itemCount) }}
                    {{ itemCount === 1 ? 'producto' : 'productos' }}
                </span>
                <span class="mt-1.5 block">
                    <SaleStatusBadge :status="order.status" />
                </span>
            </span>
            <span class="flex shrink-0 flex-col items-end gap-1">
                <span
                    class="figure-poster text-2xl"
                    :class="
                        isVoid
                            ? 'text-muted-foreground line-through'
                            : 'text-foreground'
                    "
                    >{{ formatMoney(order.total) }}</span
                >
                <span
                    class="inline-flex items-center gap-1 text-sm font-medium text-muted-foreground"
                >
                    <span class="group-open:hidden">Ver detalle</span>
                    <span class="hidden group-open:inline">Ocultar</span>
                    <ChevronDown
                        class="size-4 transition-transform group-open:rotate-180"
                        aria-hidden="true"
                    />
                </span>
            </span>
        </summary>

        <div class="space-y-3 px-4 pb-5 sm:pr-5 sm:pl-[4.25rem]">
            <ul class="divide-y divide-border rounded-md border border-border">
                <li
                    v-for="item in items"
                    :key="item.id"
                    class="flex items-center gap-3 px-3 py-2.5"
                >
                    <img
                        v-if="item.product?.image"
                        :src="item.product.image"
                        alt=""
                        loading="lazy"
                        class="size-10 shrink-0 rounded-md bg-muted object-cover"
                    />
                    <span class="min-w-0 flex-1 text-base text-foreground">{{
                        item.product?.name ?? 'Producto ya no disponible'
                    }}</span>
                    <span class="text-sm text-muted-foreground tabular-nums"
                        >× {{ formatInteger(item.quantity) }}</span
                    >
                    <span
                        class="w-24 text-right font-semibold text-foreground tabular-nums"
                        >{{ formatMoney(item.sub_total) }}</span
                    >
                </li>
            </ul>
            <dl class="grid gap-x-6 gap-y-1 text-sm sm:grid-cols-2">
                <div v-if="order.payment_method" class="flex gap-2">
                    <dt class="text-muted-foreground">Pago:</dt>
                    <dd class="font-medium text-foreground">
                        {{ paymentLabel(order.payment_method) }}
                    </dd>
                </div>
                <div
                    v-if="order.delivery_fee && Number(order.delivery_fee) > 0"
                    class="flex gap-2"
                >
                    <dt class="text-muted-foreground">Delivery:</dt>
                    <dd class="font-medium text-foreground tabular-nums">
                        {{ formatMoney(order.delivery_fee) }}
                    </dd>
                </div>
                <div
                    v-if="order.customer_address"
                    class="flex gap-2 sm:col-span-2"
                >
                    <dt class="sr-only">Dirección de entrega</dt>
                    <MapPin
                        class="mt-0.5 size-4 shrink-0 text-muted-foreground"
                        aria-hidden="true"
                    />
                    <dd class="text-foreground">
                        {{ order.customer_address }}
                    </dd>
                </div>
            </dl>
            <slot />
        </div>
    </details>
</template>
