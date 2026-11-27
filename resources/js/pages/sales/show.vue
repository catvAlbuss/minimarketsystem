<script setup lang="ts">
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import SaleController from '@/actions/App/Http/Controllers/SaleController';
import SimplePager from '@/components/SimplePager.vue';
import AppLayout from '@/layouts/AppLayout.vue';
import { type BreadcrumbItem } from '@/types';

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Ventas', href: '/sales' },
    { title: 'Historial', href: '/sales/history' },
];

type Sale = {
    id: number;
    voucher_number: string;
    igv: number;
    total: number;
    payment_method: 'cash' | 'card' | 'yape' | 'plin';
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
        product: {
            name: string;
            code: string;
            category: { name: string; branch?: { name: string } };
        };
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
}>();

const salesList = computed(() => props.sales.data);

const filterForm = ref({
    ...props.filters,
    status: props.filters.status ?? '',
});
const applyFilters = () => {
    router.get(
        SaleController.history.url(),
        {
            search: filterForm.value.search || undefined,
            date_from: filterForm.value.date_from || undefined,
            date_to: filterForm.value.date_to || undefined,
            status: filterForm.value.status || undefined,
        },
        { preserveScroll: true, preserveState: true },
    );
};

const statusOptions: Record<string, string> = {
    completed: 'Completada',
    pending_activation: 'Pendiente',
    processing: 'En preparación',
    shipped: 'Enviada',
    in_transit: 'En camino',
    delivered: 'Entregada',
    rejected: 'Rechazada',
    expired: 'Expirada',
};

const deleteForm = useForm({});
const confirmForm = useForm({});

const remove = (sale: Sale): void => {
    if (
        !confirm(
            `¿Eliminar la venta "${sale.voucher_number}" y devolver los productos al stock?`,
        )
    ) {
        return;
    }
    deleteForm.delete(SaleController.destroy.url(sale.id), {
        preserveScroll: true,
    });
};

const showDetailsModal = ref(false);
const selectedSale = ref<Sale | null>(null);

const openDetails = (sale: Sale) => {
    selectedSale.value = sale;
    showDetailsModal.value = true;
};

const closeDetails = () => {
    showDetailsModal.value = false;
    selectedSale.value = null;
};

const confirmSale = (saleId: number) => {
    if (!confirm('¿Validar pago y completar esta venta?')) return;
    confirmForm.post((window as any).route('sales.confirm', saleId), {
        preserveScroll: true,
        onSuccess: () => {
            if (selectedSale.value && selectedSale.value.id === saleId) {
                selectedSale.value.status = 'completed';
            }
        },
    });
};
</script>

<template>
    <Head title="Historial de Ventas" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <main class="min-h-screen bg-gray-50 p-6 dark:bg-gray-900">
            <!-- Header -->
            <div class="mb-6 flex items-center justify-between">
                <div>
                    <h1
                        class="text-2xl font-bold text-gray-800 dark:text-white"
                    >
                        Historial de Ventas
                    </h1>
                </div>
                <div>
                    <Link
                        href="/sales"
                        class="inline-flex items-center justify-center rounded-lg bg-blue-600 px-4 py-2 text-sm font-medium text-white shadow hover:bg-blue-700 focus:ring-2 focus:ring-blue-500 focus:ring-offset-2 focus:outline-none dark:focus:ring-offset-gray-900"
                    >
                        + Nueva Venta (POS)
                    </Link>
                </div>
            </div>

            <form
                class="mb-4 flex flex-wrap items-end gap-3 rounded-xl border border-gray-200 bg-white p-4 shadow-sm dark:border-gray-700 dark:bg-gray-800"
                @submit.prevent="applyFilters"
            >
                <label
                    class="grid flex-1 gap-1 text-sm text-gray-600 dark:text-gray-300"
                >
                    Comprobante, cliente o DNI/RUC
                    <input
                        v-model="filterForm.search"
                        type="search"
                        placeholder="VNT-… o nombre del cliente"
                        class="rounded-lg border border-gray-300 bg-white px-3 py-2 text-gray-900 dark:border-gray-600 dark:bg-gray-900 dark:text-white"
                    />
                </label>
                <label
                    class="grid gap-1 text-sm text-gray-600 dark:text-gray-300"
                >
                    Desde
                    <input
                        v-model="filterForm.date_from"
                        type="date"
                        class="rounded-lg border border-gray-300 bg-white px-3 py-2 text-gray-900 dark:border-gray-600 dark:bg-gray-900 dark:text-white"
                    />
                </label>
                <label
                    class="grid gap-1 text-sm text-gray-600 dark:text-gray-300"
                >
                    Hasta
                    <input
                        v-model="filterForm.date_to"
                        type="date"
                        :min="filterForm.date_from"
                        class="rounded-lg border border-gray-300 bg-white px-3 py-2 text-gray-900 dark:border-gray-600 dark:bg-gray-900 dark:text-white"
                    />
                </label>
                <label
                    class="grid gap-1 text-sm text-gray-600 dark:text-gray-300"
                >
                    Estado
                    <select
                        v-model="filterForm.status"
                        class="rounded-lg border border-gray-300 bg-white px-3 py-2 text-gray-900 dark:border-gray-600 dark:bg-gray-900 dark:text-white"
                    >
                        <option value="">Todos</option>
                        <option
                            v-for="(label, value) in statusOptions"
                            :key="value"
                            :value="value"
                        >
                            {{ label }}
                        </option>
                    </select>
                </label>
                <button
                    type="submit"
                    class="rounded-lg bg-blue-600 px-4 py-2 text-sm font-semibold text-white hover:bg-blue-700"
                >
                    Filtrar
                </button>
            </form>

            <!-- Tabla -->
            <section
                class="rounded-xl border border-gray-200 bg-white shadow-sm dark:border-gray-700 dark:bg-gray-800"
            >
                <div class="border-b border-gray-200 p-6 dark:border-gray-700">
                    <div class="flex items-center justify-between">
                        <div class="flex items-center gap-3">
                            <div
                                class="flex h-10 w-10 items-center justify-center rounded-lg bg-blue-50 dark:bg-blue-900/20"
                            >
                                <svg
                                    class="h-5 w-5 text-blue-600 dark:text-blue-400"
                                    fill="none"
                                    stroke="currentColor"
                                    viewBox="0 0 24 24"
                                >
                                    <path
                                        stroke-linecap="round"
                                        stroke-linejoin="round"
                                        stroke-width="2"
                                        d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2"
                                    />
                                </svg>
                            </div>
                            <div>
                                <h2
                                    class="text-lg font-bold text-gray-900 dark:text-white"
                                >
                                    Ventas Registradas
                                </h2>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="overflow-x-auto">
                    <table class="w-full text-sm">
                        <thead class="bg-gray-50 dark:bg-gray-700">
                            <tr>
                                <th
                                    class="px-4 py-3 text-left font-semibold text-gray-700 dark:text-gray-200"
                                >
                                    N° Venta
                                </th>
                                <th
                                    class="px-4 py-3 text-left font-semibold text-gray-700 dark:text-gray-200"
                                >
                                    Cliente
                                </th>
                                <th
                                    class="px-4 py-3 text-left font-semibold text-gray-700 dark:text-gray-200"
                                >
                                    Vendedor
                                </th>
                                <th
                                    class="px-4 py-3 text-left font-semibold text-gray-700 dark:text-gray-200"
                                >
                                    Comprobante
                                </th>
                                <th
                                    class="px-4 py-3 text-left font-semibold text-gray-700 dark:text-gray-200"
                                >
                                    Total
                                </th>
                                <th
                                    class="px-4 py-3 text-left font-semibold text-gray-700 dark:text-gray-200"
                                >
                                    Método
                                </th>
                                <th
                                    class="px-4 py-3 text-left font-semibold text-gray-700 dark:text-gray-200"
                                >
                                    Estado
                                </th>
                                <th
                                    class="px-4 py-3 text-left font-semibold text-gray-700 dark:text-gray-200"
                                >
                                    Fecha
                                </th>
                                <th
                                    class="px-4 py-3 text-right font-semibold text-gray-700 dark:text-gray-200"
                                >
                                    Acciones
                                </th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-if="salesList.length === 0">
                                <td colspan="8" class="px-4 py-12 text-center">
                                    <div
                                        class="flex flex-col items-center gap-3"
                                    >
                                        <p
                                            class="text-gray-500 dark:text-gray-400"
                                        >
                                            No hay ventas registradas
                                        </p>
                                    </div>
                                </td>
                            </tr>
                            <tr
                                v-for="s in salesList"
                                :key="s.id"
                                class="border-t border-gray-100 transition-colors hover:bg-gray-50 dark:border-gray-700 dark:hover:bg-gray-700"
                            >
                                <td class="px-4 py-3">
                                    <span
                                        class="rounded-md bg-gray-100 px-2 py-1 text-xs font-medium text-gray-700 dark:bg-gray-700 dark:text-gray-300"
                                    >
                                        {{ s.voucher_number }}
                                    </span>
                                </td>
                                <td class="px-4 py-3">
                                    <p
                                        class="font-semibold text-gray-900 dark:text-white"
                                    >
                                        {{
                                            s.customer
                                                ? s.customer.name +
                                                  ' ' +
                                                  (s.customer.last_name || '')
                                                : 'N/A'
                                        }}
                                    </p>
                                </td>
                                <td
                                    class="px-4 py-3 text-gray-600 dark:text-gray-300"
                                >
                                    {{ s.user ? s.user.name : 'N/A' }}
                                </td>
                                <td class="px-4 py-3">
                                    <span
                                        class="inline-flex items-center gap-1 rounded-full px-3 py-1 text-xs font-medium capitalize"
                                        :class="
                                            s.voucher === 'invoice'
                                                ? 'bg-purple-100 text-purple-700 dark:bg-purple-900/30'
                                                : 'bg-gray-100 text-gray-700 dark:bg-gray-700'
                                        "
                                    >
                                        {{
                                            s.voucher === 'invoice'
                                                ? '📄 Factura'
                                                : '🧾 Boleta'
                                        }}
                                    </span>
                                </td>
                                <td class="px-4 py-3">
                                    <p
                                        class="font-semibold text-gray-900 dark:text-white"
                                    >
                                        S/ {{ Number(s.total).toFixed(2) }}
                                    </p>
                                </td>
                                <td class="px-4 py-3">
                                    <span
                                        class="inline-flex items-center gap-1 rounded-full px-3 py-1 text-xs font-medium capitalize"
                                        :class="{
                                            'bg-green-100 text-green-700':
                                                s.payment_method === 'cash',
                                            'bg-blue-100 text-blue-700':
                                                s.payment_method === 'card',
                                            'bg-purple-100 text-purple-700':
                                                s.payment_method === 'yape',
                                            'bg-pink-100 text-pink-700':
                                                s.payment_method === 'plin',
                                        }"
                                    >
                                        {{ s.payment_method }}
                                    </span>
                                </td>
                                <td class="px-4 py-3">
                                    <span
                                        v-if="s.status === 'pending_activation'"
                                        class="inline-flex items-center gap-1 rounded-full bg-amber-100 px-3 py-1 text-xs leading-tight font-semibold text-amber-700"
                                    >
                                        ⏱️ Pendiente
                                    </span>
                                    <span
                                        v-else
                                        class="inline-flex items-center gap-1 rounded-full bg-emerald-100 px-3 py-1 text-xs leading-tight font-semibold text-emerald-700"
                                    >
                                        ✅ Completado
                                    </span>
                                </td>
                                <td
                                    class="px-4 py-3 text-gray-600 dark:text-gray-300"
                                >
                                    {{
                                        new Date(
                                            s.date_time,
                                        ).toLocaleDateString('es-PE', {
                                            day: '2-digit',
                                            month: '2-digit',
                                            year: 'numeric',
                                            hour: '2-digit',
                                            minute: '2-digit',
                                        })
                                    }}
                                </td>
                                <td class="px-4 py-3 text-right">
                                    <div
                                        class="flex items-center justify-end gap-2"
                                    >
                                        <button
                                            @click="openDetails(s)"
                                            class="rounded-lg bg-gray-100 px-3 py-1.5 text-xs font-medium text-gray-700 hover:bg-gray-200 dark:bg-gray-700 dark:text-white dark:hover:bg-gray-600"
                                        >
                                            Ver Detalles
                                        </button>
                                        <button
                                            type="button"
                                            variant="destructive"
                                            @click="remove(s)"
                                            class="rounded-lg bg-red-50 px-3 py-1.5 text-xs font-medium text-red-600 transition-all hover:bg-red-100 dark:bg-red-900/20 dark:text-red-400 dark:hover:bg-red-900/30"
                                            :disabled="deleteForm.processing"
                                        >
                                            Anular
                                        </button>
                                    </div>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
                <SimplePager
                    :prev-url="props.sales.prev_page_url"
                    :next-url="props.sales.next_page_url"
                />
            </section>
        </main>

        <!-- MODAL VER DETALLES DE VENTA -->
        <div
            v-if="showDetailsModal && selectedSale"
            class="fixed inset-0 z-[100] overflow-y-auto"
            aria-labelledby="modal-title"
            role="dialog"
            aria-modal="true"
        >
            <div
                class="flex min-h-screen items-end justify-center px-4 pt-4 pb-20 text-center sm:block sm:p-0"
            >
                <div
                    class="bg-opacity-75 fixed inset-0 bg-gray-900 backdrop-blur-sm transition-opacity"
                    @click="closeDetails"
                ></div>
                <span
                    class="hidden sm:inline-block sm:h-screen sm:align-middle"
                    aria-hidden="true"
                    >&#8203;</span
                >

                <div
                    class="inline-block w-full transform overflow-hidden rounded-2xl bg-white text-left align-bottom shadow-2xl transition-all sm:my-8 sm:max-w-3xl sm:align-middle dark:bg-gray-800"
                >
                    <div
                        class="relative flex items-center justify-between border-b border-gray-200 bg-gray-50 px-6 py-4 dark:border-gray-700 dark:bg-gray-900"
                    >
                        <h3
                            class="flex items-center gap-2 text-xl font-bold text-gray-900 dark:text-white"
                        >
                            <span
                                class="rounded bg-blue-100 px-2.5 py-1 font-mono text-sm text-blue-700 dark:bg-blue-900/40 dark:text-blue-400"
                                >{{ selectedSale.voucher_number }}</span
                            >
                            Detalle de Operación
                        </h3>
                        <button
                            @click="closeDetails"
                            class="text-gray-400 hover:text-gray-600 dark:hover:text-gray-300"
                        >
                            <svg
                                class="h-6 w-6"
                                fill="none"
                                viewBox="0 0 24 24"
                                stroke="currentColor"
                            >
                                <path
                                    stroke-linecap="round"
                                    stroke-linejoin="round"
                                    stroke-width="2"
                                    d="M6 18L18 6M6 6l12 12"
                                />
                            </svg>
                        </button>
                    </div>

                    <div class="p-6">
                        <!-- Metadatos de Venta -->
                        <div class="mb-6 grid grid-cols-2 gap-4 md:grid-cols-4">
                            <div
                                class="rounded-xl border border-gray-100 bg-gray-50 p-3 dark:border-gray-700 dark:bg-gray-900/50"
                            >
                                <p
                                    class="mb-1 text-xs font-semibold text-gray-500 uppercase"
                                >
                                    Cliente
                                </p>
                                <p
                                    class="text-sm font-bold text-gray-900 dark:text-white"
                                >
                                    {{
                                        selectedSale.customer
                                            ? selectedSale.customer.name +
                                              ' ' +
                                              (selectedSale.customer
                                                  .last_name || '')
                                            : 'Consumidor Final'
                                    }}
                                </p>
                            </div>
                            <div
                                class="rounded-xl border border-gray-100 bg-gray-50 p-3 dark:border-gray-700 dark:bg-gray-900/50"
                            >
                                <p
                                    class="mb-1 text-xs font-semibold text-gray-500 uppercase"
                                >
                                    Cajero / Vendedor
                                </p>
                                <p
                                    class="text-sm font-bold text-gray-900 dark:text-white"
                                >
                                    {{ selectedSale.user?.name || 'Sistema' }}
                                </p>
                            </div>
                            <div
                                class="rounded-xl border border-gray-100 bg-gray-50 p-3 dark:border-gray-700 dark:bg-gray-900/50"
                            >
                                <p
                                    class="mb-1 text-xs font-semibold text-gray-500 uppercase"
                                >
                                    Fecha
                                </p>
                                <p
                                    class="text-sm font-bold text-gray-900 dark:text-white"
                                >
                                    {{
                                        new Date(
                                            selectedSale.date_time,
                                        ).toLocaleDateString('es-PE', {
                                            day: '2-digit',
                                            month: '2-digit',
                                            year: 'numeric',
                                            hour: '2-digit',
                                            minute: '2-digit',
                                        })
                                    }}
                                </p>
                            </div>
                            <div
                                class="rounded-xl border border-gray-100 bg-gray-50 p-3 dark:border-gray-700 dark:bg-gray-900/50"
                            >
                                <p
                                    class="mb-1 text-xs font-semibold text-gray-500 uppercase"
                                >
                                    Método Pago
                                </p>
                                <p
                                    class="text-sm font-bold text-gray-900 capitalize dark:text-white"
                                >
                                    {{ selectedSale.payment_method }}
                                </p>
                            </div>
                            <div
                                class="rounded-xl border border-gray-100 bg-gray-50 p-3 dark:border-gray-700 dark:bg-gray-900/50"
                            >
                                <p
                                    class="mb-1 text-xs font-semibold text-gray-500 uppercase"
                                >
                                    Entrega
                                </p>
                                <p
                                    class="text-sm font-bold text-gray-900 capitalize dark:text-white"
                                >
                                    {{
                                        selectedSale.delivery_type === 'store'
                                            ? '🏪 En tienda'
                                            : '🛵 A domicilio'
                                    }}
                                    <span
                                        v-if="selectedSale.delivery_distance"
                                        class="mt-0.5 block text-xs text-gray-400 normal-case"
                                        >{{ selectedSale.delivery_distance }} km
                                        (+S/
                                        {{
                                            Number(
                                                selectedSale.delivery_fee,
                                            ).toFixed(2)
                                        }})</span
                                    >
                                </p>
                            </div>
                        </div>

                        <!-- Contacto y entrega del pedido online -->
                        <section
                            v-if="
                                selectedSale.contact_name ||
                                selectedSale.customer_address
                            "
                            class="mb-6 rounded-xl border border-gray-100 bg-gray-50 p-4 dark:border-gray-700 dark:bg-gray-900/50"
                        >
                            <h4
                                class="mb-3 font-bold text-gray-800 dark:text-gray-200"
                            >
                                Contacto y entrega
                            </h4>
                            <dl
                                class="grid grid-cols-1 gap-3 text-sm sm:grid-cols-2"
                            >
                                <div v-if="selectedSale.contact_name">
                                    <dt
                                        class="text-xs font-semibold text-gray-500 uppercase"
                                    >
                                        Recibe
                                    </dt>
                                    <dd class="text-gray-900 dark:text-white">
                                        {{ selectedSale.contact_name }}
                                        <span
                                            v-if="selectedSale.contact_document"
                                            class="text-gray-500 tabular-nums"
                                        >
                                            · DNI
                                            {{ selectedSale.contact_document }}
                                        </span>
                                    </dd>
                                </div>
                                <div v-if="selectedSale.contact_phone">
                                    <dt
                                        class="text-xs font-semibold text-gray-500 uppercase"
                                    >
                                        Teléfono
                                    </dt>
                                    <dd class="tabular-nums">
                                        <a
                                            :href="`tel:${selectedSale.contact_phone}`"
                                            class="text-blue-700 hover:underline dark:text-sky-300"
                                            >{{ selectedSale.contact_phone }}</a
                                        >
                                    </dd>
                                </div>
                                <div v-if="selectedSale.contact_email">
                                    <dt
                                        class="text-xs font-semibold text-gray-500 uppercase"
                                    >
                                        Email
                                    </dt>
                                    <dd class="text-gray-900 dark:text-white">
                                        {{ selectedSale.contact_email }}
                                    </dd>
                                </div>
                                <div
                                    v-if="selectedSale.customer_address"
                                    class="sm:col-span-2"
                                >
                                    <dt
                                        class="text-xs font-semibold text-gray-500 uppercase"
                                    >
                                        Dirección de entrega
                                    </dt>
                                    <dd class="text-gray-900 dark:text-white">
                                        {{ selectedSale.customer_address }}
                                    </dd>
                                </div>
                            </dl>
                        </section>

                        <!-- Captured Payment Data if Yape/Plin and pending/completed from storefront -->
                        <div
                            v-if="
                                selectedSale.operation_number ||
                                selectedSale.payment_capture
                            "
                            class="mb-6 rounded-xl border border-blue-100 bg-blue-50/50 p-4 dark:border-blue-900/30 dark:bg-blue-900/10"
                        >
                            <h4
                                class="mb-3 flex items-center gap-2 font-bold text-blue-800 dark:text-blue-300"
                            >
                                📱 Verificación de Pago ({{
                                    selectedSale.payment_method
                                }})
                            </h4>
                            <div
                                class="grid grid-cols-1 items-start gap-4 md:grid-cols-2"
                            >
                                <div>
                                    <p
                                        class="mb-1 text-xs font-semibold text-gray-500 uppercase"
                                    >
                                        Número de Operación
                                    </p>
                                    <p
                                        class="font-mono text-lg font-bold text-gray-900 dark:text-white"
                                    >
                                        {{
                                            selectedSale.operation_number ||
                                            'No registrado'
                                        }}
                                    </p>
                                </div>
                                <div v-if="selectedSale.payment_capture">
                                    <p
                                        class="mb-2 text-xs font-semibold text-gray-500 uppercase"
                                    >
                                        Captura Subida
                                    </p>
                                    <a
                                        :href="
                                            SaleController.paymentCapture.url(
                                                selectedSale.id,
                                            )
                                        "
                                        target="_blank"
                                        rel="noopener"
                                        class="block"
                                    >
                                        <img
                                            :src="
                                                SaleController.paymentCapture.url(
                                                    selectedSale.id,
                                                )
                                            "
                                            alt="Captura de pago"
                                            class="max-h-32 cursor-zoom-in rounded-lg border border-gray-200 shadow-sm transition-opacity hover:opacity-90"
                                        />
                                    </a>
                                </div>
                            </div>
                        </div>

                        <!-- Productos Comprados -->
                        <h4
                            class="mb-3 border-b pb-2 font-bold text-gray-800 dark:border-gray-700 dark:text-gray-200"
                        >
                            Productos Vendidos
                        </h4>
                        <div
                            class="mb-6 max-h-60 overflow-x-auto overflow-y-auto rounded-lg border border-gray-200 dark:border-gray-700"
                        >
                            <table class="w-full text-left text-sm">
                                <thead
                                    class="sticky top-0 z-10 bg-gray-50 shadow-sm dark:bg-gray-800"
                                >
                                    <tr>
                                        <th
                                            class="px-4 py-3 font-semibold text-gray-700 dark:text-gray-300"
                                        >
                                            Cód
                                        </th>
                                        <th
                                            class="px-4 py-3 font-semibold text-gray-700 dark:text-gray-300"
                                        >
                                            Producto
                                        </th>
                                        <th
                                            class="px-4 py-3 text-center font-semibold text-gray-700 dark:text-gray-300"
                                        >
                                            Cant.
                                        </th>
                                        <th
                                            class="px-4 py-3 text-right font-semibold text-gray-700 dark:text-gray-300"
                                        >
                                            Subtotal
                                        </th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <tr
                                        v-for="item in selectedSale.sale_details"
                                        :key="item.id"
                                        class="border-b border-gray-100 dark:border-gray-700"
                                    >
                                        <td
                                            class="px-4 py-3 font-mono text-xs text-gray-500 dark:text-gray-400"
                                        >
                                            {{ item.product.code }}
                                        </td>
                                        <td
                                            class="px-4 py-3 font-semibold text-gray-900 dark:text-white"
                                        >
                                            {{ item.product.name }}
                                            <span
                                                class="block text-xs font-normal text-gray-500"
                                                >{{
                                                    item.product.category.name
                                                }}</span
                                            >
                                        </td>
                                        <td
                                            class="border-r border-l border-gray-50 px-4 py-3 text-center dark:border-gray-700"
                                        >
                                            x{{ item.quantity }}
                                        </td>
                                        <td
                                            class="px-4 py-3 text-right font-bold text-gray-900 dark:text-white"
                                        >
                                            S/
                                            {{
                                                Number(item.sub_total).toFixed(
                                                    2,
                                                )
                                            }}
                                        </td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>

                        <!-- Resumen Fin Cuentas -->
                        <div
                            class="mt-4 flex justify-end border-t border-gray-200 pt-4 dark:border-gray-700"
                        >
                            <div class="w-full sm:w-1/2 lg:w-1/3">
                                <div
                                    class="flex justify-between py-1 text-sm text-gray-600 dark:text-gray-400"
                                >
                                    <span>Subtotal</span>
                                    <span
                                        class="font-medium text-gray-900 dark:text-white"
                                        >S/
                                        {{
                                            (
                                                selectedSale.total -
                                                selectedSale.delivery_fee -
                                                (selectedSale.total -
                                                    selectedSale.delivery_fee) *
                                                    selectedSale.igv
                                            ).toFixed(2)
                                        }}</span
                                    >
                                </div>
                                <div
                                    class="flex justify-between py-1 text-sm text-gray-600 dark:text-gray-400"
                                >
                                    <span
                                        >IGV ({{
                                            selectedSale.igv * 100
                                        }}%)</span
                                    >
                                    <span
                                        class="font-medium text-gray-900 dark:text-white"
                                        >S/
                                        {{
                                            (
                                                (selectedSale.total -
                                                    selectedSale.delivery_fee) *
                                                selectedSale.igv
                                            ).toFixed(2)
                                        }}</span
                                    >
                                </div>
                                <div
                                    v-if="selectedSale.delivery_fee > 0"
                                    class="flex justify-between py-1 text-sm text-gray-600 dark:text-gray-400"
                                >
                                    <span>Envío a domicilio</span>
                                    <span
                                        class="font-medium text-gray-900 dark:text-white"
                                        >S/
                                        {{
                                            Number(
                                                selectedSale.delivery_fee,
                                            ).toFixed(2)
                                        }}</span
                                    >
                                </div>
                                <div
                                    class="mt-2 flex justify-between border-t border-gray-200 py-2 text-lg font-black dark:border-gray-700"
                                >
                                    <span class="text-gray-900 dark:text-white"
                                        >Total</span
                                    >
                                    <span
                                        class="text-blue-600 dark:text-blue-400"
                                        >S/
                                        {{
                                            Number(selectedSale.total).toFixed(
                                                2,
                                            )
                                        }}</span
                                    >
                                </div>
                            </div>
                        </div>

                        <!-- Botón de Acción (Checkout validation) -->
                        <div
                            class="mt-8 flex justify-end gap-3 border-t border-gray-200 pt-4 dark:border-gray-700"
                            v-if="selectedSale.status === 'pending_activation'"
                        >
                            <button
                                @click="closeDetails"
                                class="rounded-lg border border-gray-300 bg-white px-4 py-2 text-sm font-medium text-gray-700 shadow-sm hover:bg-gray-50 focus:ring-2 focus:ring-blue-500 focus:ring-offset-2 focus:outline-none dark:border-gray-600 dark:bg-gray-800 dark:text-gray-200 dark:hover:bg-gray-700"
                            >
                                Cerrar
                            </button>
                            <button
                                @click="confirmSale(selectedSale.id)"
                                class="inline-flex items-center justify-center rounded-lg bg-emerald-600 px-5 py-2 text-sm font-semibold text-white shadow-sm transition hover:bg-emerald-700 focus:ring-2 focus:ring-emerald-500 focus:ring-offset-2 focus:outline-none disabled:opacity-50"
                                :disabled="confirmForm.processing"
                            >
                                ✅ Validar y Confirmar Pago
                            </button>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </AppLayout>
</template>
