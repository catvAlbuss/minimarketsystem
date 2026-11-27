<script setup lang="ts">
import { Head, router, useForm } from '@inertiajs/vue3';
import axios from 'axios';
import { computed, ref, watch } from 'vue';
import CustomerController from '@/actions/App/Http/Controllers/CustomerController';
import SaleController from '@/actions/App/Http/Controllers/SaleController';
import CameraScanner from '@/components/CameraScanner.vue';
import { useBarcodeScanner } from '@/composables/useBarcodeScanner';
import AppLayout from '@/layouts/AppLayout.vue';
import { type BreadcrumbItem } from '@/types';

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Ventas', href: '/sales' },
    { title: 'Punto de Venta', href: '/sales' },
];

type Product = {
    id: number;
    code: string;
    name: string;
    description: string;
    unit_price: number;
    // Precio al público: IGV incluido y promoción aplicada (lo calcula el servidor).
    final_price: number;
    promotion_discount: number;
    stock: number;
    category?: { id: number; name: string };
};

type Customer = {
    id: number;
    dni: string;
    name: string;
    last_name: string;
};

const props = defineProps<{
    products: Product[];
    categories: { id: number; name: string }[];
    branches: { id: number; name: string }[];
    current_branch_id: number | null;
    customers: Customer[];
    // Hay más coincidencias que las mostradas: se llega a ellas buscando o escaneando.
    products_has_more: boolean;
    filters: { search: string; category_id: number | null };
}>();

// Copia local: los clientes creados o buscados en caja se agregan aquí, sin mutar la prop.
const customerList = ref<Customer[]>([...props.customers]);

// --- STATE ---
// La búsqueda, la sucursal y la categoría se filtran en el servidor (SaleController@index): la caja
// recibe a lo sumo una página de productos, sin importar el tamaño del catálogo.
const searchQuery = ref(props.filters.search);
const activeBranchId = ref(props.current_branch_id);
const activeCategoryId = ref<number | null>(props.filters.category_id);
const isLoadingCatalog = ref(false);

const availableCategories = computed(() => props.categories);
const filteredProducts = computed(() => props.products);

const loadCatalog = (onLoaded?: () => void) => {
    router.get(
        SaleController.index.url(),
        {
            search: searchQuery.value || undefined,
            category_id: activeCategoryId.value || undefined,
            branch_id: activeBranchId.value || undefined,
        },
        {
            only: [
                'products',
                'products_has_more',
                'categories',
                'current_branch_id',
                'filters',
            ],
            preserveState: true,
            preserveScroll: true,
            replace: true,
            onStart: () => (isLoadingCatalog.value = true),
            onFinish: () => (isLoadingCatalog.value = false),
            onSuccess: () => onLoaded?.(),
        },
    );
};

// Escribir busca tras una pausa; Enter cancela esa búsqueda pendiente para que no pise a la suya.
let pendingSearch: ReturnType<typeof setTimeout> | undefined;
const cancelPendingSearch = () => clearTimeout(pendingSearch);
watch(searchQuery, () => {
    cancelPendingSearch();
    pendingSearch = setTimeout(() => loadCatalog(), 250);
});

/**
 * Enter en el buscador (lo envía el lector de código de barras al terminar de leer): busca de
 * inmediato y, si el primer resultado tiene exactamente ese código, lo agrega al carrito.
 */
const scanMessage = ref('');

/**
 * Escaneo (lector USB o Enter en el buscador): el servidor resuelve el código (EAN de unidad o de pack,
 * o código del producto) y la caja suma la cantidad. "6*código" multiplica (docs/04 §6). Si no es un
 * código, se busca por nombre.
 */
const scanCode = async (input: string) => {
    const match = input.trim().match(/^(\d{1,4})\*(.+)$/);
    const multiplier = match ? Number(match[1]) : 1;
    const code = (match ? match[2] : input).trim();
    if (!code) return false;

    try {
        const response = await axios.get(
            SaleController.scan.url({
                query: { code, branch_id: activeBranchId.value ?? undefined },
            }),
            { headers: { Accept: 'application/json' } },
        );
        const added = addToCart(
            response.data.product as Product,
            multiplier * Number(response.data.units_per_pack ?? 1),
        );
        scanMessage.value = added
            ? `✓ ${response.data.product.name}`
            : scanMessage.value;

        return true;
    } catch (error: any) {
        if (error.response?.status === 404) {
            scanMessage.value = error.response.data.message;

            return false;
        }
        throw error;
    }
};

const searchNow = async () => {
    const scanned = searchQuery.value.trim();
    cancelPendingSearch();
    if (!scanned) return;

    if (await scanCode(scanned)) {
        searchQuery.value = ''; // listo para el siguiente escaneo
        cancelPendingSearch();
    } else {
        loadCatalog(); // no es un código: búsqueda por nombre
    }
};

const onCameraScan = (code: string) => {
    void scanCode(code);
};

// Lector USB con el foco en cualquier parte de la caja (no hace falta hacer clic en el buscador).
useBarcodeScanner((code) => {
    void scanCode(code);
});

const selectBranch = (id: number) => {
    activeBranchId.value = id;
    activeCategoryId.value = null;
    // El stock es de cada sucursal: el carrito de otra sucursal no aplica.
    cart.value = [];
    loadCatalog();
};

const selectCategory = (id: number | null) => {
    activeCategoryId.value = id;
    loadCatalog();
};

type CartItem = Product & {
    cart_quantity: number;
    cart_total: number;
};
const cart = ref<CartItem[]>([]);

// --- MODAL & CHECKOUT ---
const showCheckoutModal = ref(false);
const customerDni = ref('');
const selectedCustomer = ref<Customer | null>(null);
const isSearchingCustomer = ref(false);
const customerError = ref('');
const isManualCustomer = ref(false);
const isSavingCustomer = ref(false);
const manualCustomerData = ref({
    name: '',
    last_name: '',
    address: '',
});

const paymentForm = useForm({
    id_customers: '',
    igv: 0.18,
    total: 0,
    payment_method: 'cash' as 'cash' | 'card' | 'yape' | 'plin',
    voucher: 'ticket' as 'ticket' | 'invoice',
    document: '',
    items: [] as any[],
});

// --- COMPUTEDS ---
// Precios con IGV incluido (norma peruana): el IGV se desglosa, no se suma encima.
const IGV_RATE = 0.18;
const grandTotal = computed(() =>
    cart.value.reduce((sum, item) => sum + item.cart_total, 0),
);
const taxableBase = computed(
    () => Math.round((grandTotal.value / (1 + IGV_RATE)) * 100) / 100,
);
const igvAmount = computed(() => grandTotal.value - taxableBase.value);

// --- METHODS ---
/** Suma unidades al carrito (1 al hacer clic; el pack o el multiplicador al escanear). */
const addToCart = (product: Product, quantity = 1): boolean => {
    if (product.stock <= 0) {
        alert(`«${product.name}» no tiene stock en esta sucursal.`);

        return false;
    }
    const existing = cart.value.find((i) => i.id === product.id);
    const total = (existing?.cart_quantity ?? 0) + quantity;
    if (total > product.stock) {
        alert(
            `Solo hay ${product.stock} unidades de «${product.name}» en esta sucursal.`,
        );

        return false;
    }
    if (existing) {
        existing.cart_quantity = total;
        existing.cart_total =
            existing.cart_quantity * Number(existing.final_price);
    } else {
        cart.value.push({
            ...product,
            cart_quantity: quantity,
            cart_total: quantity * Number(product.final_price),
        });
    }

    return true;
};

const removeFromCart = (index: number) => {
    cart.value.splice(index, 1);
};

const updateQuantity = (index: number, newQty: any) => {
    let qty = parseInt(newQty);
    if (isNaN(qty) || qty < 1) qty = 1;

    const item = cart.value[index];
    if (qty > item.stock) qty = item.stock;

    item.cart_quantity = qty;
    item.cart_total = qty * Number(item.final_price);
};

const openCheckout = () => {
    if (cart.value.length === 0) return alert('El carrito está vacío');
    showCheckoutModal.value = true;
};

const closeCheckout = () => {
    showCheckoutModal.value = false;
    paymentForm.reset();
};

const searchCustomer = async () => {
    if (!customerDni.value) return;

    customerError.value = '';
    isManualCustomer.value = false;

    // Check local customers first (in the props)
    const dbCustomer = customerList.value.find(
        (c) => c.dni === customerDni.value,
    );
    if (dbCustomer) {
        selectedCustomer.value = dbCustomer;
        return;
    }

    // Call our backend API
    isSearchingCustomer.value = true;
    try {
        // POST con CSRF: la búsqueda puede registrar al cliente (S-M8).
        const response = await axios.post(
            CustomerController.lookup.url(),
            { document: customerDni.value },
            { headers: { Accept: 'application/json' } },
        );

        if (response.data.success) {
            selectedCustomer.value = response.data;
            // Optionally add the new customer to the local array to avoid refetching
            if (!customerList.value.find((c) => c.dni === response.data.dni)) {
                customerList.value.push(response.data);
            }
        } else {
            customerError.value =
                response.data.message ||
                'No se encontró el documento en API Perú. Ingrese los datos manualmente.';
            isManualCustomer.value = true;
            selectedCustomer.value = null;
        }
    } catch (e: any) {
        console.error(e);
        customerError.value =
            e.response?.data?.message ||
            'Error de conexión. Ingrese los datos manualmente.';
        isManualCustomer.value = true;
        selectedCustomer.value = null;
    } finally {
        isSearchingCustomer.value = false;
    }
};

const saveManualCustomer = async () => {
    if (!manualCustomerData.value.name) {
        return alert('El nombre o razón social es obligatorio');
    }

    isSavingCustomer.value = true;
    try {
        const payload = {
            dni: customerDni.value,
            name: manualCustomerData.value.name,
            last_name: manualCustomerData.value.last_name || '-',
            birthday: new Date().toISOString().split('T')[0],
            email: `${customerDni.value}@cliente.com`,
            phone: '000000000',
            address: manualCustomerData.value.address || 'S/N',
            score: 0,
            state: 'active',
        };

        const response = await axios.post('/customers', payload, {
            headers: { Accept: 'application/json' },
        });

        if (response.data.success) {
            selectedCustomer.value = response.data.customer;
            customerList.value.push(response.data.customer);
            isManualCustomer.value = false;
            customerError.value = '';
        }
    } catch (e: any) {
        console.error(e);
        alert(
            'Error al guardar el cliente: ' +
                (e.response?.data?.message || e.message),
        );
    } finally {
        isSavingCustomer.value = false;
    }
};

const isProcessingSale = ref(false);

const submitSale = async () => {
    if (!selectedCustomer.value && paymentForm.voucher === 'invoice') {
        return alert('Debe validar un cliente con RUC para emitir Factura.');
    }

    // Bind generic customer if none selected (Consumidor Final)
    const finalCustomerId =
        selectedCustomer.value?.id && selectedCustomer.value.id !== -1
            ? selectedCustomer.value.id
            : customerList.value[0]?.id || null;

    if (!finalCustomerId)
        return alert(
            'Error fatal: No se encontró ningún cliente en BD para asignar venta anónima.',
        );

    const payload = {
        id_customers: finalCustomerId.toString(),
        igv: IGV_RATE,
        payment_method: paymentForm.payment_method,
        voucher: paymentForm.voucher,
        document: paymentForm.document,
        // Sucursal de la venta: el servidor la fija para el personal de sucursal; un usuario global elige.
        branch_id: activeBranchId.value,
        items: cart.value.map((item) => ({
            id: item.id,
            quantity: item.cart_quantity,
        })),
    };

    isProcessingSale.value = true;

    try {
        const response = await axios.post(SaleController.store.url(), payload, {
            headers: {
                Accept: 'application/json',
            },
        });

        if (response.data.success) {
            // Open PDF ticket in new window
            window.open(`/sales/${response.data.sale_id}/print`, '_blank');

            showCheckoutModal.value = false;
            cart.value = [];
            paymentForm.reset();
            selectedCustomer.value = null;
            customerDni.value = '';
            customerError.value = '';
            isManualCustomer.value = false;
        }
    } catch (error: any) {
        console.error(error);
        alert(
            'Ocurrió un error al procesar la venta: ' +
                (error.response?.data?.message || error.message),
        );
    } finally {
        isProcessingSale.value = false;
        // La tienda online vende del mismo inventario: tras cada venta (o error de stock) se refresca
        // el stock mostrado en caja, sin recargar la página.
        router.reload({ only: ['products'] });
    }
};
</script>

<template>
    <Head title="Punto de Venta" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <main
            class="flex h-[calc(100vh-4rem)] flex-col border-t bg-gray-50 lg:flex-row dark:border-gray-800 dark:bg-gray-900"
        >
            <!-- Izquierda: Listado de Productos -->
            <section
                class="flex flex-1 flex-col overflow-hidden border-r border-gray-200 dark:border-gray-700"
            >
                <!-- Buscador -->
                <div
                    class="border-b border-gray-200 bg-white p-4 dark:border-gray-700 dark:bg-gray-800"
                >
                    <div class="relative">
                        <div
                            class="pointer-events-none absolute inset-y-0 left-0 flex items-center pl-3"
                        >
                            <svg
                                class="h-5 w-5 text-gray-400"
                                fill="none"
                                viewBox="0 0 24 24"
                                stroke="currentColor"
                            >
                                <path
                                    stroke-linecap="round"
                                    stroke-linejoin="round"
                                    stroke-width="2"
                                    d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"
                                />
                            </svg>
                        </div>
                        <input
                            v-model="searchQuery"
                            data-scan-target
                            type="search"
                            autofocus
                            aria-label="Buscar o escanear producto"
                            @keydown.enter.prevent="searchNow"
                            placeholder="Escanea o busca por nombre o código (6*código suma 6)"
                            class="block w-full rounded-xl border border-gray-300 bg-gray-50 py-3 pr-3 pl-10 leading-5 text-gray-900 placeholder-gray-500 transition-shadow focus:border-blue-500 focus:ring-blue-500 focus:outline-none sm:text-sm dark:border-gray-600 dark:bg-gray-900 dark:text-gray-100"
                        />
                    </div>
                    <p
                        v-if="scanMessage"
                        role="status"
                        aria-live="polite"
                        class="mt-2 text-sm text-gray-600 dark:text-gray-300"
                    >
                        {{ scanMessage }}
                    </p>
                    <CameraScanner class="mt-2" @scan="onCameraScan" />
                </div>

                <!-- Tabs de Sucursales (Solo si hay más de 1) -->
                <div
                    v-if="props.branches.length > 1"
                    class="border-b border-gray-200 bg-white px-4 pt-2 dark:border-gray-700 dark:bg-gray-800"
                >
                    <div class="hide-scrollbar flex space-x-4 overflow-x-auto">
                        <button
                            v-for="branch in props.branches"
                            :key="branch.id"
                            @click="selectBranch(branch.id)"
                            class="border-b-2 px-1 py-2.5 text-sm font-medium whitespace-nowrap transition-colors"
                            :class="
                                activeBranchId === branch.id
                                    ? 'border-blue-500 text-blue-600 dark:text-blue-400'
                                    : 'border-transparent text-gray-500 hover:border-gray-300 hover:text-gray-700 dark:text-gray-400 dark:hover:text-gray-300'
                            "
                        >
                            {{ branch.name }}
                        </button>
                    </div>
                </div>

                <!-- Tabs de Categorías -->
                <div
                    class="border-b border-gray-200 bg-gray-100 p-3 dark:border-gray-700 dark:bg-gray-900"
                >
                    <div class="hide-scrollbar flex gap-2 overflow-x-auto">
                        <button
                            @click="selectCategory(null)"
                            class="rounded-full px-4 py-1.5 text-sm font-semibold whitespace-nowrap shadow-sm transition-all"
                            :class="
                                activeCategoryId === null
                                    ? 'bg-blue-600 text-white shadow-blue-500/30'
                                    : 'bg-white text-gray-600 hover:bg-gray-50 dark:bg-gray-800 dark:text-gray-300 dark:hover:bg-gray-700'
                            "
                        >
                            Todas las Categorías
                        </button>
                        <button
                            v-for="cat in availableCategories"
                            :key="cat.id"
                            @click="selectCategory(cat.id)"
                            class="rounded-full px-4 py-1.5 text-sm font-semibold whitespace-nowrap shadow-sm transition-all"
                            :class="
                                activeCategoryId === cat.id
                                    ? 'bg-blue-600 text-white shadow-blue-500/30'
                                    : 'bg-white text-gray-600 hover:bg-gray-50 dark:bg-gray-800 dark:text-gray-300 dark:hover:bg-gray-700'
                            "
                        >
                            {{ cat.name }}
                        </button>
                    </div>
                </div>

                <!-- Grilla de productos -->
                <div
                    class="flex-1 overflow-y-auto bg-gray-50/50 p-4 dark:bg-gray-900"
                >
                    <p
                        v-if="props.products_has_more"
                        class="mb-3 text-xs text-gray-500 dark:text-gray-400"
                    >
                        Se muestran los primeros {{ filteredProducts.length }}
                        productos. Busca por nombre o escanea un código para
                        encontrar el resto.
                    </p>
                    <div
                        v-if="filteredProducts.length === 0"
                        class="py-10 text-center text-gray-500 dark:text-gray-400"
                    >
                        No se encontraron productos
                    </div>
                    <div
                        class="grid grid-cols-2 gap-4 sm:grid-cols-3 lg:grid-cols-4"
                    >
                        <div
                            v-for="p in filteredProducts"
                            :key="p.id"
                            @click="addToCart(p)"
                            class="group relative flex cursor-pointer flex-col justify-between rounded-xl border border-gray-200 bg-white p-4 transition-all hover:border-blue-500 hover:shadow-md dark:border-gray-700 dark:bg-gray-800 dark:hover:border-blue-500"
                        >
                            <div>
                                <h3
                                    class="line-clamp-2 leading-tight font-bold text-gray-900 group-hover:text-blue-600 dark:text-white dark:group-hover:text-blue-400"
                                >
                                    {{ p.name }}
                                </h3>
                                <p
                                    class="mt-1 line-clamp-1 text-xs text-gray-500 dark:text-gray-400"
                                >
                                    {{ p.category?.name || 'Varios' }} |
                                    {{ p.code }}
                                </p>
                            </div>
                            <div class="mt-4 flex items-end justify-between">
                                <div>
                                    <p
                                        class="text-lg font-black text-blue-600 dark:text-blue-400"
                                    >
                                        S/
                                        {{ Number(p.final_price).toFixed(2) }}
                                    </p>
                                    <p
                                        v-if="p.promotion_discount > 0"
                                        class="text-xs text-gray-500 line-through"
                                    >
                                        S/ {{ Number(p.unit_price).toFixed(2) }}
                                    </p>
                                </div>
                                <div class="text-right">
                                    <span
                                        class="inline-flex items-center rounded-md px-2 py-0.5 text-xs font-bold"
                                        :class="
                                            p.stock > 10
                                                ? 'bg-green-100 text-green-700 dark:bg-green-900/40 dark:text-green-400'
                                                : 'bg-red-100 text-red-700 dark:bg-red-900/40 dark:text-red-400'
                                        "
                                    >
                                        {{ p.stock }} uni.
                                    </span>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </section>

            <!-- Derecha: Caja / Ticket -->
            <section
                class="shadow-l z-10 flex h-full w-full flex-col bg-white lg:w-[420px] dark:bg-gray-800"
            >
                <div
                    class="border-b border-gray-200 bg-gray-50 p-5 dark:border-gray-700 dark:bg-gray-800"
                >
                    <h2
                        class="flex items-center justify-between text-xl font-bold text-gray-900 dark:text-white"
                    >
                        <span>Resumen Venta</span>
                        <span
                            class="rounded-full bg-gray-200 px-3 py-1 text-sm font-semibold text-gray-700 dark:bg-gray-700 dark:text-gray-300"
                        >
                            {{ cart.length }} items
                        </span>
                    </h2>
                </div>

                <!-- Lista del Carrito -->
                <div class="w-full flex-1 space-y-3 overflow-y-auto p-4">
                    <div
                        v-if="cart.length === 0"
                        class="flex h-full flex-col items-center justify-center space-y-4 text-gray-400 dark:text-gray-500"
                    >
                        <svg
                            class="h-16 w-16"
                            fill="none"
                            viewBox="0 0 24 24"
                            stroke="currentColor"
                        >
                            <path
                                stroke-linecap="round"
                                stroke-linejoin="round"
                                stroke-width="1.5"
                                d="M3 3h2l.4 2M7 13h10l4-8H5.4M7 13L5.4 5M7 13l-2.293 2.293c-.63.63-.184 1.707.707 1.707H17m0 0a2 2 0 100 4 2 2 0 000-4zm-8 2a2 2 0 11-4 0 2 2 0 014 0z"
                            />
                        </svg>
                        <p class="text-lg font-medium">Caja Registradora</p>
                        <p class="text-sm">
                            Agrega productos para registrar una venta
                        </p>
                    </div>

                    <div
                        v-for="(item, idx) in cart"
                        :key="item.id"
                        class="flex flex-col gap-2 rounded-xl border border-gray-100 bg-gray-50 p-3 dark:border-gray-700 dark:bg-gray-900/50"
                    >
                        <div class="flex items-start justify-between">
                            <div class="flex-1 pr-2">
                                <h4
                                    class="line-clamp-1 leading-tight font-bold text-gray-900 dark:text-gray-100"
                                >
                                    {{ item.name }}
                                </h4>
                                <p class="mt-0.5 text-xs text-gray-500">
                                    S/ {{ Number(item.final_price).toFixed(2) }}
                                    <span
                                        v-if="item.promotion_discount > 0"
                                        class="ml-1 font-semibold text-emerald-600"
                                        >-{{ item.promotion_discount }}%</span
                                    >
                                </p>
                            </div>
                            <button
                                @click="removeFromCart(idx)"
                                class="p-1 text-red-500 hover:text-red-700"
                                title="Quitar"
                            >
                                <svg
                                    class="h-5 w-5"
                                    fill="none"
                                    stroke="currentColor"
                                    viewBox="0 0 24 24"
                                >
                                    <path
                                        stroke-linecap="round"
                                        stroke-linejoin="round"
                                        stroke-width="2"
                                        d="M6 18L18 6M6 6l12 12"
                                    ></path>
                                </svg>
                            </button>
                        </div>
                        <div class="mt-1 flex items-center justify-between">
                            <div
                                class="flex items-center overflow-hidden rounded-lg border border-gray-300 bg-white dark:border-gray-600 dark:bg-gray-800"
                            >
                                <button
                                    @click="
                                        updateQuantity(
                                            idx,
                                            item.cart_quantity - 1,
                                        )
                                    "
                                    class="px-3 py-1 font-bold text-gray-600 transition-colors hover:bg-gray-100 dark:text-gray-300 dark:hover:bg-gray-700"
                                >
                                    -
                                </button>
                                <input
                                    type="number"
                                    v-model.number="item.cart_quantity"
                                    @input="
                                        updateQuantity(
                                            idx,
                                            ($event.target as HTMLInputElement)
                                                .value,
                                        )
                                    "
                                    class="w-12 border-none bg-transparent p-0 text-center text-sm font-semibold focus:ring-0 dark:text-white"
                                />
                                <button
                                    @click="
                                        updateQuantity(
                                            idx,
                                            item.cart_quantity + 1,
                                        )
                                    "
                                    class="px-3 py-1 font-bold text-gray-600 transition-colors hover:bg-gray-100 dark:text-gray-300 dark:hover:bg-gray-700"
                                >
                                    +
                                </button>
                            </div>
                            <div
                                class="font-bold text-gray-900 dark:text-white"
                            >
                                S/ {{ Number(item.cart_total).toFixed(2) }}
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Footer Summary (Fixed) -->
                <div
                    class="relative z-20 border-t border-gray-200 bg-white p-5 shadow-lg dark:border-gray-700 dark:bg-gray-800"
                >
                    <div class="mb-2 flex items-center justify-between">
                        <span class="text-sm text-gray-600 dark:text-gray-400"
                            >Op. gravada</span
                        >
                        <span
                            class="font-semibold text-gray-900 tabular-nums dark:text-white"
                            >S/ {{ taxableBase.toFixed(2) }}</span
                        >
                    </div>
                    <div class="mb-3 flex items-center justify-between">
                        <span class="text-sm text-gray-600 dark:text-gray-400"
                            >IGV (18%) incluido</span
                        >
                        <span
                            class="font-semibold text-gray-900 tabular-nums dark:text-white"
                            >S/ {{ igvAmount.toFixed(2) }}</span
                        >
                    </div>

                    <div
                        class="mb-5 flex items-center justify-between border-t border-gray-200 pt-3 dark:border-gray-700"
                    >
                        <span
                            class="text-lg font-black text-gray-900 dark:text-white"
                            >Total a Cobrar</span
                        >
                        <span
                            class="text-2xl font-black text-blue-600 dark:text-blue-400"
                            >S/ {{ grandTotal.toFixed(2) }}</span
                        >
                    </div>

                    <button
                        @click="openCheckout"
                        :disabled="cart.length === 0"
                        class="flex w-full items-center justify-center rounded-xl border border-transparent bg-blue-600 px-4 py-4 text-lg font-bold text-white shadow-lg transition-all hover:bg-blue-700 focus:ring-2 focus:ring-blue-500 focus:ring-offset-2 focus:outline-none disabled:cursor-not-allowed disabled:opacity-50"
                    >
                        Procesar Checkout
                    </button>
                </div>
            </section>
        </main>

        <!-- CHECKOUT MODAL EXTERNAL -->
        <div
            v-if="showCheckoutModal"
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
                    @click="closeCheckout"
                ></div>

                <span
                    class="hidden sm:inline-block sm:h-screen sm:align-middle"
                    aria-hidden="true"
                    >&#8203;</span
                >

                <div
                    class="inline-block w-full transform overflow-hidden rounded-2xl bg-white text-left align-bottom shadow-2xl transition-all sm:my-8 sm:max-w-xl sm:align-middle dark:bg-gray-800"
                >
                    <div
                        class="custom-scrollbar relative max-h-[85vh] overflow-y-auto border-b bg-white px-4 pt-5 pb-4 sm:p-6 sm:pb-4 dark:border-gray-700 dark:bg-gray-800"
                    >
                        <!-- Botón cerrar X -->
                        <button
                            @click="closeCheckout"
                            class="absolute top-4 right-4 text-gray-400 hover:text-gray-600 focus:outline-none dark:hover:text-gray-300"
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

                        <div class="sm:flex sm:items-start">
                            <div
                                class="mt-3 w-full text-center sm:mt-0 sm:ml-4 sm:text-left"
                            >
                                <h3
                                    class="mb-6 text-2xl leading-6 font-bold text-gray-900 dark:text-white"
                                    id="modal-title"
                                >
                                    Checkout Venta
                                </h3>

                                <!-- Paso 1: Cliente -->
                                <div
                                    class="mb-6 rounded-xl border border-gray-100 bg-gray-50 p-4 dark:border-gray-700 dark:bg-gray-900/50"
                                >
                                    <h4
                                        class="mb-3 text-sm font-semibold tracking-wider text-gray-700 uppercase dark:text-gray-200"
                                    >
                                        1. Datos del Cliente
                                    </h4>

                                    <div class="flex gap-2">
                                        <input
                                            v-model="customerDni"
                                            type="text"
                                            placeholder="DNI / RUC del cliente"
                                            class="flex-1 rounded-lg border-gray-300 bg-white px-3 py-2 text-gray-900 shadow-sm focus:border-blue-500 focus:ring-blue-500 sm:text-sm dark:border-gray-600 dark:bg-gray-800 dark:text-white"
                                            @keyup.enter="searchCustomer"
                                        />
                                        <button
                                            @click="searchCustomer"
                                            :disabled="isSearchingCustomer"
                                            class="inline-flex justify-center rounded-lg border border-transparent bg-indigo-600 px-4 py-2 text-sm font-medium text-white shadow-sm hover:bg-indigo-700 focus:ring-2 focus:ring-indigo-500 focus:ring-offset-2 focus:outline-none disabled:opacity-50"
                                        >
                                            {{
                                                isSearchingCustomer
                                                    ? 'Conectando...'
                                                    : 'Buscar (RENIEC)'
                                            }}
                                        </button>
                                    </div>
                                    <div
                                        v-if="customerError"
                                        class="mt-2 text-sm font-medium text-red-600 dark:text-red-400"
                                    >
                                        {{ customerError }}
                                    </div>

                                    <!-- Manual Entry Form -->
                                    <div
                                        v-if="
                                            isManualCustomer &&
                                            !selectedCustomer
                                        "
                                        class="mt-4 rounded-lg border border-blue-200 bg-blue-50 p-4 dark:border-blue-800 dark:bg-blue-900/20"
                                    >
                                        <h5
                                            class="mb-3 text-sm font-bold text-blue-800 dark:text-blue-300"
                                        >
                                            Registro Manual de Cliente
                                        </h5>
                                        <div class="space-y-3">
                                            <input
                                                v-model="
                                                    manualCustomerData.name
                                                "
                                                type="text"
                                                placeholder="Nombres o Razón Social"
                                                class="block w-full rounded-md border border-gray-300 px-3 py-2 shadow-sm sm:text-sm dark:border-gray-600 dark:bg-gray-800 dark:text-white"
                                            />
                                            <input
                                                v-if="customerDni.length !== 11"
                                                v-model="
                                                    manualCustomerData.last_name
                                                "
                                                type="text"
                                                placeholder="Apellidos"
                                                class="block w-full rounded-md border border-gray-300 px-3 py-2 shadow-sm sm:text-sm dark:border-gray-600 dark:bg-gray-800 dark:text-white"
                                            />
                                            <input
                                                v-model="
                                                    manualCustomerData.address
                                                "
                                                type="text"
                                                placeholder="Dirección (Opcional)"
                                                class="block w-full rounded-md border border-gray-300 px-3 py-2 shadow-sm sm:text-sm dark:border-gray-600 dark:bg-gray-800 dark:text-white"
                                            />

                                            <button
                                                @click="saveManualCustomer"
                                                :disabled="isSavingCustomer"
                                                type="button"
                                                class="mt-2 inline-flex w-full justify-center rounded-md border border-transparent bg-blue-600 px-4 py-2 text-sm font-medium text-white shadow-sm transition-colors hover:bg-blue-700"
                                            >
                                                {{
                                                    isSavingCustomer
                                                        ? 'Guardando...'
                                                        : 'Guardar y Seleccionar Cliente'
                                                }}
                                            </button>
                                        </div>
                                    </div>

                                    <div
                                        v-if="selectedCustomer"
                                        class="mt-3 flex items-center rounded-lg border border-green-200 bg-green-50 p-3 text-green-700 dark:border-green-800 dark:bg-green-900/30 dark:text-green-400"
                                    >
                                        <svg
                                            class="mr-2 h-5 w-5"
                                            fill="none"
                                            stroke="currentColor"
                                            viewBox="0 0 24 24"
                                        >
                                            <path
                                                stroke-linecap="round"
                                                stroke-linejoin="round"
                                                stroke-width="2"
                                                d="M5 13l4 4L19 7"
                                            ></path>
                                        </svg>
                                        <span class="text-sm font-medium"
                                            >{{ selectedCustomer.name }}
                                            {{
                                                selectedCustomer.last_name
                                            }}</span
                                        >
                                    </div>
                                </div>

                                <!-- Paso 2: Pago -->
                                <div
                                    class="mb-6 rounded-xl border border-gray-100 bg-gray-50 p-4 dark:border-gray-700 dark:bg-gray-900/50"
                                >
                                    <h4
                                        class="mb-3 flex justify-between text-sm font-semibold tracking-wider text-gray-700 uppercase dark:text-gray-200"
                                    >
                                        <span>2. Método de Pago</span>
                                        <span
                                            class="font-black text-blue-600 dark:text-blue-400"
                                            >S/
                                            {{ grandTotal.toFixed(2) }}</span
                                        >
                                    </h4>

                                    <div class="mb-4 grid grid-cols-2 gap-3">
                                        <label
                                            class="relative flex cursor-pointer rounded-lg border bg-white p-3 shadow-sm focus:outline-none dark:bg-gray-800"
                                            :class="
                                                paymentForm.payment_method ===
                                                'cash'
                                                    ? 'border-blue-500 ring-1 ring-blue-500 dark:border-blue-400 dark:ring-blue-400'
                                                    : 'border-gray-300 dark:border-gray-600'
                                            "
                                        >
                                            <input
                                                type="radio"
                                                name="payment_method"
                                                value="cash"
                                                v-model="
                                                    paymentForm.payment_method
                                                "
                                                class="sr-only"
                                                aria-labelledby="cash-label"
                                            />
                                            <span class="flex flex-1">
                                                <span class="flex flex-col">
                                                    <span
                                                        id="cash-label"
                                                        class="block text-sm font-medium text-gray-900 dark:text-white"
                                                        >💵 Efectivo</span
                                                    >
                                                </span>
                                            </span>
                                            <svg
                                                v-if="
                                                    paymentForm.payment_method ===
                                                    'cash'
                                                "
                                                class="h-5 w-5 text-blue-600 dark:text-blue-400"
                                                viewBox="0 0 20 20"
                                                fill="currentColor"
                                            >
                                                <path
                                                    fill-rule="evenodd"
                                                    d="M10 18a8 8 0 100-16 8 8 0 000 16zm3.707-9.293a1 1 0 00-1.414-1.414L9 10.586 7.707 9.293a1 1 0 00-1.414 1.414l2 2a1 1 0 001.414 0l4-4z"
                                                    clip-rule="evenodd"
                                                />
                                            </svg>
                                        </label>

                                        <label
                                            class="relative flex cursor-pointer rounded-lg border bg-white p-3 shadow-sm focus:outline-none dark:bg-gray-800"
                                            :class="
                                                paymentForm.payment_method ===
                                                'card'
                                                    ? 'border-blue-500 ring-1 ring-blue-500 dark:border-blue-400 dark:ring-blue-400'
                                                    : 'border-gray-300 dark:border-gray-600'
                                            "
                                        >
                                            <input
                                                type="radio"
                                                name="payment_method"
                                                value="card"
                                                v-model="
                                                    paymentForm.payment_method
                                                "
                                                class="sr-only"
                                                aria-labelledby="card-label"
                                            />
                                            <span class="flex flex-1">
                                                <span class="flex flex-col">
                                                    <span
                                                        id="card-label"
                                                        class="block text-sm font-medium text-gray-900 dark:text-white"
                                                        >💳 Tarjeta (POS)</span
                                                    >
                                                </span>
                                            </span>
                                            <svg
                                                v-if="
                                                    paymentForm.payment_method ===
                                                    'card'
                                                "
                                                class="h-5 w-5 text-blue-600 dark:text-blue-400"
                                                viewBox="0 0 20 20"
                                                fill="currentColor"
                                            >
                                                <path
                                                    fill-rule="evenodd"
                                                    d="M10 18a8 8 0 100-16 8 8 0 000 16zm3.707-9.293a1 1 0 00-1.414-1.414L9 10.586 7.707 9.293a1 1 0 00-1.414 1.414l2 2a1 1 0 001.414 0l4-4z"
                                                    clip-rule="evenodd"
                                                />
                                            </svg>
                                        </label>

                                        <label
                                            class="relative flex cursor-pointer rounded-lg border bg-white p-3 shadow-sm focus:outline-none dark:bg-gray-800"
                                            :class="
                                                paymentForm.payment_method ===
                                                'yape'
                                                    ? 'border-purple-500 ring-1 ring-purple-500 dark:border-purple-400 dark:ring-purple-400'
                                                    : 'border-gray-300 dark:border-gray-600'
                                            "
                                        >
                                            <input
                                                type="radio"
                                                name="payment_method"
                                                value="yape"
                                                v-model="
                                                    paymentForm.payment_method
                                                "
                                                class="sr-only"
                                                aria-labelledby="yape-label"
                                            />
                                            <span class="flex flex-1">
                                                <span class="flex flex-col">
                                                    <span
                                                        id="yape-label"
                                                        class="block text-sm font-medium text-purple-700 dark:text-purple-400"
                                                        >🟢 Yape</span
                                                    >
                                                </span>
                                            </span>
                                            <svg
                                                v-if="
                                                    paymentForm.payment_method ===
                                                    'yape'
                                                "
                                                class="h-5 w-5 text-purple-600 dark:text-purple-400"
                                                viewBox="0 0 20 20"
                                                fill="currentColor"
                                            >
                                                <path
                                                    fill-rule="evenodd"
                                                    d="M10 18a8 8 0 100-16 8 8 0 000 16zm3.707-9.293a1 1 0 00-1.414-1.414L9 10.586 7.707 9.293a1 1 0 00-1.414 1.414l2 2a1 1 0 001.414 0l4-4z"
                                                    clip-rule="evenodd"
                                                />
                                            </svg>
                                        </label>

                                        <label
                                            class="relative flex cursor-pointer rounded-lg border bg-white p-3 shadow-sm focus:outline-none dark:bg-gray-800"
                                            :class="
                                                paymentForm.payment_method ===
                                                'plin'
                                                    ? 'border-pink-500 ring-1 ring-pink-500 dark:border-pink-400 dark:ring-pink-400'
                                                    : 'border-gray-300 dark:border-gray-600'
                                            "
                                        >
                                            <input
                                                type="radio"
                                                name="payment_method"
                                                value="plin"
                                                v-model="
                                                    paymentForm.payment_method
                                                "
                                                class="sr-only"
                                                aria-labelledby="plin-label"
                                            />
                                            <span class="flex flex-1">
                                                <span class="flex flex-col">
                                                    <span
                                                        id="plin-label"
                                                        class="block text-sm font-medium text-pink-700 dark:text-pink-400"
                                                        >🔵 Plin</span
                                                    >
                                                </span>
                                            </span>
                                            <svg
                                                v-if="
                                                    paymentForm.payment_method ===
                                                    'plin'
                                                "
                                                class="h-5 w-5 text-pink-600 dark:text-pink-400"
                                                viewBox="0 0 20 20"
                                                fill="currentColor"
                                            >
                                                <path
                                                    fill-rule="evenodd"
                                                    d="M10 18a8 8 0 100-16 8 8 0 000 16zm3.707-9.293a1 1 0 00-1.414-1.414L9 10.586 7.707 9.293a1 1 0 00-1.414 1.414l2 2a1 1 0 001.414 0l4-4z"
                                                    clip-rule="evenodd"
                                                />
                                            </svg>
                                        </label>
                                    </div>

                                    <!-- QR Code Placeholder para Yape o Plin -->
                                    <div
                                        v-if="
                                            paymentForm.payment_method ===
                                                'yape' ||
                                            paymentForm.payment_method ===
                                                'plin'
                                        "
                                        class="flex flex-col items-center justify-center rounded-lg border-2 border-dashed border-gray-300 bg-white p-4 dark:border-gray-600 dark:bg-gray-800"
                                    >
                                        <div
                                            class="mb-3 flex h-32 w-32 items-center justify-center rounded-xl bg-gray-200 shadow-inner dark:bg-gray-700"
                                        >
                                            <span
                                                class="text-center text-xs font-bold text-gray-500 dark:text-gray-400"
                                                >QR Code<br />(Placeholder)</span
                                            >
                                            <!-- En prod: <img src="/images/qr-yape.png" /> -->
                                        </div>
                                        <p
                                            class="text-sm font-bold text-gray-700 dark:text-gray-300"
                                        >
                                            Escanea para pagar S/
                                            {{ grandTotal.toFixed(2) }}
                                        </p>
                                    </div>
                                </div>

                                <!-- Paso 3: Comprobante -->
                                <div
                                    class="rounded-xl border border-gray-100 bg-gray-50 p-4 dark:border-gray-700 dark:bg-gray-900/50"
                                >
                                    <h4
                                        class="mb-3 text-sm font-semibold tracking-wider text-gray-700 uppercase dark:text-gray-200"
                                    >
                                        3. Emisión
                                    </h4>
                                    <div class="flex gap-4">
                                        <label class="flex items-center">
                                            <input
                                                type="radio"
                                                value="ticket"
                                                v-model="paymentForm.voucher"
                                                class="h-4 w-4 border-gray-300 text-blue-600 focus:ring-blue-500"
                                            />
                                            <span
                                                class="ml-2 text-sm text-gray-700 dark:text-gray-300"
                                                >Boleta de Venta</span
                                            >
                                        </label>
                                        <label class="flex items-center">
                                            <input
                                                type="radio"
                                                value="invoice"
                                                v-model="paymentForm.voucher"
                                                class="h-4 w-4 border-gray-300 text-blue-600 focus:ring-blue-500"
                                            />
                                            <span
                                                class="ml-2 text-sm text-gray-700 dark:text-gray-300"
                                                >Factura</span
                                            >
                                        </label>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <div
                            class="mt-6 border-t bg-gray-50 pt-4 sm:flex sm:flex-row-reverse dark:border-gray-700 dark:bg-gray-800/80"
                        >
                            <button
                                type="button"
                                @click="submitSale"
                                :disabled="isProcessingSale"
                                class="inline-flex w-full justify-center rounded-xl border border-transparent bg-blue-600 px-6 py-3 text-base font-bold text-white shadow-md transition-all hover:bg-blue-700 focus:ring-2 focus:ring-blue-500 focus:ring-offset-2 focus:outline-none disabled:opacity-50 sm:ml-3 sm:w-auto sm:text-sm"
                            >
                                {{
                                    isProcessingSale
                                        ? 'Procesando...'
                                        : 'Confirmar Venta'
                                }}
                            </button>
                            <button
                                type="button"
                                @click="closeCheckout"
                                class="mt-3 inline-flex w-full justify-center rounded-xl border border-gray-300 bg-white px-6 py-3 text-base font-medium text-gray-700 shadow-sm hover:bg-gray-50 focus:ring-2 focus:ring-blue-500 focus:ring-offset-2 focus:outline-none sm:mt-0 sm:ml-3 sm:w-auto sm:text-sm dark:border-gray-600 dark:bg-gray-800 dark:text-gray-300 dark:hover:bg-gray-700"
                            >
                                Cancelar
                            </button>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </AppLayout>
</template>
