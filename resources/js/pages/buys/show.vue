<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import { ArrowLeft, ReceiptText, SearchX } from 'lucide-vue-next';
import { computed, ref, watch } from 'vue';
import BusyBar from '@/components/catalog/BusyBar.vue';
import EmptyBlock from '@/components/catalog/EmptyBlock.vue';
import { touchButton } from '@/components/catalog/fields';
import LoadFailed from '@/components/catalog/LoadFailed.vue';
import SearchField from '@/components/catalog/SearchField.vue';
import StateBadge from '@/components/catalog/StateBadge.vue';
import { useVisitLoading } from '@/components/catalog/useVisitLoading';
import RoutePlate from '@/components/hyper/RoutePlate.vue';
import SimplePager from '@/components/SimplePager.vue';
import { Button } from '@/components/ui/button';
import AppLayout from '@/layouts/AppLayout.vue';
import { formatInteger, formatMoney } from '@/lib/format';
import buyDetailsRoutes from '@/routes/buy_details';
import buysRoutes from '@/routes/buys';
import { type BreadcrumbItem } from '@/types';
import type { BuyDetail } from '@/types/buys';

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Compras', href: buysRoutes.index.url() },
    { title: 'Detalle de compras', href: buyDetailsRoutes.index.url() },
];

// Paginado en el servidor (simplePaginate); la búsqueda también se resuelve allí.
const props = defineProps<{
    buy_details: {
        data: BuyDetail[];
        prev_page_url: string | null;
        next_page_url: string | null;
        from?: number | null;
        to?: number | null;
    };
    filters: { search: string };
}>();

const { loading, failed, retry } = useVisitLoading();

const search = ref(props.filters.search);
let searchTimer: ReturnType<typeof setTimeout> | undefined;
watch(search, () => {
    clearTimeout(searchTimer);
    searchTimer = setTimeout(
        () =>
            router.get(
                buyDetailsRoutes.index.url(),
                { search: search.value || undefined },
                { preserveState: true, preserveScroll: true, replace: true },
            ),
        300,
    );
});

// Totales de los registros mostrados (la página actual).
const filteredDetails = computed(() => props.buy_details.data);

const totalItems = computed(() =>
    filteredDetails.value.reduce(
        (sum, detail) => sum + Number(detail.quantity ?? 0),
        0,
    ),
);
const totalAmount = computed(() =>
    filteredDetails.value.reduce(
        (sum, detail) => sum + Number(detail.sub_total ?? 0),
        0,
    ),
);

/** Pedido por caja: «3 × Caja x24» (quantity está en unidades). */
const packLabel = (detail: BuyDetail): string | null => {
    const units = Number(detail.presentation_units ?? 0);
    if (units <= 1) {
        return null;
    }

    return `${Math.floor(Number(detail.quantity) / units)} × ${detail.presentation_name ?? `Caja x${units}`}`;
};

const STATUS: Record<string, { label: string; tone: 'ok' | 'warn' | 'muted' }> =
    {
        delivered: { label: 'Entregado', tone: 'ok' },
        pending: { label: 'Pendiente', tone: 'warn' },
        cancelled: { label: 'Cancelado', tone: 'muted' },
    };

const formatDate = (value?: string): string => {
    if (!value) {
        return '—';
    }
    const date = new Date(value);

    return Number.isNaN(date.getTime())
        ? value
        : date.toLocaleDateString('es-PE', {
              day: '2-digit',
              month: 'short',
              year: 'numeric',
          });
};
</script>

<template>
    <Head title="Detalle de compras" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <div class="space-y-5">
            <RoutePlate
                as="h1"
                title="Detalle de compras"
                subtitle="Cada producto comprado, con su costo y el estado de la compra."
            >
                <Button as-child variant="outline" :class="touchButton">
                    <Link :href="buysRoutes.index.url()">
                        <ArrowLeft aria-hidden="true" class="size-5" />
                        Volver a compras
                    </Link>
                </Button>
            </RoutePlate>

            <div
                class="grid gap-4 lg:grid-cols-[minmax(0,1fr)_auto] lg:items-end"
            >
                <div class="max-w-xl">
                    <SearchField
                        v-model="search"
                        label="Buscar por N.° de comprobante, producto o código"
                        :loading="loading && search !== ''"
                    />
                </div>
                <dl
                    v-if="filteredDetails.length > 0"
                    class="flex flex-wrap gap-x-8 gap-y-2"
                    aria-label="Totales de esta página"
                >
                    <div>
                        <dt class="text-sm text-muted-foreground">Unidades</dt>
                        <dd class="figure-poster text-3xl">
                            {{ formatInteger(totalItems) }}
                        </dd>
                    </div>
                    <div>
                        <dt class="text-sm text-muted-foreground">
                            Subtotal de esta página
                        </dt>
                        <dd class="figure-poster text-3xl">
                            {{ formatMoney(totalAmount) }}
                        </dd>
                    </div>
                </dl>
            </div>

            <LoadFailed v-if="failed" @retry="retry" />

            <section
                aria-label="Productos comprados"
                class="overflow-hidden rounded-lg border bg-card"
                :aria-busy="loading"
            >
                <BusyBar :active="loading" />
                <EmptyBlock
                    v-if="filteredDetails.length === 0 && search"
                    :icon="SearchX"
                    title="Nada coincide"
                    text="El comprobante se busca completo (ej.: F001-001245). Para productos, basta parte del nombre o el código."
                />
                <EmptyBlock
                    v-else-if="filteredDetails.length === 0"
                    :icon="ReceiptText"
                    title="Aún no hay compras con productos"
                    text="Los pedidos de reposición aparecen aquí con cada producto y su costo."
                />
                <template v-else>
                    <table
                        class="hidden w-full text-sm transition-opacity md:table"
                        :class="loading ? 'opacity-60' : ''"
                    >
                        <thead
                            class="border-b bg-muted/60 text-left text-xs font-semibold text-muted-foreground"
                        >
                            <tr>
                                <th scope="col" class="px-4 py-3">
                                    Comprobante
                                </th>
                                <th scope="col" class="px-4 py-3">Producto</th>
                                <th
                                    scope="col"
                                    class="hidden px-4 py-3 lg:table-cell"
                                >
                                    Proveedor
                                </th>
                                <th scope="col" class="px-4 py-3 text-right">
                                    Cantidad
                                </th>
                                <th scope="col" class="px-4 py-3 text-right">
                                    Costo unit.
                                </th>
                                <th scope="col" class="px-4 py-3 text-right">
                                    Subtotal
                                </th>
                                <th scope="col" class="px-4 py-3">Estado</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y">
                            <tr
                                v-for="detail in filteredDetails"
                                :key="detail.id"
                                class="transition-colors hover:bg-accent/50"
                            >
                                <td class="px-4 py-2.5">
                                    <p
                                        class="max-w-[14rem] truncate font-semibold tabular-nums"
                                    >
                                        {{
                                            detail.buy?.voucher_number ??
                                            `Compra ${detail.id_buys}`
                                        }}
                                    </p>
                                    <p class="text-xs text-muted-foreground">
                                        {{
                                            formatDate(
                                                detail.buy?.date_time ||
                                                    detail.buy?.created_at,
                                            )
                                        }}
                                    </p>
                                </td>
                                <td class="px-4 py-2.5">
                                    <p class="font-medium">
                                        {{
                                            detail.product?.name ??
                                            `Producto ${detail.id_products}`
                                        }}
                                    </p>
                                    <p
                                        class="text-xs text-muted-foreground tabular-nums"
                                    >
                                        {{ detail.product?.code }}
                                    </p>
                                </td>
                                <td
                                    class="hidden px-4 py-2.5 text-muted-foreground lg:table-cell"
                                >
                                    {{
                                        detail.buy?.provider?.company_name ??
                                        '—'
                                    }}
                                </td>
                                <td class="px-4 py-2.5 text-right tabular-nums">
                                    {{ formatInteger(detail.quantity) }}
                                    <span
                                        v-if="packLabel(detail)"
                                        class="block text-xs text-muted-foreground"
                                        >{{ packLabel(detail) }}</span
                                    >
                                </td>
                                <td
                                    class="px-4 py-2.5 text-right whitespace-nowrap text-muted-foreground tabular-nums"
                                >
                                    {{ formatMoney(detail.unit_price) }}
                                </td>
                                <td
                                    class="px-4 py-2.5 text-right font-semibold whitespace-nowrap tabular-nums"
                                >
                                    {{ formatMoney(detail.sub_total) }}
                                </td>
                                <td class="px-4 py-2.5">
                                    <StateBadge
                                        v-if="detail.buy?.payment_status"
                                        :tone="
                                            STATUS[detail.buy.payment_status]
                                                ?.tone ?? 'muted'
                                        "
                                        :label="
                                            STATUS[detail.buy.payment_status]
                                                ?.label ??
                                            detail.buy.payment_status
                                        "
                                    />
                                </td>
                            </tr>
                        </tbody>
                    </table>

                    <ul
                        class="divide-y transition-opacity md:hidden"
                        :class="loading ? 'opacity-60' : ''"
                    >
                        <li
                            v-for="detail in filteredDetails"
                            :key="detail.id"
                            class="flex items-start gap-3 px-4 py-3"
                        >
                            <div class="min-w-0 flex-1">
                                <p class="truncate font-semibold">
                                    {{
                                        detail.product?.name ??
                                        `Producto ${detail.id_products}`
                                    }}
                                </p>
                                <p
                                    class="truncate text-xs text-muted-foreground tabular-nums"
                                >
                                    {{ detail.buy?.voucher_number }} ·
                                    {{
                                        formatDate(
                                            detail.buy?.date_time ||
                                                detail.buy?.created_at,
                                        )
                                    }}
                                </p>
                                <p
                                    class="text-sm text-muted-foreground tabular-nums"
                                >
                                    <template v-if="packLabel(detail)"
                                        >{{ packLabel(detail) }} =
                                        {{ formatInteger(detail.quantity) }}
                                        u.</template
                                    >
                                    <template v-else
                                        >{{ formatInteger(detail.quantity) }} ×
                                        {{
                                            formatMoney(detail.unit_price)
                                        }}</template
                                    >
                                </p>
                            </div>
                            <div class="text-right">
                                <p class="font-bold tabular-nums">
                                    {{ formatMoney(detail.sub_total) }}
                                </p>
                                <StateBadge
                                    v-if="detail.buy?.payment_status"
                                    class="mt-1"
                                    :tone="
                                        STATUS[detail.buy.payment_status]
                                            ?.tone ?? 'muted'
                                    "
                                    :label="
                                        STATUS[detail.buy.payment_status]
                                            ?.label ?? detail.buy.payment_status
                                    "
                                />
                            </div>
                        </li>
                    </ul>
                </template>
                <SimplePager
                    class="border-t"
                    :prev-url="props.buy_details.prev_page_url"
                    :next-url="props.buy_details.next_page_url"
                    :from="props.buy_details.from"
                    :to="props.buy_details.to"
                    noun="productos comprados"
                />
            </section>
        </div>
    </AppLayout>
</template>
