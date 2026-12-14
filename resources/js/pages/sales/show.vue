<script setup lang="ts">
import { Head, Link, router, useForm, usePage } from '@inertiajs/vue3';
import {
    BadgeCheck,
    Eye,
    Filter,
    LoaderCircle,
    Mail,
    MapPin,
    MessageCircle,
    Phone,
    Plus,
    ReceiptText,
    Search,
    Trash2,
} from 'lucide-vue-next';
import { computed, ref } from 'vue';
import SaleController from '@/actions/App/Http/Controllers/SaleController';
import RoutePlate from '@/components/hyper/RoutePlate.vue';
import {
    controlClass,
    dangerRowActionClass,
    primaryButtonClass,
    rowActionClass,
    secondaryButtonClass,
} from '@/components/people/controls';
import EmptyRows from '@/components/people/EmptyRows.vue';
import ListSkeleton from '@/components/people/ListSkeleton.vue';
import {
    formatDateTime,
    paymentLabel,
    salePaymentLabel,
    SALE_STATUS_FILTERS,
    saleStatus,
    voucherLabel,
} from '@/components/people/saleStatus';
import SaleStatusBadge from '@/components/people/SaleStatusBadge.vue';
import SimplePager from '@/components/SimplePager.vue';
import { whatsappLink } from '@/components/storefront/format';
import {
    Sheet,
    SheetContent,
    SheetDescription,
    SheetHeader,
    SheetTitle,
} from '@/components/ui/sheet';
import { useAlerts } from '@/composables/useAlerts';
import AppLayout from '@/layouts/AppLayout.vue';
import { formatDay, formatInteger, formatMoney, toNumber } from '@/lib/format';
import { type BreadcrumbItem } from '@/types';

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Ventas', href: SaleController.index.url() },
    { title: 'Historial', href: SaleController.history.url() },
];

type Sale = {
    id: number;
    voucher_number: string;
    igv: number;
    total: number;
    payment_method: 'cash' | 'card' | 'yape' | 'plin';
    /** Pago dividido: cuánto entró por cada medio; null = un solo medio. */
    payments: { method: string; amount: number }[] | null;
    voucher: 'ticket' | 'invoice';
    date_time: string;
    delivery_type: 'store' | 'delivery';
    delivery_distance: number | null;
    delivery_fee: number;
    payment_capture: string | null;
    operation_number: string | null;
    status: string;
    // Contacto del pedido online (se guarda en el pedido, no en la ficha del cliente).
    contact_name: string | null;
    contact_document: string | null;
    contact_phone: string | null;
    contact_email: string | null;
    customer_address: string | null;
    customer: {
        name: string;
        last_name: string;
        dni?: string;
    } | null;
    user: {
        name: string;
        lastname: string;
    } | null;
    sale_details: {
        id: number;
        id_products: number;
        quantity: number;
        sub_total: number;
        presentation_name?: string | null;
        presentation_units?: number | null;
        product: {
            name: string;
            code: string;
            category: { name: string; branch?: { name: string } } | null;
        } | null;
    }[];
};

// simplePaginate del servidor: anterior/siguiente, sin contar toda la historia.
type SimplePage<T> = {
    data: T[];
    next_page_url: string | null;
    prev_page_url: string | null;
};

const props = defineProps<{
    sales: SimplePage<Sale>;
    filters: {
        search: string;
        date_from: string;
        date_to: string;
        status: string | null;
    };
    show_igv: boolean;
}>();

const salesList = computed(() => props.sales.data);

const alerts = useAlerts();

// Sin permiso, la acción no se muestra (el servidor igual la rechaza).
const page = usePage();

// Contacto del pedido web: WhatsApp con el mensaje listo y llamada directa.
const storeName = computed(
    () => (page.props.tenant as { name?: string } | null)?.name ?? 'la tienda',
);
const formatPhone = (phone: string) =>
    phone.replace(/^(\d{3})(\d{3})(\d{3})$/, '$1 $2 $3');
const contactWhatsapp = (sale: Sale) => {
    const firstName = sale.contact_name?.trim().split(' ')[0];
    const greeting = firstName ? `Hola ${firstName}` : 'Hola';

    return whatsappLink(
        sale.contact_phone,
        `${greeting}, te escribimos de ${storeName.value} por tu pedido ${sale.voucher_number}.`,
    );
};

const permissions = computed<string[]>(
    () =>
        ((page.props.auth as { user?: { permissions?: string[] } } | undefined)
            ?.user?.permissions as string[] | undefined) ?? [],
);
const canDelete = computed(() => permissions.value.includes('delete sales'));
const canConfirm = computed(() => permissions.value.includes('confirm sales'));
const flashError = computed(
    () => (page.props.flash as { error?: string | null } | undefined)?.error,
);

// ── Filtros (servidor) ──
const filterForm = ref({
    ...props.filters,
    status: props.filters.status ?? '',
});
const loading = ref(false);
const applyFilters = () => {
    router.get(
        SaleController.history.url(),
        {
            search: filterForm.value.search || undefined,
            date_from: filterForm.value.date_from || undefined,
            date_to: filterForm.value.date_to || undefined,
            status: filterForm.value.status || undefined,
        },
        {
            preserveScroll: true,
            preserveState: true,
            onStart: () => (loading.value = true),
            onFinish: () => (loading.value = false),
        },
    );
};

const rangeLabel = computed(() => {
    const count = salesList.value.length;
    const range = `${formatDay(props.filters.date_from)} al ${formatDay(props.filters.date_to)}`;

    return `${formatInteger(count)} ${count === 1 ? 'venta' : 'ventas'} en esta página · del ${range}`;
});

const pageTotal = computed(() =>
    salesList.value
        .filter((s) => saleStatus(s.status).tone !== 'void')
        .reduce((sum, s) => sum + toNumber(s.total), 0),
);

const customerName = (sale: Sale) =>
    sale.customer
        ? `${sale.customer.name} ${sale.customer.last_name || ''}`.trim()
        : (sale.contact_name ?? 'Cliente sin nombre');

const sellerName = (sale: Sale) =>
    sale.user
        ? `${sale.user.name} ${sale.user.lastname || ''}`.trim()
        : 'Tienda online';

// ── Acciones ──
const deleteForm = useForm({});
const confirmForm = useForm({});

const remove = async (sale: Sale): Promise<void> => {
    const confirmed = await alerts.confirm(
        `¿Anular la venta ${sale.voucher_number}?`,
        'La venta se elimina del historial y los productos vuelven al stock.',
        { confirmText: 'Sí, anular', danger: true },
    );
    if (!confirmed) {
        return;
    }
    deleteForm.delete(SaleController.destroy.url(sale.id), {
        preserveScroll: true,
        onSuccess: () => {
            detailsOpen.value = false;
            alerts.toast('Venta anulada');
        },
    });
};

const detailsOpen = ref(false);
const selectedSale = ref<Sale | null>(null);

const openDetails = (sale: Sale) => {
    selectedSale.value = sale;
    detailsOpen.value = true;
};

const confirmSale = async (sale: Sale): Promise<void> => {
    const confirmed = await alerts.confirm(
        '¿Ya recibiste el pago?',
        `Revisa en tu ${paymentLabel(sale.payment_method)} la operación ${sale.operation_number ?? ''} por ${formatMoney(sale.total)}. Al validar, la venta queda completada.`,
        { confirmText: 'Sí, validar pago' },
    );
    if (!confirmed) {
        return;
    }
    confirmForm.post(SaleController.confirm.url(sale.id), {
        preserveScroll: true,
        onSuccess: () => {
            if (selectedSale.value && selectedSale.value.id === sale.id) {
                selectedSale.value.status = 'completed';
            }
            alerts.toast('Pago validado');
        },
    });
};

/** IGV incluido en el precio: la base se obtiene dividiendo entre (1 + tasa). */
const breakdown = computed(() => {
    const sale = selectedSale.value;
    if (!sale) {
        return { base: 0, igv: 0, fee: 0, total: 0, rate: 0 };
    }
    const total = toNumber(sale.total);
    const fee = toNumber(sale.delivery_fee);
    const rate = toNumber(sale.igv);
    const goods = total - fee;
    const base = rate > 0 ? goods / (1 + rate) : goods;

    return { base, igv: goods - base, fee, total, rate };
});
</script>

<template>
    <Head title="Historial de ventas" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <div class="space-y-6">
            <RoutePlate
                as="h1"
                title="Historial de ventas"
                subtitle="Busca una venta por su número, el DNI o el nombre del cliente."
            >
                <Link
                    :href="SaleController.index.url()"
                    :class="primaryButtonClass"
                >
                    <Plus class="size-5" aria-hidden="true" />
                    Nueva venta
                </Link>
            </RoutePlate>

            <form
                class="grid gap-3 rounded-lg border border-border bg-card p-4 sm:grid-cols-2 lg:grid-cols-[minmax(0,2fr)_repeat(3,minmax(0,1fr))_auto] lg:items-end"
                role="search"
                @submit.prevent="applyFilters"
            >
                <div class="grid gap-1.5 sm:col-span-2 lg:col-span-1">
                    <label
                        for="h-search"
                        class="text-sm font-semibold text-foreground"
                        >Buscar</label
                    >
                    <div class="relative">
                        <Search
                            class="pointer-events-none absolute top-1/2 left-3 size-5 -translate-y-1/2 text-muted-foreground"
                            aria-hidden="true"
                        />
                        <input
                            id="h-search"
                            v-model="filterForm.search"
                            type="search"
                            placeholder="N.° de comprobante, DNI o nombre"
                            :class="[controlClass, 'pl-10']"
                        />
                    </div>
                </div>
                <div class="grid gap-1.5">
                    <label
                        for="h-from"
                        class="text-sm font-semibold text-foreground"
                        >Desde</label
                    >
                    <input
                        id="h-from"
                        v-model="filterForm.date_from"
                        type="date"
                        :class="controlClass"
                    />
                </div>
                <div class="grid gap-1.5">
                    <label
                        for="h-to"
                        class="text-sm font-semibold text-foreground"
                        >Hasta</label
                    >
                    <input
                        id="h-to"
                        v-model="filterForm.date_to"
                        type="date"
                        :min="filterForm.date_from"
                        :class="controlClass"
                    />
                </div>
                <div class="grid gap-1.5">
                    <label
                        for="h-status"
                        class="text-sm font-semibold text-foreground"
                        >Estado</label
                    >
                    <select
                        id="h-status"
                        v-model="filterForm.status"
                        :class="controlClass"
                    >
                        <option value="">Todos</option>
                        <option
                            v-for="(label, value) in SALE_STATUS_FILTERS"
                            :key="value"
                            :value="value"
                        >
                            {{ label }}
                        </option>
                    </select>
                </div>
                <button
                    type="submit"
                    :class="[
                        secondaryButtonClass,
                        'sm:col-span-2 lg:col-span-1',
                    ]"
                    :disabled="loading"
                >
                    <LoaderCircle
                        v-if="loading"
                        class="size-5 animate-spin"
                        aria-hidden="true"
                    />
                    <Filter v-else class="size-5" aria-hidden="true" />
                    Buscar
                </button>
            </form>

            <p
                v-if="flashError"
                role="alert"
                class="rounded-md border border-destructive/30 bg-destructive/10 px-4 py-3 text-base font-medium text-destructive"
            >
                {{ flashError }}
            </p>

            <section
                aria-labelledby="history-title"
                class="animate-rise overflow-hidden rounded-lg border border-border bg-card"
            >
                <div
                    class="flex flex-wrap items-baseline justify-between gap-x-4 gap-y-1 border-b border-border px-4 py-3"
                >
                    <h2
                        id="history-title"
                        class="text-sm text-muted-foreground tabular-nums"
                        aria-live="polite"
                    >
                        {{ rangeLabel }}
                    </h2>
                    <p
                        v-if="salesList.length"
                        class="text-sm text-muted-foreground"
                    >
                        Suman
                        <strong class="figure-poster text-xl text-foreground">{{
                            formatMoney(pageTotal)
                        }}</strong>
                        <span class="sr-only">(sin contar las anuladas)</span>
                    </p>
                </div>

                <ListSkeleton v-if="loading" :rows="8" />

                <EmptyRows
                    v-else-if="salesList.length === 0"
                    :icon="ReceiptText"
                    title="No hay ventas con estos filtros"
                    text="Amplía las fechas o elige «Todos» en el estado."
                >
                    <Link
                        :href="SaleController.index.url()"
                        :class="primaryButtonClass"
                    >
                        <Plus class="size-5" aria-hidden="true" />
                        Registrar una venta
                    </Link>
                </EmptyRows>

                <template v-else>
                    <div class="hidden overflow-x-auto md:block">
                        <table class="w-full text-base">
                            <thead
                                class="border-b border-border bg-muted/50 text-left text-sm text-muted-foreground"
                            >
                                <tr>
                                    <th
                                        scope="col"
                                        class="px-4 py-3 font-semibold"
                                    >
                                        Comprobante
                                    </th>
                                    <th
                                        scope="col"
                                        class="px-4 py-3 font-semibold"
                                    >
                                        Cliente
                                    </th>
                                    <th
                                        scope="col"
                                        class="hidden px-4 py-3 font-semibold xl:table-cell"
                                    >
                                        Vendió
                                    </th>
                                    <th
                                        scope="col"
                                        class="px-4 py-3 font-semibold"
                                    >
                                        Pago
                                    </th>
                                    <th
                                        scope="col"
                                        class="px-4 py-3 font-semibold"
                                    >
                                        Estado
                                    </th>
                                    <th
                                        scope="col"
                                        class="px-4 py-3 text-right font-semibold"
                                    >
                                        Total
                                    </th>
                                    <th scope="col" class="px-4 py-3">
                                        <span class="sr-only">Acciones</span>
                                    </th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-border">
                                <tr
                                    v-for="s in salesList"
                                    :key="s.id"
                                    class="hover:bg-muted/40"
                                    :class="
                                        saleStatus(s.status).tone === 'void'
                                            ? 'bg-destructive/[0.03]'
                                            : ''
                                    "
                                >
                                    <td class="px-4 py-2.5">
                                        <p
                                            class="font-semibold text-foreground tabular-nums"
                                        >
                                            {{ s.voucher_number }}
                                        </p>
                                        <p
                                            class="text-sm text-muted-foreground tabular-nums"
                                        >
                                            {{ voucherLabel(s.voucher) }} ·
                                            {{ formatDateTime(s.date_time) }}
                                        </p>
                                    </td>
                                    <td class="max-w-56 px-4 py-2.5">
                                        <p class="truncate">
                                            {{ customerName(s) }}
                                        </p>
                                        <p
                                            v-if="
                                                s.delivery_type === 'delivery'
                                            "
                                            class="text-sm text-muted-foreground"
                                        >
                                            Delivery
                                        </p>
                                    </td>
                                    <td
                                        class="hidden px-4 py-2.5 text-sm xl:table-cell"
                                    >
                                        {{ sellerName(s) }}
                                    </td>
                                    <td class="px-4 py-2.5 text-sm">
                                        {{ salePaymentLabel(s) }}
                                    </td>
                                    <td class="px-4 py-2.5">
                                        <SaleStatusBadge :status="s.status" />
                                    </td>
                                    <td
                                        class="px-4 py-2.5 text-right font-semibold whitespace-nowrap tabular-nums"
                                        :class="
                                            saleStatus(s.status).tone === 'void'
                                                ? 'text-muted-foreground line-through'
                                                : 'text-foreground'
                                        "
                                    >
                                        {{ formatMoney(s.total) }}
                                    </td>
                                    <td class="px-2 py-1.5">
                                        <div class="flex justify-end gap-1">
                                            <button
                                                type="button"
                                                :class="rowActionClass"
                                                @click="openDetails(s)"
                                            >
                                                <Eye
                                                    class="size-4"
                                                    aria-hidden="true"
                                                />
                                                Ver
                                                <span class="sr-only">{{
                                                    s.voucher_number
                                                }}</span>
                                            </button>
                                            <button
                                                v-if="canDelete"
                                                type="button"
                                                :class="dangerRowActionClass"
                                                :disabled="
                                                    deleteForm.processing
                                                "
                                                @click="remove(s)"
                                            >
                                                <Trash2
                                                    class="size-4"
                                                    aria-hidden="true"
                                                />
                                                <span class="sr-only"
                                                    >Anular
                                                    {{ s.voucher_number }}</span
                                                >
                                            </button>
                                        </div>
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>

                    <ul class="divide-y divide-border md:hidden">
                        <li v-for="s in salesList" :key="s.id">
                            <button
                                type="button"
                                class="flex w-full items-start gap-3 p-4 text-left hover:bg-muted/40"
                                @click="openDetails(s)"
                            >
                                <span class="min-w-0 flex-1">
                                    <span
                                        class="block font-semibold text-foreground tabular-nums"
                                        >{{ s.voucher_number }}</span
                                    >
                                    <span
                                        class="block truncate text-sm text-muted-foreground"
                                        >{{ customerName(s) }} ·
                                        {{ salePaymentLabel(s) }}</span
                                    >
                                    <span
                                        class="block text-sm text-muted-foreground tabular-nums"
                                        >{{ formatDateTime(s.date_time) }}</span
                                    >
                                    <span class="mt-1.5 block">
                                        <SaleStatusBadge :status="s.status" />
                                    </span>
                                </span>
                                <span
                                    class="figure-poster shrink-0 text-2xl"
                                    :class="
                                        saleStatus(s.status).tone === 'void'
                                            ? 'text-muted-foreground line-through'
                                            : 'text-foreground'
                                    "
                                    >{{ formatMoney(s.total) }}</span
                                >
                            </button>
                        </li>
                    </ul>
                </template>

                <SimplePager
                    class="border-t border-border"
                    :prev-url="props.sales.prev_page_url"
                    :next-url="props.sales.next_page_url"
                />
            </section>
        </div>

        <!-- Detalle de la venta -->
        <Sheet v-model:open="detailsOpen">
            <SheetContent
                side="right"
                class="w-full gap-0 overflow-y-auto bg-card p-0 sm:max-w-xl lg:max-w-2xl"
            >
                <template v-if="selectedSale">
                    <SheetHeader
                        class="gap-2 border-b border-border px-5 pt-5 pr-14 pb-4"
                    >
                        <SheetTitle
                            class="plate-title flex flex-wrap items-center gap-3 text-2xl text-foreground"
                        >
                            {{ voucherLabel(selectedSale.voucher) }}
                            <span class="tabular-nums">{{
                                selectedSale.voucher_number
                            }}</span>
                        </SheetTitle>
                        <SheetDescription class="text-sm text-muted-foreground">
                            {{ formatDateTime(selectedSale.date_time) }} ·
                            {{
                                selectedSale.delivery_type === 'delivery'
                                    ? 'Delivery'
                                    : 'En tienda'
                            }}
                        </SheetDescription>
                        <div
                            class="flex flex-wrap items-end justify-between gap-3"
                        >
                            <p
                                class="figure-poster text-5xl"
                                :class="
                                    saleStatus(selectedSale.status).tone ===
                                    'void'
                                        ? 'text-muted-foreground line-through'
                                        : 'text-foreground'
                                "
                            >
                                {{ formatMoney(selectedSale.total) }}
                            </p>
                            <span
                                v-if="saleStatus(selectedSale.status).stamp"
                                class="plate-title inline-block -rotate-6 rounded-md border-4 border-destructive px-3 py-1 text-3xl text-destructive"
                                >{{
                                    saleStatus(selectedSale.status).stamp
                                }}</span
                            >
                            <SaleStatusBadge
                                v-else
                                :status="selectedSale.status"
                            />
                        </div>
                    </SheetHeader>

                    <div class="space-y-6 px-5 py-5">
                        <dl class="grid gap-x-6 gap-y-3 sm:grid-cols-2">
                            <div>
                                <dt class="text-sm text-muted-foreground">
                                    Cliente
                                </dt>
                                <dd class="font-semibold text-foreground">
                                    {{ customerName(selectedSale) }}
                                </dd>
                            </div>
                            <div>
                                <dt class="text-sm text-muted-foreground">
                                    Vendió
                                </dt>
                                <dd class="font-semibold text-foreground">
                                    {{ sellerName(selectedSale) }}
                                </dd>
                            </div>
                            <div>
                                <dt class="text-sm text-muted-foreground">
                                    Pago
                                </dt>
                                <dd class="font-semibold text-foreground">
                                    {{ salePaymentLabel(selectedSale) }}
                                </dd>
                            </div>
                            <div
                                v-if="selectedSale.delivery_type === 'delivery'"
                            >
                                <dt class="text-sm text-muted-foreground">
                                    Distancia del delivery
                                </dt>
                                <dd
                                    class="font-semibold text-foreground tabular-nums"
                                >
                                    {{
                                        selectedSale.delivery_distance
                                            ? `${selectedSale.delivery_distance} km`
                                            : '—'
                                    }}
                                </dd>
                            </div>
                        </dl>

                        <section
                            v-if="
                                selectedSale.contact_name ||
                                selectedSale.contact_phone ||
                                selectedSale.contact_email ||
                                selectedSale.customer_address
                            "
                            aria-labelledby="contact-title"
                            class="rounded-md border border-border p-4"
                        >
                            <h3
                                id="contact-title"
                                class="plate-title mb-2 text-base text-foreground"
                            >
                                Contacto del pedido
                            </h3>
                            <ul class="grid gap-1 text-base">
                                <li v-if="selectedSale.contact_name">
                                    {{ selectedSale.contact_name }}
                                    <span
                                        v-if="selectedSale.contact_document"
                                        class="text-muted-foreground tabular-nums"
                                        >·
                                        {{
                                            selectedSale.contact_document
                                        }}</span
                                    >
                                </li>
                                <li
                                    v-if="selectedSale.contact_phone"
                                    class="grid gap-2 py-1"
                                >
                                    <span
                                        class="font-semibold text-foreground tabular-nums"
                                        >{{
                                            formatPhone(
                                                selectedSale.contact_phone,
                                            )
                                        }}</span
                                    >
                                    <div class="flex flex-wrap gap-2">
                                        <a
                                            v-if="contactWhatsapp(selectedSale)"
                                            :href="
                                                contactWhatsapp(selectedSale)!
                                            "
                                            target="_blank"
                                            rel="noopener"
                                            :class="secondaryButtonClass"
                                            :aria-label="`Escribir por WhatsApp a ${selectedSale.contact_name ?? 'el cliente'}`"
                                        >
                                            <MessageCircle
                                                class="size-4 text-success"
                                                aria-hidden="true"
                                            />
                                            WhatsApp
                                        </a>
                                        <a
                                            :href="`tel:+51${selectedSale.contact_phone}`"
                                            :class="secondaryButtonClass"
                                            :aria-label="`Llamar a ${selectedSale.contact_name ?? 'el cliente'}`"
                                        >
                                            <Phone
                                                class="size-4"
                                                aria-hidden="true"
                                            />
                                            Llamar
                                        </a>
                                    </div>
                                </li>
                                <li
                                    v-if="selectedSale.contact_email"
                                    class="flex items-center gap-2 break-all"
                                >
                                    <Mail
                                        class="size-4 shrink-0 text-muted-foreground"
                                        aria-hidden="true"
                                    />
                                    {{ selectedSale.contact_email }}
                                </li>
                                <li
                                    v-if="selectedSale.customer_address"
                                    class="flex items-start gap-2"
                                >
                                    <MapPin
                                        class="mt-1 size-4 shrink-0 text-muted-foreground"
                                        aria-hidden="true"
                                    />
                                    {{ selectedSale.customer_address }}
                                </li>
                            </ul>
                        </section>

                        <section
                            v-if="
                                selectedSale.operation_number ||
                                selectedSale.payment_capture
                            "
                            aria-labelledby="payment-proof-title"
                            class="rounded-md border border-border p-4"
                        >
                            <h3
                                id="payment-proof-title"
                                class="plate-title mb-2 text-base text-foreground"
                            >
                                Comprobante de
                                {{ paymentLabel(selectedSale.payment_method) }}
                            </h3>
                            <p class="text-sm text-muted-foreground">
                                N.° de operación
                            </p>
                            <p
                                class="text-lg font-semibold text-foreground tabular-nums"
                            >
                                {{
                                    selectedSale.operation_number ||
                                    'No lo indicó'
                                }}
                            </p>
                            <a
                                v-if="selectedSale.payment_capture"
                                :href="
                                    SaleController.paymentCapture.url(
                                        selectedSale.id,
                                    )
                                "
                                target="_blank"
                                rel="noopener"
                                class="mt-3 block w-fit overflow-hidden rounded-md border border-border"
                            >
                                <img
                                    :src="
                                        SaleController.paymentCapture.url(
                                            selectedSale.id,
                                        )
                                    "
                                    alt="Captura del pago enviada por el cliente"
                                    loading="lazy"
                                    class="max-h-72 w-auto object-contain"
                                />
                                <span class="sr-only"
                                    >(abre en otra pestaña)</span
                                >
                            </a>
                        </section>

                        <section aria-labelledby="items-title">
                            <h3
                                id="items-title"
                                class="plate-title mb-2 text-base text-foreground"
                            >
                                Productos ({{
                                    selectedSale.sale_details.length
                                }})
                            </h3>
                            <table class="w-full text-base">
                                <thead
                                    class="border-b border-border text-left text-sm text-muted-foreground"
                                >
                                    <tr>
                                        <th
                                            scope="col"
                                            class="py-2 pr-3 font-semibold"
                                        >
                                            Producto
                                        </th>
                                        <th
                                            scope="col"
                                            class="px-3 py-2 text-right font-semibold"
                                        >
                                            Cant.
                                        </th>
                                        <th
                                            scope="col"
                                            class="py-2 pl-3 text-right font-semibold"
                                        >
                                            Importe
                                        </th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-border">
                                    <tr
                                        v-for="item in selectedSale.sale_details"
                                        :key="item.id"
                                    >
                                        <td class="py-2.5 pr-3">
                                            <p
                                                class="font-medium text-foreground"
                                            >
                                                {{
                                                    item.product?.name ??
                                                    'Producto eliminado'
                                                }}
                                            </p>
                                            <p
                                                class="text-sm text-muted-foreground tabular-nums"
                                            >
                                                {{ item.product?.code ?? '—' }}
                                                <template
                                                    v-if="
                                                        item.product?.category
                                                    "
                                                >
                                                    ·
                                                    {{
                                                        item.product.category
                                                            .name
                                                    }}
                                                </template>
                                            </p>
                                        </td>
                                        <td
                                            class="px-3 py-2.5 text-right tabular-nums"
                                        >
                                            <template
                                                v-if="item.presentation_units"
                                            >
                                                {{
                                                    formatInteger(
                                                        item.quantity /
                                                            item.presentation_units,
                                                    )
                                                }}
                                                {{ item.presentation_name }}
                                                <span
                                                    class="block text-xs text-muted-foreground"
                                                    >{{
                                                        formatInteger(
                                                            item.quantity,
                                                        )
                                                    }}
                                                    u.</span
                                                >
                                            </template>
                                            <template v-else>{{
                                                formatInteger(item.quantity)
                                            }}</template>
                                        </td>
                                        <td
                                            class="py-2.5 pl-3 text-right font-semibold tabular-nums"
                                        >
                                            {{ formatMoney(item.sub_total) }}
                                        </td>
                                    </tr>
                                </tbody>
                            </table>

                            <dl
                                class="mt-3 ml-auto grid max-w-xs gap-1.5 border-t border-border pt-3 text-base tabular-nums"
                            >
                                <div
                                    v-if="show_igv"
                                    class="flex justify-between gap-4"
                                >
                                    <dt class="text-muted-foreground">
                                        Op. gravada
                                    </dt>
                                    <dd>{{ formatMoney(breakdown.base) }}</dd>
                                </div>
                                <div
                                    v-if="show_igv"
                                    class="flex justify-between gap-4"
                                >
                                    <dt class="text-muted-foreground">
                                        IGV ({{
                                            Math.round(breakdown.rate * 100)
                                        }}
                                        %, incluido)
                                    </dt>
                                    <dd>{{ formatMoney(breakdown.igv) }}</dd>
                                </div>
                                <div
                                    v-if="breakdown.fee > 0"
                                    class="flex justify-between gap-4"
                                >
                                    <dt class="text-muted-foreground">
                                        Delivery
                                    </dt>
                                    <dd>{{ formatMoney(breakdown.fee) }}</dd>
                                </div>
                                <div
                                    class="flex items-baseline justify-between gap-4 border-t border-border pt-2"
                                >
                                    <dt class="font-semibold text-foreground">
                                        Total
                                    </dt>
                                    <dd
                                        class="figure-poster text-2xl text-foreground"
                                    >
                                        {{ formatMoney(breakdown.total) }}
                                    </dd>
                                </div>
                            </dl>
                        </section>
                    </div>

                    <div
                        v-if="
                            (selectedSale.status === 'pending_activation' &&
                                canConfirm) ||
                            canDelete
                        "
                        class="mt-auto flex flex-col-reverse gap-2 border-t border-border px-5 py-4 sm:flex-row sm:justify-end"
                    >
                        <button
                            v-if="canDelete"
                            type="button"
                            :class="[secondaryButtonClass, 'text-destructive']"
                            :disabled="deleteForm.processing"
                            @click="remove(selectedSale)"
                        >
                            <Trash2 class="size-5" aria-hidden="true" />
                            Anular venta
                        </button>
                        <button
                            v-if="
                                selectedSale.status === 'pending_activation' &&
                                canConfirm
                            "
                            type="button"
                            :class="primaryButtonClass"
                            :disabled="confirmForm.processing"
                            @click="confirmSale(selectedSale)"
                        >
                            <LoaderCircle
                                v-if="confirmForm.processing"
                                class="size-5 animate-spin"
                                aria-hidden="true"
                            />
                            <BadgeCheck
                                v-else
                                class="size-5"
                                aria-hidden="true"
                            />
                            Validar pago
                        </button>
                    </div>
                </template>
            </SheetContent>
        </Sheet>
    </AppLayout>
</template>
