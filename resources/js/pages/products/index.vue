<script setup lang="ts">
import { Head, router, useForm } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import ProductsController from '@/actions/App/Http/Controllers/ProductsController';
import InputError from '@/components/InputError.vue';
import SimplePager from '@/components/SimplePager.vue';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';
import AppLayout from '@/layouts/AppLayout.vue';
import { index as productsIndex } from '@/routes/products';
import { type BreadcrumbItem } from '@/types';

const breadcrumbs: BreadcrumbItem[] = [
    {
        title: 'Productos',
        href: productsIndex().url,
    },
];

type Category = {
    id: number;
    name: string;
};

type Products = {
    id: number;
    id_categories: number | null;
    code: string;
    name: string;
    description: string;
    unit_price: number;
    higher_price: number | null;
    stock: number;
    expiration_date: string;
    promotion_discount: number;
    state: 'active' | 'inactive';
    image: string | null;
    barcodes?: { barcode: string; units_per_pack: number }[];
};

type PaginatedProducts = {
    data: Products[];
    prev_page_url: string | null;
    next_page_url: string | null;
};

type props = {
    products: Products[] | PaginatedProducts;
    categories: Category[];
    // El stock que se ve y se edita es el de esta sucursal (catálogo compartido, ADR-010).
    branches: { id: number; name: string }[];
    stock_branch_id: number | null;
};

const props = defineProps<props>();
const products = computed<Products[]>(() =>
    Array.isArray(props.products)
        ? props.products
        : (props.products?.data ?? []),
);
const categories = computed(() => props.categories);
const pagination = computed(() =>
    Array.isArray(props.products) ? null : props.products,
);
const stockBranchName = computed(
    () =>
        props.branches.find((b) => b.id === props.stock_branch_id)?.name ?? '',
);
const selectStockBranch = (event: Event) => {
    router.get(
        ProductsController.index.url(),
        { branch_id: (event.target as HTMLSelectElement).value },
        { preserveScroll: true },
    );
};

const editingId = ref<number | null>(null);

const form = useForm({
    id_categories: props.categories?.[0]?.id ?? '',
    code: '',
    name: '',
    description: '',
    unit_price: 0,
    higher_price: 0,
    stock: 0,
    expiration_date: '',
    promotion_discount: 0,
    state: 'active',
    image: null as File | null,
    // Códigos de barras adicionales: EAN de la unidad, del pack (x6, x12) o del proveedor.
    barcodes: [] as { barcode: string; units_per_pack: number }[],
    branch_id: props.stock_branch_id,
    // Saldo visto al abrir la ficha: el servidor no sobrescribe uno que cambió mientras tanto.
    expected_stock: null as number | null,
});

// Image preview URL (local blob for new uploads, or existing URL)
const imagePreviewUrl = ref<string | null>(null);

const onFileChange = (event: Event) => {
    const file = (event.target as HTMLInputElement).files?.[0] ?? null;
    form.image = file;
    if (file) {
        imagePreviewUrl.value = URL.createObjectURL(file);
    } else {
        imagePreviewUrl.value = null;
    }
};

const deleteForm = useForm({});
const deleteError = computed(
    () => (deleteForm.errors as Record<string, string | undefined>).delete,
);

const isEditing = computed(() => editingId.value !== null);

const resetForm = (): void => {
    editingId.value = null;
    form.reset();
    form.clearErrors();
    form.id_categories = props.categories?.[0]?.id ?? '';
    form.image = null;
    imagePreviewUrl.value = null;
};

const startEdit = (products: Products): void => {
    editingId.value = products.id;
    form.clearErrors();
    form.id_categories =
        products.id_categories ?? props.categories?.[0]?.id ?? '';
    form.code = products.code;
    form.name = products.name;
    form.description = products.description;
    form.unit_price = products.unit_price;
    form.higher_price = products.higher_price ?? 0;
    form.stock = products.stock;
    form.expected_stock = products.stock;
    form.expiration_date = products.expiration_date;
    form.promotion_discount = products.promotion_discount;
    form.state = products.state;
    form.image = null;
    form.barcodes = (products.barcodes ?? []).map((b) => ({
        barcode: b.barcode,
        units_per_pack: b.units_per_pack,
    }));
    // Show existing image as preview
    imagePreviewUrl.value = products.image ?? null;
};

const submit = (): void => {
    const options = {
        preserveScroll: true,
        forceFormData: true,
        onSuccess: () => resetForm(),
    };
    if (isEditing.value && editingId.value !== null) {
        // Laravel requires _method spoofing for PUT with multipart/form-data
        form.transform((data) => ({ ...data, _method: 'PUT' })).post(
            ProductsController.update.url(editingId.value),
            options,
        );
        return;
    }
    form.post(ProductsController.store.url(), options);
};

const remove = (products: Products): void => {
    if (!confirm(`Eliminar producto "${products.name}"?`)) {
        return;
    }

    deleteForm.delete(ProductsController.destroy.url(products.id), {
        preserveScroll: true,
    });
};
</script>

<template>
    <Head title="Productos" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <!-- Main Content -->
        <main class="min-h-screen bg-gray-50 p-6 dark:bg-gray-900">
            <!-- Header -->
            <div class="mb-6 flex items-center justify-between">
                <div>
                    <h1
                        class="text-2xl font-bold text-gray-900 dark:text-white"
                    >
                        Gestión de Productos
                    </h1>
                </div>
                <label
                    v-if="props.branches.length > 1"
                    class="flex items-center gap-2 text-sm text-gray-600 dark:text-gray-300"
                >
                    Stock de la sucursal
                    <select
                        :value="props.stock_branch_id ?? ''"
                        class="rounded-lg border border-gray-300 bg-white px-3 py-2 text-gray-900 dark:border-gray-600 dark:bg-gray-900 dark:text-white"
                        @change="selectStockBranch"
                    >
                        <option
                            v-for="branch in props.branches"
                            :key="branch.id"
                            :value="branch.id"
                        >
                            {{ branch.name }}
                        </option>
                    </select>
                </label>
            </div>

            <!-- KPIs Cards -->
            <div
                class="mb-6 grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-4"
            >
                <!-- Total Productos -->
                <div
                    class="rounded-xl border border-gray-200 bg-white p-5 shadow-sm transition-all hover:shadow-md dark:border-gray-700 dark:bg-gray-800"
                >
                    <div class="flex items-center justify-between">
                        <div>
                            <p
                                class="text-sm font-medium text-gray-600 dark:text-gray-400"
                            >
                                Total Productos
                            </p>
                            <h3
                                class="mt-1 text-3xl font-bold text-gray-900 dark:text-white"
                            >
                                {{ products.length }}
                            </h3>
                        </div>
                        <div
                            class="flex h-12 w-12 items-center justify-center rounded-lg bg-blue-50 dark:bg-blue-900/30"
                        >
                            <svg
                                class="h-6 w-6 text-blue-600 dark:text-blue-400"
                                fill="none"
                                stroke="currentColor"
                                viewBox="0 0 24 24"
                            >
                                <path
                                    stroke-linecap="round"
                                    stroke-linejoin="round"
                                    stroke-width="2"
                                    d="M20 7l-8-4-8 4m16 0l-8 4m8-4v10l-8 4m0-10L4 7m8 4v10M4 7v10l8 4"
                                />
                            </svg>
                        </div>
                    </div>
                </div>

                <!-- Stock Bajo -->
                <div
                    class="rounded-xl border border-gray-200 bg-white p-5 shadow-sm transition-all hover:shadow-md dark:border-gray-700 dark:bg-gray-800"
                >
                    <div class="flex items-center justify-between">
                        <div>
                            <p
                                class="text-sm font-medium text-gray-600 dark:text-gray-400"
                            >
                                Stock Bajo
                            </p>
                            <h3
                                class="mt-1 text-3xl font-bold text-orange-600 dark:text-orange-400"
                            >
                                {{
                                    products.filter((p) => p.stock < 10).length
                                }}
                            </h3>
                        </div>
                        <div
                            class="flex h-12 w-12 items-center justify-center rounded-lg bg-orange-50 dark:bg-orange-900/30"
                        >
                            <svg
                                class="h-6 w-6 text-orange-600 dark:text-orange-400"
                                fill="none"
                                stroke="currentColor"
                                viewBox="0 0 24 24"
                            >
                                <path
                                    stroke-linecap="round"
                                    stroke-linejoin="round"
                                    stroke-width="2"
                                    d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"
                                />
                            </svg>
                        </div>
                    </div>
                </div>

                <!-- Por Vencer -->
                <div
                    class="rounded-xl border border-gray-200 bg-white p-5 shadow-sm transition-all hover:shadow-md dark:border-gray-700 dark:bg-gray-800"
                >
                    <div class="flex items-center justify-between">
                        <div>
                            <p
                                class="text-sm font-medium text-gray-600 dark:text-gray-400"
                            >
                                Por Vencer
                            </p>
                            <h3
                                class="mt-1 text-3xl font-bold text-red-600 dark:text-red-400"
                            >
                                {{
                                    products.filter(
                                        (p) =>
                                            new Date(p.expiration_date) <
                                            new Date(
                                                Date.now() +
                                                    7 * 24 * 60 * 60 * 1000,
                                            ),
                                    ).length
                                }}
                            </h3>
                        </div>
                        <div
                            class="flex h-12 w-12 items-center justify-center rounded-lg bg-red-50 dark:bg-red-900/30"
                        >
                            <svg
                                class="h-6 w-6 text-red-600 dark:text-red-400"
                                fill="none"
                                stroke="currentColor"
                                viewBox="0 0 24 24"
                            >
                                <path
                                    stroke-linecap="round"
                                    stroke-linejoin="round"
                                    stroke-width="2"
                                    d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"
                                />
                            </svg>
                        </div>
                    </div>
                </div>

                <!-- Valor Inventario -->
                <div
                    class="rounded-xl border border-gray-200 bg-white p-5 shadow-sm transition-all hover:shadow-md dark:border-gray-700 dark:bg-gray-800"
                >
                    <div class="flex items-center justify-between">
                        <div>
                            <p
                                class="text-sm font-medium text-gray-600 dark:text-gray-400"
                            >
                                Valor Inventario
                            </p>
                            <h3
                                class="mt-1 text-3xl font-bold text-green-600 dark:text-green-400"
                            >
                                S/
                                {{
                                    products
                                        .reduce(
                                            (sum, p) =>
                                                sum +
                                                Number(p.unit_price) * p.stock,
                                            0,
                                        )
                                        .toFixed(2)
                                }}
                            </h3>
                        </div>
                        <div
                            class="flex h-12 w-12 items-center justify-center rounded-lg bg-green-50 dark:bg-green-900/30"
                        >
                            <svg
                                class="h-6 w-6 text-green-600 dark:text-green-400"
                                fill="none"
                                stroke="currentColor"
                                viewBox="0 0 24 24"
                            >
                                <path
                                    stroke-linecap="round"
                                    stroke-linejoin="round"
                                    stroke-width="2"
                                    d="M12 8c-1.657 0-3 .895-3 2s1.343 2 3 2 3 .895 3 2-1.343 2-3 2m0-8c1.11 0 2.08.402 2.599 1M12 8V7m0 1v8m0 0v1m0-1c-1.11 0-2.08-.402-2.599-1M21 12a9 9 0 11-18 0 9 9 0 0118 0z"
                                />
                            </svg>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Formulario de Producto -->
            <section
                class="mb-6 rounded-xl border border-gray-200 bg-white p-6 shadow-sm dark:border-gray-700 dark:bg-gray-800"
            >
                <div class="mb-5 flex items-center gap-3">
                    <div
                        class="flex h-10 w-10 items-center justify-center rounded-lg bg-blue-50 dark:bg-blue-900/30"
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
                                d="M12 6v6m0 0v6m0-6h6m-6 0H6"
                            />
                        </svg>
                    </div>
                    <div>
                        <h2
                            class="text-lg font-bold text-gray-900 dark:text-white"
                        >
                            {{
                                isEditing ? 'Editar producto' : 'Nuevo producto'
                            }}
                        </h2>
                    </div>
                </div>

                <form
                    class="grid gap-5 md:grid-cols-2 lg:grid-cols-3"
                    @submit.prevent="submit"
                >
                    <!-- Categoría -->
                    <div class="space-y-2">
                        <Label
                            for="id_categories"
                            class="text-sm font-medium text-gray-700 dark:text-gray-300"
                            >Categoría</Label
                        >
                        <select
                            id="id_categories"
                            v-model="form.id_categories"
                            required
                            class="w-full rounded-lg border border-gray-300 bg-white px-4 py-2.5 text-sm text-gray-900 transition-all focus:border-blue-500 focus:ring-2 focus:ring-blue-500/20 focus:outline-none dark:border-gray-600 dark:bg-gray-900 dark:text-white dark:focus:border-blue-400 dark:focus:ring-blue-400/20"
                        >
                            <option value="" disabled>Seleccione</option>
                            <option
                                v-for="c in categories"
                                :key="c.id"
                                :value="c.id"
                            >
                                {{ c.name }}
                            </option>
                        </select>
                        <InputError :message="form.errors.id_categories" />
                    </div>

                    <!-- Código -->
                    <div class="space-y-2">
                        <Label
                            for="code"
                            class="text-sm font-medium text-gray-700 dark:text-gray-300"
                            >Código</Label
                        >
                        <input
                            id="code"
                            v-model="form.code"
                            type="text"
                            placeholder="Ej: PROD-001"
                            required
                            class="w-full rounded-lg border border-gray-300 bg-white px-4 py-2.5 text-sm text-gray-900 placeholder-gray-400 transition-all focus:border-blue-500 focus:ring-2 focus:ring-blue-500/20 focus:outline-none dark:border-gray-600 dark:bg-gray-900 dark:text-white dark:placeholder-gray-500 dark:focus:border-blue-400 dark:focus:ring-blue-400/20"
                        />
                        <InputError :message="form.errors.code" />
                    </div>

                    <!-- Nombre -->
                    <div class="space-y-2">
                        <Label
                            for="name"
                            class="text-sm font-medium text-gray-700 dark:text-gray-300"
                            >Nombre</Label
                        >
                        <input
                            id="name"
                            v-model="form.name"
                            type="text"
                            placeholder="Ej: Yogurt Natural"
                            required
                            class="w-full rounded-lg border border-gray-300 bg-white px-4 py-2.5 text-sm text-gray-900 placeholder-gray-400 transition-all focus:border-blue-500 focus:ring-2 focus:ring-blue-500/20 focus:outline-none dark:border-gray-600 dark:bg-gray-900 dark:text-white dark:placeholder-gray-500 dark:focus:border-blue-400 dark:focus:ring-blue-400/20"
                        />
                        <InputError :message="form.errors.name" />
                    </div>

                    <!-- Descripción -->
                    <div class="space-y-2 md:col-span-2">
                        <Label
                            for="description"
                            class="text-sm font-medium text-gray-700 dark:text-gray-300"
                            >Descripción</Label
                        >
                        <input
                            id="description"
                            v-model="form.description"
                            type="text"
                            placeholder="Descripción del producto"
                            required
                            class="w-full rounded-lg border border-gray-300 bg-white px-4 py-2.5 text-sm text-gray-900 placeholder-gray-400 transition-all focus:border-blue-500 focus:ring-2 focus:ring-blue-500/20 focus:outline-none dark:border-gray-600 dark:bg-gray-900 dark:text-white dark:placeholder-gray-500 dark:focus:border-blue-400 dark:focus:ring-blue-400/20"
                        />
                        <InputError :message="form.errors.description" />
                    </div>

                    <!-- Precio Unitario -->
                    <div class="space-y-2">
                        <Label
                            for="unit_price"
                            class="text-sm font-medium text-gray-700 dark:text-gray-300"
                            >Precio Unitario</Label
                        >
                        <input
                            id="unit_price"
                            v-model="form.unit_price"
                            type="number"
                            step="0.01"
                            placeholder="0.00"
                            required
                            class="w-full rounded-lg border border-gray-300 bg-white px-4 py-2.5 text-sm text-gray-900 placeholder-gray-400 transition-all focus:border-blue-500 focus:ring-2 focus:ring-blue-500/20 focus:outline-none dark:border-gray-600 dark:bg-gray-900 dark:text-white dark:placeholder-gray-500 dark:focus:border-blue-400 dark:focus:ring-blue-400/20"
                        />
                        <InputError :message="form.errors.unit_price" />
                    </div>

                    <!-- Precio Mayor -->
                    <div class="space-y-2">
                        <Label
                            for="higher_price"
                            class="text-sm font-medium text-gray-700 dark:text-gray-300"
                            >Precio al Mayor</Label
                        >
                        <input
                            id="higher_price"
                            v-model="form.higher_price"
                            type="number"
                            step="0.01"
                            placeholder="0.00"
                            class="w-full rounded-lg border border-gray-300 bg-white px-4 py-2.5 text-sm text-gray-900 placeholder-gray-400 transition-all focus:border-blue-500 focus:ring-2 focus:ring-blue-500/20 focus:outline-none dark:border-gray-600 dark:bg-gray-900 dark:text-white dark:placeholder-gray-500 dark:focus:border-blue-400 dark:focus:ring-blue-400/20"
                        />
                        <InputError :message="form.errors.higher_price" />
                    </div>

                    <!-- Códigos de barras -->
                    <div class="space-y-2 md:col-span-2">
                        <Label
                            class="text-sm font-medium text-gray-700 dark:text-gray-300"
                            >Códigos de barras adicionales</Label
                        >
                        <p class="text-xs text-gray-500 dark:text-gray-400">
                            El código principal ya se escanea. Agrega el EAN del
                            pack (con sus unidades) o el del proveedor.
                        </p>
                        <div
                            v-for="(barcode, index) in form.barcodes"
                            :key="index"
                            class="flex items-center gap-2"
                        >
                            <input
                                v-model="barcode.barcode"
                                type="text"
                                inputmode="numeric"
                                placeholder="7750182006088"
                                :aria-label="`Código ${index + 1}`"
                                class="flex-1 rounded-lg border border-gray-300 bg-white px-3 py-2 text-sm text-gray-900 dark:border-gray-600 dark:bg-gray-900 dark:text-white"
                            />
                            <input
                                v-model.number="barcode.units_per_pack"
                                type="number"
                                min="1"
                                :aria-label="`Unidades del código ${index + 1}`"
                                class="w-24 rounded-lg border border-gray-300 bg-white px-3 py-2 text-sm text-gray-900 dark:border-gray-600 dark:bg-gray-900 dark:text-white"
                            />
                            <span class="text-xs text-gray-500">unid.</span>
                            <button
                                type="button"
                                class="text-sm text-red-600 hover:underline"
                                @click="form.barcodes.splice(index, 1)"
                            >
                                Quitar
                            </button>
                        </div>
                        <button
                            type="button"
                            class="text-sm font-medium text-blue-600 hover:underline"
                            @click="
                                form.barcodes.push({
                                    barcode: '',
                                    units_per_pack: 1,
                                })
                            "
                        >
                            + Agregar código
                        </button>
                        <InputError
                            v-for="(message, key) in form.errors"
                            v-show="String(key).startsWith('barcodes')"
                            :key="key"
                            :message="message"
                        />
                    </div>

                    <!-- Stock -->
                    <div class="space-y-2">
                        <Label
                            for="stock"
                            class="text-sm font-medium text-gray-700 dark:text-gray-300"
                            >Stock<template v-if="stockBranchName">
                                en {{ stockBranchName }}</template
                            ></Label
                        >
                        <input
                            id="stock"
                            v-model="form.stock"
                            type="number"
                            placeholder="0"
                            required
                            class="w-full rounded-lg border border-gray-300 bg-white px-4 py-2.5 text-sm text-gray-900 placeholder-gray-400 transition-all focus:border-blue-500 focus:ring-2 focus:ring-blue-500/20 focus:outline-none dark:border-gray-600 dark:bg-gray-900 dark:text-white dark:placeholder-gray-500 dark:focus:border-blue-400 dark:focus:ring-blue-400/20"
                        />
                        <InputError :message="form.errors.stock" />
                    </div>

                    <!-- Fecha Vencimiento -->
                    <div class="space-y-2">
                        <Label
                            for="expiration_date"
                            class="text-sm font-medium text-gray-700 dark:text-gray-300"
                            >Fecha de Vencimiento</Label
                        >
                        <input
                            id="expiration_date"
                            v-model="form.expiration_date"
                            type="date"
                            class="w-full rounded-lg border border-gray-300 bg-white px-4 py-2.5 text-sm text-gray-900 transition-all focus:border-blue-500 focus:ring-2 focus:ring-blue-500/20 focus:outline-none dark:border-gray-600 dark:bg-gray-900 dark:text-white dark:focus:border-blue-400 dark:focus:ring-blue-400/20"
                        />
                        <InputError :message="form.errors.expiration_date" />
                    </div>

                    <!-- Descuento -->
                    <div class="space-y-2">
                        <Label
                            for="promotion_discount"
                            class="text-sm font-medium text-gray-700 dark:text-gray-300"
                            >Descuento %</Label
                        >
                        <input
                            id="promotion_discount"
                            v-model="form.promotion_discount"
                            type="number"
                            min="0"
                            max="100"
                            placeholder="0"
                            class="w-full rounded-lg border border-gray-300 bg-white px-4 py-2.5 text-sm text-gray-900 placeholder-gray-400 transition-all focus:border-blue-500 focus:ring-2 focus:ring-blue-500/20 focus:outline-none dark:border-gray-600 dark:bg-gray-900 dark:text-white dark:placeholder-gray-500 dark:focus:border-blue-400 dark:focus:ring-blue-400/20"
                        />
                        <InputError :message="form.errors.promotion_discount" />
                    </div>

                    <!-- Estado -->
                    <div class="space-y-2">
                        <Label
                            for="state"
                            class="text-sm font-medium text-gray-700 dark:text-gray-300"
                            >Estado</Label
                        >
                        <select
                            id="state"
                            v-model="form.state"
                            required
                            class="w-full rounded-lg border border-gray-300 bg-white px-4 py-2.5 text-sm text-gray-900 transition-all focus:border-blue-500 focus:ring-2 focus:ring-blue-500/20 focus:outline-none dark:border-gray-600 dark:bg-gray-900 dark:text-white dark:focus:border-blue-400 dark:focus:ring-blue-400/20"
                        >
                            <option value="active">🟢 Activo</option>
                            <option value="inactive">🔴 Inactivo</option>
                        </select>
                        <InputError :message="form.errors.state" />
                    </div>

                    <!-- Imagen -->
                    <div class="space-y-2 md:col-span-2">
                        <Label
                            for="image"
                            class="text-sm font-medium text-gray-700 dark:text-gray-300"
                            >Imagen del producto</Label
                        >
                        <div class="flex items-center gap-4">
                            <!-- Preview -->
                            <div class="flex-shrink-0">
                                <img
                                    v-if="imagePreviewUrl"
                                    :src="imagePreviewUrl"
                                    alt="Vista previa"
                                    class="h-20 w-20 rounded-xl border border-gray-200 object-cover shadow-sm dark:border-gray-700"
                                />
                                <div
                                    v-else
                                    class="flex h-20 w-20 items-center justify-center rounded-xl border border-dashed border-gray-300 bg-gray-100 text-2xl text-gray-400 dark:border-gray-600 dark:bg-gray-800 dark:text-gray-500"
                                >
                                    📷
                                </div>
                            </div>
                            <!-- Input -->
                            <div class="flex-1">
                                <input
                                    id="image"
                                    type="file"
                                    accept="image/*"
                                    class="w-full rounded-lg border border-gray-300 bg-white px-3 py-2 text-sm text-gray-700 file:mr-3 file:cursor-pointer file:rounded-lg file:border-0 file:bg-blue-50 file:px-3 file:py-1.5 file:text-xs file:font-semibold file:text-blue-700 hover:file:bg-blue-100 focus:outline-none dark:border-gray-600 dark:bg-gray-900 dark:text-gray-300 dark:file:bg-blue-900/30 dark:file:text-blue-400 dark:hover:file:bg-blue-900/50"
                                    @change="onFileChange"
                                />
                                <p
                                    class="mt-1 text-xs text-gray-500 dark:text-gray-400"
                                >
                                    JPG, PNG, WEBP · máx. 2 MB.
                                    {{
                                        isEditing
                                            ? 'Deja vacío para conservar la imagen actual.'
                                            : ''
                                    }}
                                </p>
                                <InputError
                                    :message="(form.errors as any).image"
                                />
                            </div>
                        </div>
                    </div>

                    <!-- Botones -->
                    <div class="col-span-full flex gap-3 pt-2">
                        <Button
                            type="submit"
                            :disabled="form.processing || deleteForm.processing"
                            size="lg"
                        >
                            <span
                                v-if="form.processing"
                                class="h-4 w-4 animate-spin rounded-full border-2 border-white border-t-transparent"
                            ></span>
                            {{ isEditing ? 'Actualizar' : 'Crear Producto' }}
                        </Button>
                        <Button
                            v-if="isEditing"
                            type="button"
                            variant="secondary"
                            @click="resetForm"
                        >
                            Cancelar
                        </Button>
                    </div>
                </form>
            </section>

            <!-- Tabla de Productos -->
            <section
                class="rounded-xl border border-gray-200 bg-white shadow-sm dark:border-gray-700 dark:bg-gray-800"
            >
                <div class="border-b border-gray-200 p-6 dark:border-gray-700">
                    <div class="flex items-center justify-between">
                        <div class="flex items-center gap-3">
                            <div
                                class="flex h-10 w-10 items-center justify-center rounded-lg bg-blue-50 dark:bg-blue-900/30"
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
                                    Listado de Productos
                                </h2>
                                <p
                                    class="text-sm text-gray-500 dark:text-gray-400"
                                >
                                    {{ products.length }} productos registrados
                                </p>
                            </div>
                        </div>
                        <div
                            class="flex items-center gap-2 rounded-full bg-blue-50 px-4 py-2 dark:bg-blue-900/30"
                        >
                            <span
                                class="text-sm font-semibold text-blue-700 dark:text-blue-400"
                                >{{ products.length }}</span
                            >
                            <span
                                class="text-sm text-blue-600 dark:text-blue-400"
                                >productos</span
                            >
                        </div>
                    </div>
                </div>

                <div class="overflow-x-auto">
                    <table class="w-full text-sm">
                        <thead class="bg-gray-50 dark:bg-gray-900/50">
                            <tr>
                                <th
                                    class="px-4 py-3 text-left font-semibold text-gray-700 dark:text-gray-300"
                                >
                                    Imagen
                                </th>
                                <th
                                    class="px-4 py-3 text-left font-semibold text-gray-700 dark:text-gray-300"
                                >
                                    Producto
                                </th>
                                <th
                                    class="px-4 py-3 text-left font-semibold text-gray-700 dark:text-gray-300"
                                >
                                    Código
                                </th>
                                <th
                                    class="px-4 py-3 text-left font-semibold text-gray-700 dark:text-gray-300"
                                >
                                    Categoría
                                </th>
                                <th
                                    class="px-4 py-3 text-left font-semibold text-gray-700 dark:text-gray-300"
                                >
                                    Precio
                                </th>
                                <th
                                    class="px-4 py-3 text-left font-semibold text-gray-700 dark:text-gray-300"
                                >
                                    Stock
                                </th>
                                <th
                                    class="px-4 py-3 text-left font-semibold text-gray-700 dark:text-gray-300"
                                >
                                    Vencimiento
                                </th>
                                <th
                                    class="px-4 py-3 text-left font-semibold text-gray-700 dark:text-gray-300"
                                >
                                    Estado
                                </th>
                                <th
                                    class="px-4 py-3 text-left font-semibold text-gray-700 dark:text-gray-300"
                                >
                                    Acciones
                                </th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-if="products.length === 0">
                                <td colspan="9" class="px-4 py-12 text-center">
                                    <div
                                        class="flex flex-col items-center gap-3"
                                    >
                                        <svg
                                            class="h-12 w-12 text-gray-300 dark:text-gray-600"
                                            fill="none"
                                            stroke="currentColor"
                                            viewBox="0 0 24 24"
                                        >
                                            <path
                                                stroke-linecap="round"
                                                stroke-linejoin="round"
                                                stroke-width="2"
                                                d="M20 7l-8-4-8 4m16 0l-8 4m8-4v10l-8 4m0-10L4 7m8 4v10M4 7v10l8 4"
                                            />
                                        </svg>
                                        <p
                                            class="text-gray-500 dark:text-gray-400"
                                        >
                                            No hay productos registrados
                                        </p>
                                        <Button
                                            type="button"
                                            @click="editingId = null"
                                            class="mt-2"
                                        >
                                            + Agregar primer producto
                                        </Button>
                                    </div>
                                </td>
                            </tr>
                            <tr
                                v-for="p in products"
                                :key="p.id"
                                class="border-t border-gray-100 transition-colors hover:bg-gray-50 dark:border-gray-700 dark:hover:bg-gray-700/50"
                            >
                                <td class="px-4 py-3">
                                    <img
                                        v-if="p.image"
                                        :src="p.image"
                                        :alt="p.name"
                                        class="h-12 w-12 rounded-lg border border-gray-200 object-cover dark:border-gray-700"
                                    />
                                    <div
                                        v-else
                                        class="flex h-12 w-12 items-center justify-center rounded-lg bg-gray-100 text-xs text-gray-400 dark:bg-gray-800 dark:text-gray-500"
                                    >
                                        📷
                                    </div>
                                </td>
                                <td class="px-4 py-3">
                                    <div>
                                        <p
                                            class="font-semibold text-gray-900 dark:text-white"
                                        >
                                            {{ p.name }}
                                        </p>
                                        <p
                                            class="line-clamp-1 text-xs text-gray-500 dark:text-gray-400"
                                        >
                                            {{ p.description }}
                                        </p>
                                    </div>
                                </td>
                                <td class="px-4 py-3">
                                    <span
                                        class="rounded-md bg-gray-100 px-2 py-1 text-xs font-medium text-gray-700 dark:bg-gray-700 dark:text-gray-300"
                                        >{{ p.code }}</span
                                    >
                                </td>
                                <td
                                    class="px-4 py-3 text-gray-600 dark:text-gray-400"
                                >
                                    {{
                                        categories.find(
                                            (c) => c.id === p.id_categories,
                                        )?.name || 'Sin categoría'
                                    }}
                                </td>
                                <td class="px-4 py-3">
                                    <div>
                                        <p
                                            class="font-semibold text-gray-900 dark:text-white"
                                        >
                                            S/
                                            {{
                                                Number(p.unit_price).toFixed(2)
                                            }}
                                        </p>
                                        <p
                                            v-if="p.higher_price"
                                            class="text-xs text-gray-500 dark:text-gray-400"
                                        >
                                            Mayor: S/
                                            {{
                                                Number(p.higher_price).toFixed(
                                                    2,
                                                )
                                            }}
                                        </p>
                                    </div>
                                </td>
                                <td class="px-4 py-3">
                                    <span
                                        class="inline-flex items-center gap-1 rounded-full px-3 py-1 text-xs font-medium"
                                        :class="
                                            p.stock < 10
                                                ? 'bg-red-100 text-red-700 dark:bg-red-900/50 dark:text-red-400'
                                                : 'bg-green-100 text-green-700 dark:bg-green-900/50 dark:text-green-400'
                                        "
                                    >
                                        <span
                                            :class="
                                                p.stock < 10
                                                    ? 'bg-red-600'
                                                    : 'bg-green-600'
                                            "
                                            class="h-1.5 w-1.5 rounded-full"
                                        ></span>
                                        {{ p.stock }} unid.
                                    </span>
                                </td>
                                <td
                                    class="px-4 py-3 text-gray-600 dark:text-gray-400"
                                >
                                    {{
                                        new Date(
                                            p.expiration_date,
                                        ).toLocaleDateString('es-PE')
                                    }}
                                </td>
                                <td class="px-4 py-3">
                                    <span
                                        class="inline-flex items-center gap-1 rounded-full px-3 py-1 text-xs font-medium"
                                        :class="
                                            p.state === 'active'
                                                ? 'bg-blue-100 text-blue-700 dark:bg-blue-900/50 dark:text-blue-400'
                                                : 'bg-gray-100 text-gray-700 dark:bg-gray-700 dark:text-gray-400'
                                        "
                                    >
                                        <span
                                            :class="
                                                p.state === 'active'
                                                    ? 'bg-blue-600'
                                                    : 'bg-gray-600'
                                            "
                                            class="h-1.5 w-1.5 rounded-full"
                                        ></span>
                                        {{
                                            p.state === 'active'
                                                ? 'Activo'
                                                : 'Inactivo'
                                        }}
                                    </span>
                                </td>
                                <td class="px-4 py-3">
                                    <div class="flex items-center gap-2">
                                        <Button
                                            type="button"
                                            size="sm"
                                            variant="secondary"
                                            @click="startEdit(p)"
                                        >
                                            Editar
                                        </Button>
                                        <Button
                                            type="button"
                                            size="sm"
                                            variant="destructive"
                                            @click="remove(p)"
                                        >
                                            Eliminar
                                        </Button>
                                    </div>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
                <SimplePager
                    v-if="pagination"
                    :prev-url="pagination.prev_page_url"
                    :next-url="pagination.next_page_url"
                />
                <InputError :message="deleteError" class="mt-3 px-6 pb-4" />
            </section>
        </main>
    </AppLayout>
</template>
