<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import {
    BadgeCheck,
    CircleAlert,
    Clock,
    MapPin,
    MessageCircle,
    ShoppingBag,
    Store,
    Truck,
} from 'lucide-vue-next';
import { computed } from 'vue';
import type { RouteStop } from '@/components/hyper/DayRoute.vue';
import DayRoute from '@/components/hyper/DayRoute.vue';
import { soles, whatsappLink } from '@/components/storefront/format';
import StorePage from '@/components/storefront/StorePage.vue';
import { home } from '@/routes';

/**
 * Seguimiento del pedido sin cuenta (/pedido/{token}): el código en grande, el estado como ruta de
 * paradas (DayRoute), lo pedido con su total, la sede y cómo escribir a la tienda. Quien tiene el
 * enlace lo ve; no muestra datos de pago ni documentos (OrderTrackingController).
 */
type Order = {
    code: string;
    status: string;
    status_label: string;
    delivery_type: 'store' | 'delivery';
    created_at: string;
    paid: boolean;
    total: number;
    delivery_fee: number;
    contact_name: string | null;
    items: { name: string; quantity: number; sub_total: number }[];
    branch: {
        name: string;
        address: string | null;
        opening_time: string | null;
        closing_time: string | null;
    } | null;
};

const props = defineProps<{
    order: Order;
    store: { name: string; whatsapp: string | null };
}>();

/** Orden de los estados (OrderTrackingController::STEPS): completed equivale a entregado. */
const RANK: Record<string, number> = {
    pending_activation: 0,
    processing: 1,
    shipped: 2,
    in_transit: 3,
    delivered: 4,
    completed: 4,
};

type Step = { key: string; label: string; rank: number; note: string };
const steps = computed<Step[]>(() => {
    const isDelivery = props.order.delivery_type === 'delivery';
    const list: Step[] = [
        {
            key: 'received',
            label: 'Recibido',
            rank: 0,
            note: 'La tienda está revisando tu pedido.',
        },
        {
            key: 'preparing',
            label: 'Preparando',
            rank: 1,
            note: 'Estamos juntando tus productos.',
        },
    ];
    if (isDelivery) {
        list.push(
            {
                key: 'shipped',
                label: 'Enviado',
                rank: 2,
                note: 'Tu pedido salió de la tienda.',
            },
            {
                key: 'on-the-way',
                label: 'En camino',
                rank: 3,
                note: 'Está llegando a tu dirección.',
            },
        );
    }
    list.push({
        key: 'delivered',
        label: 'Entregado',
        rank: 4,
        note: '¡Gracias por tu compra!',
    });

    return list;
});

const failed = computed(() =>
    ['rejected', 'expired'].includes(props.order.status),
);
const currentRank = computed(() => RANK[props.order.status] ?? 0);
/** La parada actual es la última alcanzada (el recojo salta "Enviado" y "En camino"). */
const currentIndex = computed(() =>
    steps.value.reduce(
        (found, step, index) =>
            step.rank <= currentRank.value ? index : found,
        0,
    ),
);
const stops = computed<RouteStop[]>(() =>
    steps.value.map((step, index) => ({
        key: step.key,
        label: step.label,
        state:
            index < currentIndex.value ||
            (index === currentIndex.value && step.rank === 4)
                ? 'done'
                : index === currentIndex.value
                  ? 'now'
                  : 'pending',
        note: index === currentIndex.value ? step.note : null,
    })),
);
const isDelivered = computed(() => currentRank.value >= 4 && !failed.value);

const firstName = computed(
    () => props.order.contact_name?.trim().split(' ')[0] ?? null,
);
const createdAt = computed(() =>
    new Date(props.order.created_at).toLocaleString('es-PE', {
        timeZone: 'America/Lima',
        dateStyle: 'long',
        timeStyle: 'short',
    }),
);
const itemsCount = computed(() =>
    props.order.items.reduce((sum, item) => sum + item.quantity, 0),
);
const productsTotal = computed(
    () => props.order.total - props.order.delivery_fee,
);
const hours = computed(() => {
    const branch = props.order.branch;
    return branch?.opening_time && branch.closing_time
        ? `${branch.opening_time.slice(0, 5)} a ${branch.closing_time.slice(0, 5)}`
        : null;
});
const whatsapp = computed(() =>
    whatsappLink(
        props.store.whatsapp,
        `Hola, mi pedido es ${props.order.code}`,
    ),
);

const failure = computed(() =>
    props.order.status === 'expired'
        ? {
              title: 'Este pedido venció',
              text: 'La tienda no llegó a confirmarlo a tiempo y se anuló. Tus productos siguen en la tienda: puedes volver a pedirlos.',
          }
        : {
              title: 'La tienda no pudo atender este pedido',
              text: 'Escríbele por WhatsApp para saber qué pasó o vuelve a pedir tus productos.',
          },
);

const card = 'rounded-xl border border-border bg-card p-5 sm:p-6';
const buttonBase =
    'inline-flex h-12 items-center justify-center gap-2 rounded-md px-5 font-semibold transition-[filter]';
</script>

<template>
    <StorePage>
        <Head :title="`Pedido ${order.code} · ${store.name}`" />

        <div
            class="grid gap-6 lg:grid-cols-[minmax(0,1.6fr)_minmax(20rem,1fr)] lg:items-start xl:gap-8"
        >
            <section :class="card" aria-labelledby="order-code">
                <p class="text-sm font-medium text-muted-foreground">
                    <template v-if="firstName">Hola, {{ firstName }}. </template
                    >Tu pedido del {{ createdAt }}
                </p>
                <h1
                    id="order-code"
                    class="figure-poster mt-2 text-3xl sm:text-5xl 2xl:text-6xl"
                >
                    <span class="sr-only">Pedido </span>{{ order.code }}
                </h1>
                <div class="mt-3 flex flex-wrap items-center gap-2">
                    <span
                        class="inline-flex min-h-8 items-center gap-1.5 rounded-full px-3 text-sm font-semibold"
                        :class="
                            failed
                                ? 'bg-destructive/12 text-destructive dark:text-[color-mix(in_oklch,var(--destructive)_55%,white)]'
                                : isDelivered
                                  ? 'bg-success/15 text-foreground'
                                  : 'bg-now text-now-foreground'
                        "
                    >
                        <CircleAlert
                            v-if="failed"
                            class="size-4"
                            aria-hidden="true"
                        />
                        <BadgeCheck
                            v-else-if="isDelivered"
                            class="size-4 text-success"
                            aria-hidden="true"
                        />
                        Estado: {{ order.status_label }}
                    </span>
                    <span
                        class="inline-flex min-h-8 items-center gap-1.5 rounded-full border border-border px-3 text-sm"
                    >
                        <Truck
                            v-if="order.delivery_type === 'delivery'"
                            class="size-4"
                            aria-hidden="true"
                        />
                        <Store v-else class="size-4" aria-hidden="true" />
                        {{
                            order.delivery_type === 'delivery'
                                ? 'Delivery'
                                : 'Recojo en tienda'
                        }}
                    </span>
                    <span
                        v-if="order.paid"
                        class="inline-flex min-h-8 items-center gap-1.5 rounded-full border border-border px-3 text-sm"
                    >
                        <BadgeCheck
                            class="size-4 text-success"
                            aria-hidden="true"
                        />
                        Pagado
                    </span>
                </div>

                <div
                    v-if="failed"
                    role="status"
                    class="mt-6 flex gap-3 rounded-lg border border-destructive/40 bg-destructive/10 p-4"
                >
                    <CircleAlert
                        class="mt-0.5 size-5 shrink-0 text-destructive dark:text-[color-mix(in_oklch,var(--destructive)_55%,white)]"
                        aria-hidden="true"
                    />
                    <div>
                        <h2 class="font-semibold">{{ failure.title }}</h2>
                        <p class="mt-1 text-pretty text-muted-foreground">
                            {{ failure.text }}
                        </p>
                    </div>
                </div>
                <div v-else class="mt-8">
                    <h2 class="sr-only">Cómo va tu pedido</h2>
                    <DayRoute :stops="stops" />
                </div>

                <div class="mt-8 flex flex-col gap-2 sm:flex-row">
                    <a
                        v-if="whatsapp"
                        :href="whatsapp"
                        target="_blank"
                        rel="noopener"
                        :class="[
                            buttonBase,
                            'bg-success text-background hover:brightness-95',
                        ]"
                    >
                        <MessageCircle class="size-5" aria-hidden="true" />
                        Escribir a la tienda por WhatsApp
                    </a>
                    <Link
                        :href="home.url()"
                        :class="[
                            buttonBase,
                            whatsapp
                                ? 'border border-border hover:bg-secondary'
                                : 'bg-brand text-brand-foreground hover:brightness-95',
                        ]"
                    >
                        <ShoppingBag class="size-5" aria-hidden="true" />
                        {{ failed ? 'Volver a pedir' : 'Seguir comprando' }}
                    </Link>
                </div>
            </section>

            <div class="grid gap-6">
                <section :class="card" aria-labelledby="items-title">
                    <h2 id="items-title" class="plate-title text-xl">
                        Lo que pediste
                    </h2>
                    <p class="mt-1 text-sm text-muted-foreground tabular-nums">
                        {{ itemsCount }}
                        {{ itemsCount === 1 ? 'producto' : 'productos' }}
                    </p>
                    <ul class="mt-3 divide-y divide-border">
                        <li
                            v-for="(item, index) in order.items"
                            :key="index"
                            class="flex items-baseline justify-between gap-4 py-2.5"
                        >
                            <span class="min-w-0">
                                <span
                                    class="font-semibold text-muted-foreground tabular-nums"
                                    >{{ item.quantity }} ×
                                </span>
                                {{ item.name }}
                            </span>
                            <span class="shrink-0 text-right tabular-nums">{{
                                soles(item.sub_total)
                            }}</span>
                        </li>
                    </ul>
                    <dl
                        class="mt-2 space-y-1 border-t border-border pt-3 tabular-nums"
                    >
                        <div
                            v-if="order.delivery_fee > 0"
                            class="flex justify-between text-sm text-muted-foreground"
                        >
                            <dt>Productos</dt>
                            <dd>{{ soles(productsTotal) }}</dd>
                        </div>
                        <div
                            v-if="order.delivery_fee > 0"
                            class="flex justify-between text-sm text-muted-foreground"
                        >
                            <dt>Delivery</dt>
                            <dd>{{ soles(order.delivery_fee) }}</dd>
                        </div>
                        <div class="flex items-baseline justify-between pt-1">
                            <dt class="font-semibold">
                                Total{{ order.paid ? ' pagado' : ' a pagar' }}
                            </dt>
                            <dd class="figure-poster text-3xl">
                                {{ soles(order.total) }}
                            </dd>
                        </div>
                    </dl>
                </section>

                <section
                    v-if="order.branch"
                    :class="card"
                    aria-labelledby="branch-title"
                >
                    <h2 id="branch-title" class="plate-title text-xl">
                        {{
                            order.delivery_type === 'delivery'
                                ? 'Sale de'
                                : 'Recógelo en'
                        }}
                    </h2>
                    <p class="mt-2 text-lg font-semibold">
                        {{ order.branch.name }}
                    </p>
                    <p
                        v-if="order.branch.address"
                        class="mt-1 flex items-start gap-2 text-muted-foreground"
                    >
                        <MapPin
                            class="mt-1 size-4 shrink-0"
                            aria-hidden="true"
                        />
                        {{ order.branch.address }}
                    </p>
                    <p
                        v-if="hours"
                        class="mt-1 flex items-center gap-2 text-muted-foreground tabular-nums"
                    >
                        <Clock class="size-4 shrink-0" aria-hidden="true" />
                        Atiende de {{ hours }}
                    </p>
                </section>
            </div>
        </div>
    </StorePage>
</template>
