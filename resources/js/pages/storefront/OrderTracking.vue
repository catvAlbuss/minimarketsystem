<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { CheckCircle2, Circle, MessageCircle, Store } from 'lucide-vue-next';
import { computed } from 'vue';
import { soles, whatsappLink } from '@/components/storefront/format';

/**
 * Seguimiento del pedido sin cuenta (/pedido/{token}): estado como ruta de pasos, lo pedido y cómo
 * escribir a la tienda. Versión base: falta integrar la cabecera y el pie de la tienda.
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

const steps = computed(() =>
    props.order.delivery_type === 'delivery'
        ? [
              ['pending_activation', 'Recibido'],
              ['processing', 'Preparando'],
              ['in_transit', 'En camino'],
              ['delivered', 'Entregado'],
          ]
        : [
              ['pending_activation', 'Recibido'],
              ['processing', 'Preparando'],
              ['completed', 'Listo y entregado'],
          ],
);
const ORDER = [
    'pending_activation',
    'processing',
    'shipped',
    'in_transit',
    'delivered',
    'completed',
];
const failed = computed(() =>
    ['rejected', 'expired'].includes(props.order.status),
);
const reached = (status: string) =>
    !failed.value && ORDER.indexOf(props.order.status) >= ORDER.indexOf(status);

const whatsapp = computed(() =>
    whatsappLink(
        props.store.whatsapp,
        `Hola, mi pedido es ${props.order.code}`,
    ),
);
const createdAt = computed(() =>
    new Date(props.order.created_at).toLocaleString('es-PE', {
        timeZone: 'America/Lima',
        dateStyle: 'medium',
        timeStyle: 'short',
    }),
);
</script>

<template>
    <div class="min-h-screen bg-muted/40">
        <Head :title="`Pedido ${order.code} · ${store.name}`" />
        <header class="border-b bg-background">
            <div
                class="flex w-full items-center justify-between gap-4 px-4 py-4 sm:px-6 lg:px-8"
            >
                <Link href="/" class="plate-title text-xl">{{
                    store.name
                }}</Link>
                <Link
                    href="/"
                    class="inline-flex min-h-11 items-center gap-2 rounded-md border px-4 font-semibold hover:bg-accent"
                >
                    <Store class="size-5" /> Seguir comprando
                </Link>
            </div>
        </header>

        <main class="mx-auto grid w-full max-w-3xl gap-6 px-4 py-8">
            <section class="rounded-xl border bg-background p-6">
                <p class="text-sm text-muted-foreground">
                    Tu pedido · {{ createdAt }}
                </p>
                <h1 class="figure-poster text-4xl">{{ order.code }}</h1>
                <p class="mt-1 text-lg font-semibold">
                    {{ order.status_label }}
                </p>

                <p
                    v-if="failed"
                    class="mt-4 rounded-md bg-destructive/10 p-4 text-destructive"
                >
                    {{
                        order.status === 'expired'
                            ? 'El pedido venció porque no se confirmó a tiempo. Puedes volver a pedirlo.'
                            : 'La tienda no pudo atender este pedido. Escríbele para saber más.'
                    }}
                </p>
                <ol v-else class="mt-6 grid gap-4 sm:grid-flow-col">
                    <li
                        v-for="[status, label] in steps"
                        :key="status"
                        class="flex items-center gap-2"
                        :class="
                            reached(status)
                                ? 'font-semibold text-foreground'
                                : 'text-muted-foreground'
                        "
                    >
                        <CheckCircle2
                            v-if="reached(status)"
                            class="size-6 text-success"
                        />
                        <Circle v-else class="size-6" />
                        {{ label }}
                    </li>
                </ol>

                <a
                    v-if="whatsapp"
                    :href="whatsapp"
                    target="_blank"
                    rel="noopener"
                    class="mt-6 inline-flex min-h-12 items-center gap-2 rounded-lg bg-brand px-5 font-semibold text-brand-foreground hover:brightness-95"
                >
                    <MessageCircle class="size-5" /> Escribir a la tienda por
                    WhatsApp
                </a>
            </section>

            <section class="rounded-xl border bg-background p-6">
                <h2 class="plate-title mb-3 text-xl">Lo que pediste</h2>
                <ul class="divide-y">
                    <li
                        v-for="(item, index) in order.items"
                        :key="index"
                        class="flex justify-between gap-4 py-2"
                    >
                        <span>{{ item.quantity }} × {{ item.name }}</span>
                        <span class="tabular-nums">{{
                            soles(item.sub_total)
                        }}</span>
                    </li>
                </ul>
                <p
                    v-if="order.delivery_fee > 0"
                    class="flex justify-between pt-2 text-muted-foreground"
                >
                    <span>Delivery</span>
                    <span>{{ soles(order.delivery_fee) }}</span>
                </p>
                <p
                    class="mt-2 flex justify-between border-t pt-3 text-lg font-bold"
                >
                    <span>Total {{ order.paid ? '(pagado)' : '' }}</span>
                    <span>{{ soles(order.total) }}</span>
                </p>
            </section>

            <section
                v-if="order.branch"
                class="rounded-xl border bg-background p-6"
            >
                <h2 class="plate-title mb-2 text-xl">
                    {{
                        order.delivery_type === 'delivery'
                            ? 'Sale de'
                            : 'Recógelo en'
                    }}
                </h2>
                <p class="font-semibold">{{ order.branch.name }}</p>
                <p v-if="order.branch.address" class="text-muted-foreground">
                    {{ order.branch.address }}
                </p>
                <p
                    v-if="order.branch.opening_time"
                    class="text-muted-foreground"
                >
                    Atiende de {{ order.branch.opening_time }} a
                    {{ order.branch.closing_time }}
                </p>
            </section>
        </main>
    </div>
</template>
