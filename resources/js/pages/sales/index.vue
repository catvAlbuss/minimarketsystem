<script setup lang="ts">
import { Head, router } from '@inertiajs/vue3';
import axios from 'axios';
import {
    CircleCheck,
    PackageSearch,
    RotateCw,
    ScanBarcode,
    Store,
    TriangleAlert,
    X,
} from 'lucide-vue-next';
import {
    computed,
    nextTick,
    onBeforeUnmount,
    onMounted,
    ref,
    watch,
} from 'vue';
import SaleController from '@/actions/App/Http/Controllers/SaleController';
import CameraScanner from '@/components/CameraScanner.vue';
import BranchChip from '@/components/hyper/BranchChip.vue';
import RoutePlate from '@/components/hyper/RoutePlate.vue';
import PosCheckoutDialog from '@/components/pos/PosCheckoutDialog.vue';
import PosKey from '@/components/pos/PosKey.vue';
import PosPresentationPicker from '@/components/pos/PosPresentationPicker.vue';
import PosProductTile from '@/components/pos/PosProductTile.vue';
import PosSaleDone from '@/components/pos/PosSaleDone.vue';
import PosTicket from '@/components/pos/PosTicket.vue';
import PosTicketDrawer from '@/components/pos/PosTicketDrawer.vue';
import {
    lineKey,
    toneText,
    type PosCartItem,
    type PosCustomer,
    type PosPresentation,
    type PosProduct,
} from '@/components/pos/types';
import { Skeleton } from '@/components/ui/skeleton';
import { useAlerts } from '@/composables/useAlerts';
import { useBarcodeScanner } from '@/composables/useBarcodeScanner';
import AppLayout from '@/layouts/AppLayout.vue';
import { routeInk } from '@/lib/routeColors';
import { type BreadcrumbItem } from '@/types';

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Vender', href: SaleController.index.url() },
];

const props = defineProps<{
    products: PosProduct[];
    categories: { id: number; name: string }[];
    branches: { id: number; name: string }[];
    current_branch_id: number | null;
    customers: PosCustomer[];
    // Hay más coincidencias que las mostradas: se llega a ellas buscando o escaneando.
    products_has_more: boolean;
    filters: { search: string; category_id: number | null };
    show_igv: boolean;
}>();

const alerts = useAlerts();

// --- Sede ---
const activeBranchId = ref(props.current_branch_id);
const branchIds = computed(() => props.branches.map((b) => b.id));
const inkOf = (id: number) => routeInk(id, branchIds.value);
const activeBranch = computed(
    () => props.branches.find((b) => b.id === activeBranchId.value) ?? null,
);
const activeInk = computed(() =>
    activeBranch.value ? inkOf(activeBranch.value.id) : 'var(--brand)',
);
const hasBranch = computed(
    () => props.branches.length > 0 && activeBranchId.value !== null,
);

// --- Catálogo ---
// La búsqueda, la sucursal y la categoría se filtran en el servidor (SaleController@index): la caja
// recibe a lo sumo una página de productos, sin importar el tamaño del catálogo.
const searchQuery = ref(props.filters.search);
const activeCategoryId = ref<number | null>(props.filters.category_id);
const searchInput = ref<HTMLInputElement | null>(null);

/** "search": se escribe (la grilla se atenúa); "swap": cambia sede o categoría (esqueleto); "error". */
const catalogState = ref<'idle' | 'search' | 'swap' | 'error'>('idle');

const loadCatalog = (kind: 'search' | 'swap' = 'search') => {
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
            onStart: () => (catalogState.value = kind),
            onSuccess: () => (catalogState.value = 'idle'),
            onCancel: () => (catalogState.value = 'idle'),
            onHttpException: () => {
                catalogState.value = 'error';

                return false;
            },
            onNetworkError: () => {
                catalogState.value = 'error';

                return false;
            },
        },
    );
};

// Escribir busca tras una pausa; Enter cancela esa búsqueda pendiente para que no pise a la suya.
let pendingSearch: ReturnType<typeof setTimeout> | undefined;
const cancelPendingSearch = () => clearTimeout(pendingSearch);
watch(searchQuery, () => {
    cancelPendingSearch();
    pendingSearch = setTimeout(() => loadCatalog('search'), 250);
});

const selectCategory = (id: number | null) => {
    activeCategoryId.value = id;
    loadCatalog('swap');
};

const selectBranch = async (id: number) => {
    if (id === activeBranchId.value) return;
    // El stock es de cada sucursal: el ticket de otra sucursal no aplica.
    if (
        cart.value.length > 0 &&
        !(await alerts.confirm(
            '¿Cambiar de sede?',
            'El ticket actual se vacía: el stock es de cada sede.',
            { confirmText: 'Cambiar y vaciar' },
        ))
    ) {
        return;
    }
    activeBranchId.value = id;
    activeCategoryId.value = null;
    cart.value = [];
    loadCatalog('swap');
};

// --- Ticket ---
const cart = ref<PosCartItem[]>([]);
const lastAddedId = ref<string | null>(null);
const lastAddedTick = ref(0);
/** Unidades de cada producto en el ticket (un six pack son 6): lo que muestran las tarjetas. */
const inCart = computed(() => {
    const units = new Map<number, number>();
    for (const item of cart.value) {
        units.set(
            item.id,
            (units.get(item.id) ?? 0) +
                item.cart_quantity * (item.presentation?.units ?? 1),
        );
    }

    return units;
});

// Precios con IGV incluido (norma peruana): el IGV se desglosa, no se suma encima.
const IGV_RATE = 0.18;
const grandTotal = computed(() =>
    cart.value.reduce((sum, item) => sum + item.cart_total, 0),
);
const taxableBase = computed(
    () => Math.round((grandTotal.value / (1 + IGV_RATE)) * 100) / 100,
);
const igvAmount = computed(() => grandTotal.value - taxableBase.value);

/** Último aviso del escáner: se lee junto al buscador (y lo anuncia el lector de pantalla). */
const scanStatus = ref<{ tone: 'ok' | 'warn'; text: string } | null>(null);

const warn = (text: string) => {
    scanStatus.value = { tone: 'warn', text };
    void alerts.toast(text, 'warning');
};

/** Unidades del producto que ya ocupan las otras líneas del ticket (unidad, six pack, caja). */
const unitsInOtherLines = (productId: number, key: string): number =>
    cart.value
        .filter((item) => item.id === productId && item.line_key !== key)
        .reduce(
            (sum, item) =>
                sum + item.cart_quantity * (item.presentation?.units ?? 1),
            0,
        );

/** Cuántas de esta línea caben con el stock que dejan las demás (stock en unidades). */
const maxFor = (
    product: PosProduct,
    presentation: PosPresentation | null,
    key: string,
): number =>
    Math.floor(
        (product.stock - unitsInOtherLines(product.id, key)) /
            (presentation?.units ?? 1),
    );

const refreshMaxima = () => {
    for (const item of cart.value) {
        item.max_quantity = maxFor(item, item.presentation, item.line_key);
    }
};

/**
 * Suma al ticket (1 al tocar; el multiplicador al escanear). Con presentación, es un paquete (six pack,
 * caja) a su precio; sin ella, unidades sueltas. El servidor vuelve a calcular todo al cobrar.
 */
const addToCart = (
    product: PosProduct,
    quantity = 1,
    presentation: PosPresentation | null = null,
): boolean => {
    if (product.stock <= 0) {
        warn(`«${product.name}» está agotado en esta sede.`);

        return false;
    }
    const key = lineKey(product.id, presentation);
    const index = cart.value.findIndex((i) => i.line_key === key);
    const existing = index >= 0 ? cart.value[index] : null;
    const total = (existing?.cart_quantity ?? 0) + quantity;
    const max = maxFor(product, presentation, key);
    if (total > max) {
        warn(
            presentation
                ? `No alcanza para ${total} ${presentation.name} de «${product.name}»: quedan ${product.stock - unitsInOtherLines(product.id, key)} unidades.`
                : `Solo hay ${product.stock - unitsInOtherLines(product.id, key)} de «${product.name}» en esta sede.`,
        );

        return false;
    }

    const price = presentation ? presentation.price : product.final_price;
    const line: PosCartItem = {
        ...(existing ?? product),
        line_key: key,
        presentation,
        // Stock y precio más recientes que mandó el servidor.
        stock: product.stock,
        final_price: price,
        unit_final_price: Number(product.final_price),
        max_quantity: max,
        cart_quantity: total,
        cart_total: total * Number(price),
    };
    // Lo último que entra va arriba: se ve sin desplazar la lista.
    if (index >= 0) cart.value.splice(index, 1);
    cart.value.unshift(line);
    refreshMaxima();

    const label = presentation
        ? `${product.name} · ${presentation.name}`
        : product.name;
    lastAddedId.value = key;
    lastAddedTick.value++;
    scanStatus.value = {
        tone: 'ok',
        text: `${quantity > 1 ? `${quantity} × ` : ''}${label}`,
    };
    void alerts.toast(quantity > 1 ? `${quantity} × ${label}` : label);

    return true;
};

const setQuantity = (key: string, quantity: number) => {
    const item = cart.value.find((i) => i.line_key === key);
    if (!item) return;
    const qty = Math.min(
        Math.max(1, Math.floor(quantity)),
        maxFor(item, item.presentation, key),
    );
    item.cart_quantity = qty;
    item.cart_total = qty * Number(item.final_price);
    refreshMaxima();
};

const removeFromCart = (key: string) => {
    cart.value = cart.value.filter((i) => i.line_key !== key);
    refreshMaxima();
};

/**
 * «Se cobra como»: pasa una línea de six pack a unidad (o al revés) sin borrarla. La cantidad se
 * conserva (1 six pack → 1 unidad). Si no alcanza el stock, la línea queda como estaba.
 */
const changePresentation = (key: string, presentationId: number | null) => {
    const index = cart.value.findIndex((i) => i.line_key === key);
    if (index < 0) return;
    const item = cart.value[index];
    const presentation =
        presentationId === null
            ? null
            : (item.sale_presentations?.find((p) => p.id === presentationId) ??
              null);
    if ((presentation?.id ?? null) === (item.presentation?.id ?? null)) return;

    const product: PosProduct = { ...item, final_price: item.unit_final_price };
    cart.value.splice(index, 1);
    refreshMaxima();
    if (!addToCart(product, item.cart_quantity, presentation)) {
        cart.value.splice(index, 0, item);
        refreshMaxima();
    }
};

// --- ¿Cómo lo lleva? (producto con paquetes: unidad, six pack, caja) ---
const choosing = ref<PosProduct | null>(null);

const clearCart = async () => {
    if (
        await alerts.confirm(
            '¿Vaciar el ticket?',
            'Se quitan todos los productos.',
            {
                confirmText: 'Vaciar',
                danger: true,
            },
        )
    ) {
        cart.value = [];
        focusSearch();
    }
};

// --- Escáner ---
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
        const scanned = response.data.product as PosProduct;
        const presentation =
            scanned.sale_presentations?.find(
                (p) => p.id === response.data.presentation_id,
            ) ?? null;
        // Código del six pack: un paquete a su precio. Otro código: unidades sueltas.
        addToCart(
            scanned,
            presentation
                ? multiplier
                : multiplier * Number(response.data.units_per_pack ?? 1),
            presentation,
        );

        return true;
    } catch (error: unknown) {
        if (axios.isAxiosError(error) && error.response?.status === 404) {
            scanStatus.value = {
                tone: 'warn',
                text: error.response.data.message,
            };

            return false;
        }
        warn('No se pudo leer el código. Revisa la conexión.');

        return true;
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
        loadCatalog('search'); // no es un código: búsqueda por nombre
    }
};

const showCheckout = ref(false);
const showTicketDrawer = ref(false);

const onScan = (code: string) => {
    if (showCheckout.value) {
        void alerts.toast('Termina el cobro para seguir escaneando', 'info');

        return;
    }
    void scanCode(code);
};

// Lector USB con el foco en cualquier parte de la caja (no hace falta hacer clic en el buscador).
useBarcodeScanner(onScan);

const isFinePointer = () => window.matchMedia('(pointer: fine)').matches;

/** En la PC el cursor vuelve al buscador; en el celular no, para no abrir el teclado solo. */
const focusSearch = () => {
    if (isFinePointer()) {
        void nextTick(() => searchInput.value?.focus());
    }
};

const onTileAdd = (product: PosProduct) => {
    if (product.sale_presentations?.length) {
        choosing.value = product;

        return;
    }
    addToCart(product);
    focusSearch();
};

const onChosen = (presentation: PosPresentation | null) => {
    const product = choosing.value;
    choosing.value = null;
    if (product) {
        addToCart(product, 1, presentation);
    }
    focusSearch();
};

const clearSearch = () => {
    searchQuery.value = '';
    searchInput.value?.focus();
};

// --- Cobro ---
const openCheckout = () => {
    if (cart.value.length === 0) {
        warn('El ticket está vacío: escanea un producto.');

        return;
    }
    showTicketDrawer.value = false;
    showCheckout.value = true;
};

watch(showCheckout, (isOpen) => {
    if (!isOpen) focusSearch();
});

// Venta terminada: imprimir el ticket en la ticketera, enviarlo por correo o seguir vendiendo.
const doneSaleId = ref<number | null>(null);
const doneTotal = ref(0);
const showDone = ref(false);

const onSold = (saleId: number) => {
    doneSaleId.value = saleId;
    doneTotal.value = grandTotal.value;
    showDone.value = true;
    cart.value = [];
    lastAddedId.value = null;
    scanStatus.value = null;
};

const onSaleSettled = () => {
    // La tienda online vende del mismo inventario: tras cada venta (o error de stock) se refresca el
    // stock mostrado en caja, sin recargar la página.
    router.reload({ only: ['products'] });
};

// --- Atajos ---
const onShortcut = (event: KeyboardEvent) => {
    if (showCheckout.value) return;
    if (event.key === 'F2') {
        event.preventDefault();
        searchInput.value?.focus();
        searchInput.value?.select();
    } else if (event.key === 'F9') {
        event.preventDefault();
        openCheckout();
    }
};
onMounted(() => {
    window.addEventListener('keydown', onShortcut);
    // autofocus no actúa al llegar por navegación de Inertia: el cursor espera el primer escaneo.
    focusSearch();
});
onBeforeUnmount(() => {
    window.removeEventListener('keydown', onShortcut);
    cancelPendingSearch();
});

const skeletonTiles = 12;
</script>

<template>
    <Head title="Vender" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <!-- Sin sede: no se puede vender -->
        <div
            v-if="!hasBranch"
            class="mx-auto flex max-w-xl flex-col items-center gap-3 py-20 text-center"
        >
            <span
                class="grid size-16 place-items-center rounded-full bg-muted text-muted-foreground"
            >
                <Store aria-hidden="true" class="size-8" />
            </span>
            <h1 class="plate-title text-3xl">Sin sede asignada</h1>
            <p class="text-base text-muted-foreground">
                Para vender necesitas una sede activa. Pide al administrador que
                te asigne una.
            </p>
        </div>

        <div
            v-else
            class="grid gap-5 lg:grid-cols-[minmax(0,1fr)_24rem] lg:items-start lg:pb-0 xl:grid-cols-[minmax(0,1fr)_27rem]"
        >
            <!-- Catálogo -->
            <section aria-label="Productos" class="min-w-0 space-y-4">
                <RoutePlate title="Vender" as="h1" :ink="activeInk">
                    <p
                        class="hidden items-center gap-3 text-sm text-muted-foreground lg:flex"
                    >
                        <span class="flex items-center gap-1.5"
                            ><PosKey>F2</PosKey> Buscar</span
                        >
                        <span class="flex items-center gap-1.5"
                            ><PosKey>F9</PosKey> Cobrar</span
                        >
                    </p>
                </RoutePlate>

                <!-- Sede (solo si hay varias) -->
                <div
                    v-if="branches.length > 1"
                    role="radiogroup"
                    aria-label="Sede de la venta"
                    class="-mx-1 flex gap-2 overflow-x-auto px-1 pb-1"
                >
                    <button
                        v-for="branch in branches"
                        :key="branch.id"
                        type="button"
                        role="radio"
                        :aria-checked="activeBranchId === branch.id"
                        class="flex min-h-11 shrink-0 items-center rounded-lg border-2 bg-card px-1.5 transition-colors"
                        :class="
                            activeBranchId === branch.id
                                ? ''
                                : 'border-transparent hover:border-border'
                        "
                        :style="
                            activeBranchId === branch.id
                                ? { borderColor: inkOf(branch.id) }
                                : undefined
                        "
                        @click="selectBranch(branch.id)"
                    >
                        <BranchChip
                            :name="branch.name"
                            :ink="inkOf(branch.id)"
                        />
                    </button>
                </div>

                <!-- Buscador / escáner: siempre a mano, también al desplazar -->
                <div
                    class="sticky top-14 z-20 -mx-3 space-y-2 bg-background/95 px-3 py-2 backdrop-blur-sm sm:-mx-6 sm:px-6 lg:-mx-1 lg:px-1"
                >
                    <div class="flex gap-2">
                        <div class="relative min-w-0 flex-1">
                            <ScanBarcode
                                aria-hidden="true"
                                class="pointer-events-none absolute top-1/2 left-4 size-6 -translate-y-1/2 text-muted-foreground"
                            />
                            <input
                                ref="searchInput"
                                v-model="searchQuery"
                                data-scan-target
                                type="search"
                                autofocus
                                autocomplete="off"
                                enterkeyhint="search"
                                aria-label="Escanear o buscar producto"
                                aria-describedby="pos-scan-help"
                                placeholder="Escanea o escribe el producto"
                                class="h-16 w-full rounded-lg border-2 border-input bg-card pr-24 pl-13 text-xl font-medium text-foreground shadow-[0_2px_8px_-4px_color-mix(in_oklch,var(--rail)_25%,transparent)] placeholder:text-muted-foreground focus-visible:border-brand focus-visible:ring-4 focus-visible:ring-brand/20 focus-visible:outline-none [&::-webkit-search-cancel-button]:hidden"
                                @keydown.enter.prevent="searchNow"
                                @keydown.esc="clearSearch"
                            />
                            <div
                                class="absolute inset-y-0 right-2 flex items-center gap-1"
                            >
                                <button
                                    v-if="searchQuery"
                                    type="button"
                                    class="grid size-11 place-items-center rounded-md text-muted-foreground hover:bg-accent hover:text-foreground"
                                    aria-label="Borrar búsqueda"
                                    @click="clearSearch"
                                >
                                    <X aria-hidden="true" class="size-5" />
                                </button>
                                <PosKey
                                    v-else
                                    class="mr-2 hidden lg:inline-flex"
                                    >F2</PosKey
                                >
                            </div>
                        </div>
                        <CameraScanner @scan="onScan" />
                    </div>

                    <div
                        class="flex min-h-6 flex-wrap items-center justify-between gap-x-4 gap-y-1 text-sm"
                    >
                        <p
                            role="status"
                            aria-live="polite"
                            class="flex min-w-0 items-center gap-1.5 font-medium"
                            :class="
                                scanStatus?.tone === 'warn'
                                    ? toneText.warning
                                    : 'text-foreground'
                            "
                        >
                            <template v-if="scanStatus">
                                <TriangleAlert
                                    v-if="scanStatus.tone === 'warn'"
                                    aria-hidden="true"
                                    class="size-4 shrink-0"
                                />
                                <CircleCheck
                                    v-else
                                    aria-hidden="true"
                                    class="size-4 shrink-0"
                                    :class="toneText.success"
                                />
                                <span class="truncate">{{
                                    scanStatus.text
                                }}</span>
                            </template>
                        </p>
                        <p id="pos-scan-help" class="text-muted-foreground">
                            <span class="font-semibold text-foreground">6*</span
                            >código suma 6 unidades
                        </p>
                    </div>
                </div>

                <!-- Categorías -->
                <div
                    role="radiogroup"
                    aria-label="Categoría"
                    class="-mx-1 flex gap-2 overflow-x-auto px-1 pb-1"
                >
                    <button
                        v-for="cat in [
                            { id: null, name: 'Todo' },
                            ...categories,
                        ]"
                        :key="cat.id ?? 'all'"
                        type="button"
                        role="radio"
                        :aria-checked="activeCategoryId === cat.id"
                        class="min-h-11 shrink-0 rounded-full border px-4 text-base font-semibold whitespace-nowrap transition-colors"
                        :class="
                            activeCategoryId === cat.id
                                ? 'border-foreground bg-foreground text-background'
                                : 'border-border bg-card text-foreground hover:border-foreground/40'
                        "
                        @click="selectCategory(cat.id)"
                    >
                        {{ cat.name }}
                    </button>
                </div>

                <!-- Rango de la lista (léxico: la lista dice qué muestra) -->
                <p
                    v-if="catalogState !== 'error' && products.length > 0"
                    class="text-sm text-muted-foreground tabular-nums"
                >
                    {{
                        products_has_more
                            ? `Primeros ${products.length} productos. Escribe o escanea para encontrar el resto.`
                            : `${products.length} ${products.length === 1 ? 'producto' : 'productos'}`
                    }}
                </p>

                <!-- Error -->
                <div
                    v-if="catalogState === 'error'"
                    role="alert"
                    class="flex flex-col items-center gap-3 rounded-lg border border-border bg-card px-6 py-12 text-center"
                >
                    <TriangleAlert
                        aria-hidden="true"
                        class="size-8"
                        :class="toneText.destructive"
                    />
                    <p class="text-lg font-semibold">
                        No se pudo cargar la lista
                    </p>
                    <p class="text-sm text-muted-foreground">
                        Revisa la conexión. El escáner sigue funcionando.
                    </p>
                    <button
                        type="button"
                        class="mt-1 inline-flex min-h-11 items-center gap-2 rounded-md bg-foreground px-5 font-semibold text-background hover:opacity-90"
                        @click="loadCatalog('swap')"
                    >
                        <RotateCw aria-hidden="true" class="size-4" />
                        Reintentar
                    </button>
                </div>

                <!-- Cargando (cambio de sede o categoría) -->
                <div
                    v-else-if="catalogState === 'swap'"
                    class="grid grid-cols-2 gap-3 sm:grid-cols-3 md:grid-cols-4 lg:grid-cols-3 xl:grid-cols-4 2xl:grid-cols-5"
                    aria-busy="true"
                    aria-label="Cargando productos"
                >
                    <div
                        v-for="n in skeletonTiles"
                        :key="n"
                        class="flex min-h-44 flex-col overflow-hidden rounded-lg border border-border bg-card"
                    >
                        <Skeleton class="h-20 rounded-none bg-muted" />
                        <div class="flex flex-1 flex-col gap-2 p-3">
                            <Skeleton class="h-4 w-4/5 bg-muted" />
                            <Skeleton class="h-4 w-1/2 bg-muted" />
                            <Skeleton class="mt-auto h-7 w-2/3 bg-muted" />
                        </div>
                    </div>
                </div>

                <!-- Sin resultados -->
                <div
                    v-else-if="products.length === 0"
                    class="flex flex-col items-center gap-3 rounded-lg border border-dashed border-border px-6 py-14 text-center"
                >
                    <PackageSearch
                        aria-hidden="true"
                        class="size-10 text-muted-foreground"
                    />
                    <p class="text-lg font-semibold">
                        {{
                            searchQuery
                                ? `Nada con «${searchQuery}»`
                                : 'No hay productos en esta categoría'
                        }}
                    </p>
                    <p class="max-w-[42ch] text-sm text-muted-foreground">
                        Prueba con otra palabra, escanea el código o mira todas
                        las categorías.
                    </p>
                    <button
                        v-if="searchQuery || activeCategoryId !== null"
                        type="button"
                        class="mt-1 min-h-11 rounded-md border border-border bg-card px-5 font-semibold hover:bg-accent"
                        @click="
                            searchQuery = '';
                            selectCategory(null);
                        "
                    >
                        Ver todo
                    </button>
                </div>

                <!-- Grilla -->
                <div
                    v-else
                    class="grid grid-cols-2 gap-3 transition-opacity duration-200 sm:grid-cols-3 md:grid-cols-4 lg:grid-cols-3 xl:grid-cols-4 2xl:grid-cols-5"
                    :class="catalogState === 'search' && 'opacity-60'"
                    :aria-busy="catalogState === 'search'"
                >
                    <PosProductTile
                        v-for="product in products"
                        :key="product.id"
                        :product="product"
                        :in-cart="inCart.get(product.id) ?? 0"
                        @add="onTileAdd"
                    />
                </div>
            </section>

            <!-- Ticket en escritorio: fijo a la derecha, con alto propio -->
            <aside
                class="hidden overflow-hidden rounded-lg border border-border shadow-[0_8px_24px_-16px_color-mix(in_oklch,var(--rail)_40%,transparent)] lg:sticky lg:top-[5.25rem] lg:block lg:h-[calc(100svh-7rem)]"
            >
                <PosTicket
                    :items="cart"
                    :total="grandTotal"
                    :taxable-base="taxableBase"
                    :igv="igvAmount"
                    :show-igv="show_igv"
                    :last-added-id="lastAddedId"
                    :last-added-tick="lastAddedTick"
                    @quantity="setQuantity"
                    @presentation="changePresentation"
                    @remove="removeFromCart"
                    @clear="clearCart"
                    @checkout="openCheckout"
                />
            </aside>

            <!-- Ticket en celular y tablet: barra inferior que sube como panel -->
            <PosTicketDrawer
                v-model:open="showTicketDrawer"
                :count="cart.length"
                :total="grandTotal"
                @checkout="openCheckout"
            >
                <PosTicket
                    :items="cart"
                    :total="grandTotal"
                    :taxable-base="taxableBase"
                    :igv="igvAmount"
                    :show-igv="show_igv"
                    :last-added-id="lastAddedId"
                    :last-added-tick="lastAddedTick"
                    @quantity="setQuantity"
                    @presentation="changePresentation"
                    @remove="removeFromCart"
                    @clear="clearCart"
                    @checkout="openCheckout"
                />
            </PosTicketDrawer>
        </div>

        <PosPresentationPicker
            :product="choosing"
            @choose="onChosen"
            @close="choosing = null"
        />
        <PosCheckoutDialog
            v-model:open="showCheckout"
            :items="cart"
            :total="grandTotal"
            :show-igv="show_igv"
            :branch-id="activeBranchId"
            :customers="customers"
            @sold="onSold"
            @settled="onSaleSettled"
        />
        <PosSaleDone
            v-model:open="showDone"
            :sale-id="doneSaleId"
            :total="doneTotal"
            @next="focusSearch"
        />
    </AppLayout>
</template>
