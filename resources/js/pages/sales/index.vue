<script setup lang="ts">
import { Head, router, useForm } from '@inertiajs/vue3';
import axios from 'axios';
import { computed, ref } from 'vue';
import SaleController from '@/actions/App/Http/Controllers/SaleController';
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
    stock: number;
    category?: { id: number; name: string; id_branches: number };
};

type Customer = {
    id: number;
    dni: string;
    name: string;
    last_name: string;
};

const props = defineProps<{
    products: Product[];
    categories: { id: number; name: string; id_branches: number }[];
    branches: { id: number; name: string }[];
    current_branch_id: number | null;
    customers: Customer[];
}>();

// --- STATE ---
const searchQuery = ref('');
const activeBranchId = ref(props.current_branch_id || (props.branches[0]?.id || null));
const activeCategoryId = ref<number | null>(null);

const availableCategories = computed(() => {
    if (!activeBranchId.value) return props.categories;
    return props.categories.filter(c => c.id_branches === activeBranchId.value);
});

const filteredProducts = computed(() => {
    let result = props.products;

    // Filter by Branch via Categories
    if (activeBranchId.value) {
        // Technically SaleController already scopes products if current_branch_id is passed,
        // but for client-side toggle by super users:
        result = result.filter(p => props.categories.find(c => c.id === p.category?.id)?.id_branches === activeBranchId.value || p.category?.id_branches === activeBranchId.value);
    }

    // Filter by Category Tab
    if (activeCategoryId.value) {
        result = result.filter(p => p.category?.id === activeCategoryId.value);
    }

    // Filter by Search Query
    if (searchQuery.value) {
        const q = searchQuery.value.toLowerCase();
        result = result.filter(p =>
            p.name.toLowerCase().includes(q) ||
            p.code.toLowerCase().includes(q)
        );
    }

    return result;
});

// Watch branch change to reset category
const selectBranch = (id: number) => {
    activeBranchId.value = id;
    activeCategoryId.value = null; // Reset category filter on branch change
    // If we wanted to fetch fresh from server instead of client-side filtering:
    /* router.get('/sales', { branch_id: id }, { preserveState: true, replace: true }); */
};

const selectCategory = (id: number | null) => {
    activeCategoryId.value = id;
};

type CartItem = Product & {
    cart_quantity: number;
    cart_total: number;
};
const cart = ref<CartItem[]>([]);
const applyIgv = ref(true);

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
    address: ''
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
const subtotal = computed(() => cart.value.reduce((sum, item) => sum + item.cart_total, 0));
const igvAmount = computed(() => applyIgv.value ? subtotal.value * 0.18 : 0);
const grandTotal = computed(() => subtotal.value + igvAmount.value);

// --- METHODS ---
const addToCart = (product: Product) => {
    if (product.stock <= 0) return alert('Producto sin stock');
    const existing = cart.value.find(i => i.id === product.id);
    if (existing) {
        if (existing.cart_quantity >= product.stock) return alert('Stock máximo alcanzado');
        existing.cart_quantity++;
        existing.cart_total = existing.cart_quantity * existing.unit_price;
    } else {
        cart.value.push({
            ...product,
            cart_quantity: 1,
            cart_total: Number(product.unit_price) // Ensure metric logic is clean
        });
    }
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
    item.cart_total = qty * item.unit_price;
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
    const dbCustomer = props.customers.find(c => c.dni === customerDni.value);
    if (dbCustomer) {
        selectedCustomer.value = dbCustomer;
        return;
    }

    // Call our backend API
    isSearchingCustomer.value = true;
    try {
        const response = await axios.get('/customers-api/search', {
            params: { document: customerDni.value },
            headers: { 'Accept': 'application/json' }
        });

        if (response.data.success) {
            selectedCustomer.value = response.data;
            // Optionally add the new customer to the local array to avoid refetching
            if (!props.customers.find(c => c.dni === response.data.dni)) {
                props.customers.push(response.data);
            }
        } else {
            customerError.value = response.data.message || 'No se encontró el documento en API Perú. Ingrese los datos manualmente.';
            isManualCustomer.value = true;
            selectedCustomer.value = null;
        }
    } catch (e: any) {
        console.error(e);
        customerError.value = e.response?.data?.message || 'Error de conexión. Ingrese los datos manualmente.';
        isManualCustomer.value = true;
        selectedCustomer.value = null;
    } finally {
        isSearchingCustomer.value = false;
    }
};

const saveManualCustomer = async () => {
    if (!manualCustomerData.value.name) {
        return alert("El nombre o razón social es obligatorio");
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
            state: 'active'
        };

        const response = await axios.post('/customers', payload, {
            headers: { 'Accept': 'application/json' }
        });

        if (response.data.success) {
            selectedCustomer.value = response.data.customer;
            props.customers.push(response.data.customer);
            isManualCustomer.value = false;
            customerError.value = '';
        }
    } catch (e: any) {
        console.error(e);
        alert('Error al guardar el cliente: ' + (e.response?.data?.message || e.message));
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
    const finalCustomerId = selectedCustomer.value?.id && selectedCustomer.value.id !== -1
        ? selectedCustomer.value.id
        : (props.customers[0]?.id || null);

    if (!finalCustomerId) return alert('Error fatal: No se encontró ningún cliente en BD para asignar venta anónima.');

    const payload = {
        id_customers: finalCustomerId.toString(),
        igv: applyIgv.value ? 0.18 : 0,
        total: grandTotal.value,
        payment_method: paymentForm.payment_method,
        voucher: paymentForm.voucher,
        document: paymentForm.document,
        items: cart.value.map(item => ({
            id: item.id,
            quantity: item.cart_quantity,
            price_unit: item.unit_price,
            total: item.cart_total
        }))
    };

    isProcessingSale.value = true;

    try {
        const response = await axios.post(SaleController.store.url(), payload, {
            headers: {
                'Accept': 'application/json'
            }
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
        alert('Ocurrió un error al procesar la venta: ' + (error.response?.data?.message || error.message));
    } finally {
        isProcessingSale.value = false;
    }
};
</script>

<template>

    <Head title="Punto de Venta" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <main
            class="h-[calc(100vh-4rem)] bg-gray-50 flex flex-col lg:flex-row dark:bg-gray-900 border-t dark:border-gray-800">
            <!-- Izquierda: Listado de Productos -->
            <section class="flex-1 flex flex-col overflow-hidden border-r border-gray-200 dark:border-gray-700">
                <!-- Buscador -->
                <div class="p-4 bg-white dark:bg-gray-800 border-b border-gray-200 dark:border-gray-700">
                    <div class="relative">
                        <div class="absolute inset-y-0 left-0 pl-3 flex items-center pointer-events-none">
                            <svg class="h-5 w-5 text-gray-400" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                    d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z" />
                            </svg>
                        </div>
                        <input v-model="searchQuery" type="text" placeholder="Buscar productos por nombre o código..."
                            class="block w-full pl-10 pr-3 py-3 border border-gray-300 dark:border-gray-600 rounded-xl leading-5 bg-gray-50 dark:bg-gray-900 text-gray-900 dark:text-gray-100 placeholder-gray-500 focus:outline-none focus:ring-blue-500 focus:border-blue-500 sm:text-sm transition-shadow" />
                    </div>
                </div>

                <!-- Tabs de Sucursales (Solo si hay más de 1) -->
                <div v-if="props.branches.length > 1"
                    class="bg-white dark:bg-gray-800 border-b border-gray-200 dark:border-gray-700 px-4 pt-2">
                    <div class="flex overflow-x-auto hide-scrollbar space-x-4">
                        <button v-for="branch in props.branches" :key="branch.id" @click="selectBranch(branch.id)"
                            class="whitespace-nowrap py-2.5 px-1 border-b-2 font-medium text-sm transition-colors"
                            :class="activeBranchId === branch.id
                                ? 'border-blue-500 text-blue-600 dark:text-blue-400'
                                : 'border-transparent text-gray-500 hover:text-gray-700 hover:border-gray-300 dark:text-gray-400 dark:hover:text-gray-300'">
                            {{ branch.name }}
                        </button>
                    </div>
                </div>

                <!-- Tabs de Categorías -->
                <div class="bg-gray-100 dark:bg-gray-900 border-b border-gray-200 dark:border-gray-700 p-3">
                    <div class="flex overflow-x-auto hide-scrollbar gap-2">
                        <button @click="selectCategory(null)"
                            class="whitespace-nowrap px-4 py-1.5 rounded-full text-sm font-semibold transition-all shadow-sm"
                            :class="activeCategoryId === null
                                ? 'bg-blue-600 text-white shadow-blue-500/30'
                                : 'bg-white text-gray-600 hover:bg-gray-50 dark:bg-gray-800 dark:text-gray-300 dark:hover:bg-gray-700'">
                            Todas las Categorías
                        </button>
                        <button v-for="cat in availableCategories" :key="cat.id" @click="selectCategory(cat.id)"
                            class="whitespace-nowrap px-4 py-1.5 rounded-full text-sm font-semibold transition-all shadow-sm"
                            :class="activeCategoryId === cat.id
                                ? 'bg-blue-600 text-white shadow-blue-500/30'
                                : 'bg-white text-gray-600 hover:bg-gray-50 dark:bg-gray-800 dark:text-gray-300 dark:hover:bg-gray-700'">
                            {{ cat.name }}
                        </button>
                    </div>
                </div>

                <!-- Grilla de productos -->
                <div class="flex-1 overflow-y-auto p-4 bg-gray-50/50 dark:bg-gray-900">
                    <div v-if="filteredProducts.length === 0"
                        class="text-center py-10 text-gray-500 dark:text-gray-400">
                        No se encontraron productos
                    </div>
                    <div class="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-4 gap-4">
                        <div v-for="p in filteredProducts" :key="p.id" @click="addToCart(p)"
                            class="bg-white dark:bg-gray-800 border border-gray-200 dark:border-gray-700 rounded-xl p-4 cursor-pointer hover:border-blue-500 dark:hover:border-blue-500 hover:shadow-md transition-all group relative flex flex-col justify-between">
                            <div>
                                <h3
                                    class="font-bold text-gray-900 dark:text-white line-clamp-2 leading-tight group-hover:text-blue-600 dark:group-hover:text-blue-400">
                                    {{ p.name }}
                                </h3>
                                <p class="text-xs text-gray-500 dark:text-gray-400 mt-1 line-clamp-1">
                                    {{ p.category?.name || 'Varios' }} | {{ p.code }}
                                </p>
                            </div>
                            <div class="mt-4 flex items-end justify-between">
                                <div>
                                    <p class="font-black text-blue-600 dark:text-blue-400 text-lg">
                                        S/ {{ Number(p.unit_price).toFixed(2) }}
                                    </p>
                                </div>
                                <div class="text-right">
                                    <span class="inline-flex items-center rounded-md px-2 py-0.5 text-xs font-bold"
                                        :class="p.stock > 10 ? 'bg-green-100 text-green-700 dark:bg-green-900/40 dark:text-green-400' : 'bg-red-100 text-red-700 dark:bg-red-900/40 dark:text-red-400'">
                                        {{ p.stock }} uni.
                                    </span>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </section>

            <!-- Derecha: Caja / Ticket -->
            <section class="w-full lg:w-[420px] bg-white dark:bg-gray-800 flex flex-col h-full shadow-l z-10">
                <div class="p-5 border-b border-gray-200 dark:border-gray-700 bg-gray-50 dark:bg-gray-800">
                    <h2 class="text-xl font-bold flex items-center justify-between text-gray-900 dark:text-white">
                        <span>Resumen Venta</span>
                        <span
                            class="text-sm font-semibold bg-gray-200 text-gray-700 dark:bg-gray-700 dark:text-gray-300 px-3 py-1 rounded-full">
                            {{ cart.length }} items
                        </span>
                    </h2>
                </div>

                <!-- Lista del Carrito -->
                <div class="flex-1 overflow-y-auto w-full p-4 space-y-3">
                    <div v-if="cart.length === 0"
                        class="h-full flex flex-col items-center justify-center text-gray-400 dark:text-gray-500 space-y-4">
                        <svg class="h-16 w-16" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5"
                                d="M3 3h2l.4 2M7 13h10l4-8H5.4M7 13L5.4 5M7 13l-2.293 2.293c-.63.63-.184 1.707.707 1.707H17m0 0a2 2 0 100 4 2 2 0 000-4zm-8 2a2 2 0 11-4 0 2 2 0 014 0z" />
                        </svg>
                        <p class="font-medium text-lg">Caja Registradora</p>
                        <p class="text-sm">Agrega productos para registrar una venta</p>
                    </div>

                    <div v-for="(item, idx) in cart" :key="item.id"
                        class="flex flex-col gap-2 p-3 bg-gray-50 dark:bg-gray-900/50 rounded-xl border border-gray-100 dark:border-gray-700">
                        <div class="flex justify-between items-start">
                            <div class="flex-1 pr-2">
                                <h4 class="font-bold text-gray-900 dark:text-gray-100 line-clamp-1 leading-tight">{{
                                    item.name }}</h4>
                                <p class="text-xs text-gray-500 mt-0.5">S/ {{ Number(item.unit_price).toFixed(2) }}</p>
                            </div>
                            <button @click="removeFromCart(idx)" class="text-red-500 hover:text-red-700 p-1"
                                title="Quitar">
                                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                        d="M6 18L18 6M6 6l12 12"></path>
                                </svg>
                            </button>
                        </div>
                        <div class="flex items-center justify-between mt-1">
                            <div
                                class="flex items-center border border-gray-300 dark:border-gray-600 rounded-lg overflow-hidden bg-white dark:bg-gray-800">
                                <button @click="updateQuantity(idx, item.cart_quantity - 1)"
                                    class="px-3 py-1 font-bold text-gray-600 dark:text-gray-300 hover:bg-gray-100 dark:hover:bg-gray-700 transition-colors">-</button>
                                <input type="number" v-model.number="item.cart_quantity"
                                    @input="updateQuantity(idx, ($event.target as HTMLInputElement).value)"
                                    class="w-12 text-center p-0 border-none font-semibold focus:ring-0 text-sm bg-transparent dark:text-white" />
                                <button @click="updateQuantity(idx, item.cart_quantity + 1)"
                                    class="px-3 py-1 font-bold text-gray-600 dark:text-gray-300 hover:bg-gray-100 dark:hover:bg-gray-700 transition-colors">+</button>
                            </div>
                            <div class="font-bold text-gray-900 dark:text-white">
                                S/ {{ Number(item.cart_total).toFixed(2) }}
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Footer Summary (Fixed) -->
                <div
                    class="p-5 border-t border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-800 shadow-lg relative z-20">
                    <div class="flex justify-between items-center mb-2">
                        <span class="text-sm text-gray-600 dark:text-gray-400">Subtotal</span>
                        <span class="font-semibold text-gray-900 dark:text-white">S/ {{ subtotal.toFixed(2) }}</span>
                    </div>
                    <div class="flex justify-between items-center mb-3">
                        <label class="flex items-center cursor-pointer">
                            <input type="checkbox" v-model="applyIgv"
                                class="rounded border-gray-300 text-blue-600 shadow-sm focus:ring-blue-500">
                            <span class="ml-2 text-sm text-gray-600 dark:text-gray-400">Aplicar IGV (18%)</span>
                        </label>
                        <span class="font-semibold text-gray-900 dark:text-white">S/ {{ igvAmount.toFixed(2) }}</span>
                    </div>

                    <div
                        class="flex justify-between items-center border-t border-gray-200 dark:border-gray-700 pt-3 mb-5">
                        <span class="text-lg font-black text-gray-900 dark:text-white">Total a Cobrar</span>
                        <span class="text-2xl font-black text-blue-600 dark:text-blue-400">S/ {{ grandTotal.toFixed(2)
                            }}</span>
                    </div>

                    <button @click="openCheckout" :disabled="cart.length === 0"
                        class="w-full flex justify-center items-center py-4 px-4 border border-transparent rounded-xl shadow-lg text-lg font-bold text-white bg-blue-600 hover:bg-blue-700 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-blue-500 disabled:opacity-50 disabled:cursor-not-allowed transition-all">
                        Procesar Checkout
                    </button>
                </div>
            </section>
        </main>

        <!-- CHECKOUT MODAL EXTERNAL -->
        <div v-if="showCheckoutModal" class="fixed inset-0 z-[100] overflow-y-auto" aria-labelledby="modal-title"
            role="dialog" aria-modal="true">
            <div class="flex items-end justify-center min-h-screen pt-4 px-4 pb-20 text-center sm:block sm:p-0">
                <div class="fixed inset-0 bg-gray-900 bg-opacity-75 transition-opacity backdrop-blur-sm"
                    @click="closeCheckout"></div>

                <span class="hidden sm:inline-block sm:align-middle sm:h-screen" aria-hidden="true">&#8203;</span>

                <div
                    class="inline-block align-bottom bg-white dark:bg-gray-800 rounded-2xl text-left overflow-hidden shadow-2xl transform transition-all sm:my-8 sm:align-middle sm:max-w-xl w-full">
                    <div
                        class="bg-white dark:bg-gray-800 px-4 pt-5 pb-4 sm:p-6 sm:pb-4 border-b dark:border-gray-700 relative max-h-[85vh] overflow-y-auto custom-scrollbar">
                        <!-- Botón cerrar X -->
                        <button @click="closeCheckout"
                            class="absolute top-4 right-4 text-gray-400 hover:text-gray-600 dark:hover:text-gray-300 focus:outline-none">
                            <svg class="h-6 w-6" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                    d="M6 18L18 6M6 6l12 12" />
                            </svg>
                        </button>

                        <div class="sm:flex sm:items-start">
                            <div class="mt-3 text-center sm:mt-0 sm:ml-4 sm:text-left w-full">
                                <h3 class="text-2xl leading-6 font-bold text-gray-900 dark:text-white mb-6"
                                    id="modal-title">
                                    Checkout Venta
                                </h3>

                                <!-- Paso 1: Cliente -->
                                <div
                                    class="bg-gray-50 dark:bg-gray-900/50 p-4 rounded-xl mb-6 border border-gray-100 dark:border-gray-700">
                                    <h4
                                        class="font-semibold text-gray-700 dark:text-gray-200 mb-3 text-sm uppercase tracking-wider">
                                        1. Datos del Cliente</h4>

                                    <div class="flex gap-2">
                                        <input v-model="customerDni" type="text" placeholder="DNI / RUC del cliente"
                                            class="flex-1 rounded-lg border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-800 text-gray-900 dark:text-white px-3 py-2 shadow-sm focus:border-blue-500 focus:ring-blue-500 sm:text-sm"
                                            @keyup.enter="searchCustomer">
                                        <button @click="searchCustomer" :disabled="isSearchingCustomer"
                                            class="inline-flex justify-center py-2 px-4 border border-transparent shadow-sm text-sm font-medium rounded-lg text-white bg-indigo-600 hover:bg-indigo-700 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-indigo-500 disabled:opacity-50">
                                            {{ isSearchingCustomer ? 'Conectando...' : 'Buscar (RENIEC)' }}
                                        </button>
                                    </div>
                                    <div v-if="customerError"
                                        class="mt-2 text-sm text-red-600 dark:text-red-400 font-medium">
                                        {{ customerError }}
                                    </div>

                                    <!-- Manual Entry Form -->
                                    <div v-if="isManualCustomer && !selectedCustomer"
                                        class="mt-4 p-4 border border-blue-200 bg-blue-50 dark:bg-blue-900/20 dark:border-blue-800 rounded-lg">
                                        <h5 class="text-sm font-bold text-blue-800 dark:text-blue-300 mb-3">Registro
                                            Manual de Cliente</h5>
                                        <div class="space-y-3">
                                            <input v-model="manualCustomerData.name" type="text"
                                                placeholder="Nombres o Razón Social"
                                                class="block w-full border border-gray-300 rounded-md shadow-sm sm:text-sm dark:bg-gray-800 dark:border-gray-600 dark:text-white px-3 py-2">
                                            <input v-if="customerDni.length !== 11"
                                                v-model="manualCustomerData.last_name" type="text"
                                                placeholder="Apellidos"
                                                class="block w-full border border-gray-300 rounded-md shadow-sm sm:text-sm dark:bg-gray-800 dark:border-gray-600 dark:text-white px-3 py-2">
                                            <input v-model="manualCustomerData.address" type="text"
                                                placeholder="Dirección (Opcional)"
                                                class="block w-full border border-gray-300 rounded-md shadow-sm sm:text-sm dark:bg-gray-800 dark:border-gray-600 dark:text-white px-3 py-2">

                                            <button @click="saveManualCustomer" :disabled="isSavingCustomer"
                                                type="button"
                                                class="mt-2 w-full inline-flex justify-center py-2 px-4 border border-transparent shadow-sm text-sm font-medium rounded-md text-white bg-blue-600 hover:bg-blue-700 transition-colors">
                                                {{ isSavingCustomer ? 'Guardando...' : 'Guardar y Seleccionar Cliente'
                                                }}
                                            </button>
                                        </div>
                                    </div>

                                    <div v-if="selectedCustomer"
                                        class="mt-3 flex items-center p-3 bg-green-50 text-green-700 dark:bg-green-900/30 dark:text-green-400 rounded-lg border border-green-200 dark:border-green-800">
                                        <svg class="w-5 h-5 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                                d="M5 13l4 4L19 7"></path>
                                        </svg>
                                        <span class="font-medium text-sm">{{ selectedCustomer.name }} {{
                                            selectedCustomer.last_name }}</span>
                                    </div>
                                </div>

                                <!-- Paso 2: Pago -->
                                <div
                                    class="bg-gray-50 dark:bg-gray-900/50 p-4 rounded-xl mb-6 border border-gray-100 dark:border-gray-700">
                                    <h4
                                        class="font-semibold text-gray-700 dark:text-gray-200 mb-3 text-sm uppercase tracking-wider flex justify-between">
                                        <span>2. Método de Pago</span>
                                        <span class="text-blue-600 dark:text-blue-400 font-black">S/ {{
                                            grandTotal.toFixed(2) }}</span>
                                    </h4>

                                    <div class="grid grid-cols-2 gap-3 mb-4">
                                        <label
                                            class="relative flex cursor-pointer rounded-lg border bg-white p-3 shadow-sm focus:outline-none dark:bg-gray-800"
                                            :class="paymentForm.payment_method === 'cash' ? 'border-blue-500 ring-1 ring-blue-500 dark:border-blue-400 dark:ring-blue-400' : 'border-gray-300 dark:border-gray-600'">
                                            <input type="radio" name="payment_method" value="cash"
                                                v-model="paymentForm.payment_method" class="sr-only"
                                                aria-labelledby="cash-label">
                                            <span class="flex flex-1">
                                                <span class="flex flex-col">
                                                    <span id="cash-label"
                                                        class="block text-sm font-medium text-gray-900 dark:text-white">💵
                                                        Efectivo</span>
                                                </span>
                                            </span>
                                            <svg v-if="paymentForm.payment_method === 'cash'"
                                                class="h-5 w-5 text-blue-600 dark:text-blue-400" viewBox="0 0 20 20"
                                                fill="currentColor">
                                                <path fill-rule="evenodd"
                                                    d="M10 18a8 8 0 100-16 8 8 0 000 16zm3.707-9.293a1 1 0 00-1.414-1.414L9 10.586 7.707 9.293a1 1 0 00-1.414 1.414l2 2a1 1 0 001.414 0l4-4z"
                                                    clip-rule="evenodd" />
                                            </svg>
                                        </label>

                                        <label
                                            class="relative flex cursor-pointer rounded-lg border bg-white p-3 shadow-sm focus:outline-none dark:bg-gray-800"
                                            :class="paymentForm.payment_method === 'card' ? 'border-blue-500 ring-1 ring-blue-500 dark:border-blue-400 dark:ring-blue-400' : 'border-gray-300 dark:border-gray-600'">
                                            <input type="radio" name="payment_method" value="card"
                                                v-model="paymentForm.payment_method" class="sr-only"
                                                aria-labelledby="card-label">
                                            <span class="flex flex-1">
                                                <span class="flex flex-col">
                                                    <span id="card-label"
                                                        class="block text-sm font-medium text-gray-900 dark:text-white">💳
                                                        Tarjeta (POS)</span>
                                                </span>
                                            </span>
                                            <svg v-if="paymentForm.payment_method === 'card'"
                                                class="h-5 w-5 text-blue-600 dark:text-blue-400" viewBox="0 0 20 20"
                                                fill="currentColor">
                                                <path fill-rule="evenodd"
                                                    d="M10 18a8 8 0 100-16 8 8 0 000 16zm3.707-9.293a1 1 0 00-1.414-1.414L9 10.586 7.707 9.293a1 1 0 00-1.414 1.414l2 2a1 1 0 001.414 0l4-4z"
                                                    clip-rule="evenodd" />
                                            </svg>
                                        </label>

                                        <label
                                            class="relative flex cursor-pointer rounded-lg border bg-white p-3 shadow-sm focus:outline-none dark:bg-gray-800"
                                            :class="paymentForm.payment_method === 'yape' ? 'border-purple-500 ring-1 ring-purple-500 dark:border-purple-400 dark:ring-purple-400' : 'border-gray-300 dark:border-gray-600'">
                                            <input type="radio" name="payment_method" value="yape"
                                                v-model="paymentForm.payment_method" class="sr-only"
                                                aria-labelledby="yape-label">
                                            <span class="flex flex-1">
                                                <span class="flex flex-col">
                                                    <span id="yape-label"
                                                        class="block text-sm font-medium text-purple-700 dark:text-purple-400">🟢
                                                        Yape</span>
                                                </span>
                                            </span>
                                            <svg v-if="paymentForm.payment_method === 'yape'"
                                                class="h-5 w-5 text-purple-600 dark:text-purple-400" viewBox="0 0 20 20"
                                                fill="currentColor">
                                                <path fill-rule="evenodd"
                                                    d="M10 18a8 8 0 100-16 8 8 0 000 16zm3.707-9.293a1 1 0 00-1.414-1.414L9 10.586 7.707 9.293a1 1 0 00-1.414 1.414l2 2a1 1 0 001.414 0l4-4z"
                                                    clip-rule="evenodd" />
                                            </svg>
                                        </label>

                                        <label
                                            class="relative flex cursor-pointer rounded-lg border bg-white p-3 shadow-sm focus:outline-none dark:bg-gray-800"
                                            :class="paymentForm.payment_method === 'plin' ? 'border-pink-500 ring-1 ring-pink-500 dark:border-pink-400 dark:ring-pink-400' : 'border-gray-300 dark:border-gray-600'">
                                            <input type="radio" name="payment_method" value="plin"
                                                v-model="paymentForm.payment_method" class="sr-only"
                                                aria-labelledby="plin-label">
                                            <span class="flex flex-1">
                                                <span class="flex flex-col">
                                                    <span id="plin-label"
                                                        class="block text-sm font-medium text-pink-700 dark:text-pink-400">🔵
                                                        Plin</span>
                                                </span>
                                            </span>
                                            <svg v-if="paymentForm.payment_method === 'plin'"
                                                class="h-5 w-5 text-pink-600 dark:text-pink-400" viewBox="0 0 20 20"
                                                fill="currentColor">
                                                <path fill-rule="evenodd"
                                                    d="M10 18a8 8 0 100-16 8 8 0 000 16zm3.707-9.293a1 1 0 00-1.414-1.414L9 10.586 7.707 9.293a1 1 0 00-1.414 1.414l2 2a1 1 0 001.414 0l4-4z"
                                                    clip-rule="evenodd" />
                                            </svg>
                                        </label>
                                    </div>

                                    <!-- QR Code Placeholder para Yape o Plin -->
                                    <div v-if="paymentForm.payment_method === 'yape' || paymentForm.payment_method === 'plin'"
                                        class="flex flex-col items-center justify-center p-4 bg-white dark:bg-gray-800 border-2 border-dashed border-gray-300 dark:border-gray-600 rounded-lg">
                                        <div
                                            class="h-32 w-32 bg-gray-200 dark:bg-gray-700 flex items-center justify-center rounded-xl mb-3 shadow-inner">
                                            <span
                                                class="text-xs font-bold text-gray-500 dark:text-gray-400 text-center">QR
                                                Code<br>(Placeholder)</span>
                                            <!-- En prod: <img src="/images/qr-yape.png" /> -->
                                        </div>
                                        <p class="text-sm font-bold text-gray-700 dark:text-gray-300">Escanea para pagar
                                            S/ {{ grandTotal.toFixed(2) }}</p>
                                    </div>
                                </div>

                                <!-- Paso 3: Comprobante -->
                                <div
                                    class="bg-gray-50 dark:bg-gray-900/50 p-4 rounded-xl border border-gray-100 dark:border-gray-700">
                                    <h4
                                        class="font-semibold text-gray-700 dark:text-gray-200 mb-3 text-sm uppercase tracking-wider">
                                        3. Emisión</h4>
                                    <div class="flex gap-4">
                                        <label class="flex items-center">
                                            <input type="radio" value="ticket" v-model="paymentForm.voucher"
                                                class="h-4 w-4 text-blue-600 border-gray-300 focus:ring-blue-500">
                                            <span class="ml-2 text-sm text-gray-700 dark:text-gray-300">Boleta de
                                                Venta</span>
                                        </label>
                                        <label class="flex items-center">
                                            <input type="radio" value="invoice" v-model="paymentForm.voucher"
                                                class="h-4 w-4 text-blue-600 border-gray-300 focus:ring-blue-500">
                                            <span class="ml-2 text-sm text-gray-700 dark:text-gray-300">Factura</span>
                                        </label>
                                    </div>
                                </div>

                            </div>
                        </div>

                        <div
                            class="bg-gray-50 dark:bg-gray-800/80 mt-6 pt-4 sm:flex sm:flex-row-reverse border-t dark:border-gray-700">
                            <button type="button" @click="submitSale" :disabled="isProcessingSale"
                                class="w-full inline-flex justify-center rounded-xl border border-transparent shadow-md px-6 py-3 bg-blue-600 text-base font-bold text-white hover:bg-blue-700 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-blue-500 sm:ml-3 sm:w-auto sm:text-sm disabled:opacity-50 transition-all">
                                {{ isProcessingSale ? 'Procesando...' : 'Confirmar Venta' }}
                            </button>
                            <button type="button" @click="closeCheckout"
                                class="mt-3 w-full inline-flex justify-center rounded-xl border border-gray-300 shadow-sm px-6 py-3 bg-white text-base font-medium text-gray-700 hover:bg-gray-50 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-blue-500 sm:mt-0 sm:ml-3 sm:w-auto sm:text-sm dark:bg-gray-800 dark:border-gray-600 dark:text-gray-300 dark:hover:bg-gray-700">
                                Cancelar
                            </button>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </AppLayout>
</template>
