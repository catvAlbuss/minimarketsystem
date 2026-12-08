<script setup lang="ts">
import { Head, router, useForm } from '@inertiajs/vue3';
import axios from 'axios';
import {
    Barcode,
    PackageOpen,
    PackagePlus,
    Pencil,
    Plus,
    ScanLine,
    SearchX,
    Trash2,
    TrendingDown,
    TrendingUp,
    X,
} from 'lucide-vue-next';
import {
    computed,
    nextTick,
    onBeforeUnmount,
    onMounted,
    reactive,
    ref,
    watch,
} from 'vue';
import CategoryController from '@/actions/App/Http/Controllers/CategoryController';
import ProductsController from '@/actions/App/Http/Controllers/ProductsController';
import CameraScanner from '@/components/CameraScanner.vue';
import BusyBar from '@/components/catalog/BusyBar.vue';
import EmptyBlock from '@/components/catalog/EmptyBlock.vue';
import ExpiryBadge from '@/components/catalog/ExpiryBadge.vue';
import FieldBlock from '@/components/catalog/FieldBlock.vue';
import {
    afterSheetClose,
    fieldClass,
    labelClass,
    touchButton,
} from '@/components/catalog/fields';
import FormSheet from '@/components/catalog/FormSheet.vue';
import ImageField from '@/components/catalog/ImageField.vue';
import ImageThumb from '@/components/catalog/ImageThumb.vue';
import LoadFailed from '@/components/catalog/LoadFailed.vue';
import MoneyField from '@/components/catalog/MoneyField.vue';
import SameProductHint, {
    type SimilarProduct,
} from '@/components/catalog/SameProductHint.vue';
import SearchField from '@/components/catalog/SearchField.vue';
import StateBadge from '@/components/catalog/StateBadge.vue';
import StockBadge from '@/components/catalog/StockBadge.vue';
import { useCan } from '@/components/catalog/useCan';
import { useVisitLoading } from '@/components/catalog/useVisitLoading';
import RoutePlate from '@/components/hyper/RoutePlate.vue';
import InputError from '@/components/InputError.vue';
import SimplePager from '@/components/SimplePager.vue';
import { Button } from '@/components/ui/button';
import { useAlerts } from '@/composables/useAlerts';
import { useBarcodeScanner } from '@/composables/useBarcodeScanner';
import AppLayout from '@/layouts/AppLayout.vue';
import { formatMoney } from '@/lib/format';
import { stockBreakdown } from '@/lib/packs';
import { routeInk } from '@/lib/routeColors';
import { index as productsIndex } from '@/routes/products';
import { type BreadcrumbItem } from '@/types';

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Productos', href: productsIndex().url },
];

type Category = { id: number; name: string };

type TaxAffectation = '10' | '20' | '30';
type UnitCode = 'NIU' | 'KGM' | 'LTR' | 'ZZ';

type Products = {
    id: number;
    id_categories: number | null;
    code: string;
    name: string;
    description: string | null;
    unit_price: number | string;
    higher_price: number | string | null;
    stock: number;
    expiration_date: string | null;
    promotion_discount: number;
    state: 'active' | 'inactive';
    image: string | null;
    cost_price?: number | string | null;
    tax_affectation?: TaxAffectation | null;
    unit_code?: UnitCode | null;
    icbper?: boolean | number | null;
    is_alcoholic?: boolean | null;
    category?: Category | null;
    low_stock_at?: number;
    barcodes?: {
        barcode: string;
        units_per_pack: number;
        label?: string | null;
        price?: number | string | null;
    }[];
};

/** Stock como se cuenta en el almacén: «7 Six pack + 4 u.» (docs/04 §11). */
const packStock = (product: Products): string | null =>
    stockBreakdown(
        Number(product.stock),
        (product.barcodes ?? [])
            .filter((code) => Number(code.units_per_pack) > 1)
            .map((code) => ({
                name: code.label || `Pack x${code.units_per_pack}`,
                units: Number(code.units_per_pack),
            })),
    );

type PaginatedProducts = {
    data: Products[];
    prev_page_url: string | null;
    next_page_url: string | null;
    from?: number | null;
    to?: number | null;
    total?: number | null;
};

type props = {
    products: Products[] | PaginatedProducts;
    categories: Category[];
    // El stock que se ve y se edita es el de esta sucursal (catálogo compartido, ADR-010).
    branches: { id: number; name: string }[];
    stock_branch_id: number | null;
    canCreateCategories?: boolean;
    filters?: {
        search?: string;
        branch_id?: number | null;
        category_id?: number | null;
        state?: string | null;
        without_cost?: boolean;
    };
};

const props = defineProps<props>();
const can = useCan();
const alerts = useAlerts();
const { loading, failed, retry } = useVisitLoading();

const products = computed<Products[]>(() =>
    Array.isArray(props.products)
        ? props.products
        : (props.products?.data ?? []),
);
// Las categorías creadas desde la ficha se ven al instante, antes de recargar la página.
const addedCategories = ref<Category[]>([]);
const categories = computed(() => [
    ...props.categories,
    ...addedCategories.value.filter(
        (added) => !props.categories.some((c) => c.id === added.id),
    ),
]);
const pagination = computed(() =>
    Array.isArray(props.products) ? null : props.products,
);
const stockBranchName = computed(
    () =>
        props.branches.find((b) => b.id === props.stock_branch_id)?.name ?? '',
);
const branchInk = computed(() =>
    props.stock_branch_id && props.branches.length > 1
        ? routeInk(
              props.stock_branch_id,
              props.branches.map((b) => b.id),
          )
        : 'var(--brand)',
);

// ── Filtros (se resuelven en el servidor) ─────────────────────────────────
const filters = reactive({
    search: props.filters?.search ?? '',
    category_id: props.filters?.category_id ?? ('' as number | ''),
    state: props.filters?.state ?? '',
    /** Solo los que no tienen costo: sin él la ganancia sale incompleta. */
    without_cost: Boolean(props.filters?.without_cost),
});
const hasFilters = computed(
    () =>
        filters.search !== '' ||
        filters.category_id !== '' ||
        filters.state !== '' ||
        filters.without_cost,
);

const visitList = (branchId: number | string | null = props.stock_branch_id) =>
    router.get(
        ProductsController.index.url(),
        {
            search: filters.search || undefined,
            category_id: filters.category_id || undefined,
            state: filters.state || undefined,
            without_cost: filters.without_cost ? 1 : undefined,
            branch_id: branchId || undefined,
        },
        { preserveState: true, preserveScroll: true, replace: true },
    );

let searchTimer: ReturnType<typeof setTimeout> | undefined;
watch(
    () => filters.search,
    () => {
        clearTimeout(searchTimer);
        searchTimer = setTimeout(() => visitList(), 300);
    },
);
watch(
    () => [filters.category_id, filters.state, filters.without_cost],
    () => visitList(),
);

const clearFilters = () => {
    filters.search = '';
    filters.category_id = '';
    filters.state = '';
    filters.without_cost = false;
};

const selectStockBranch = (event: Event) =>
    visitList((event.target as HTMLSelectElement).value);

// ── Atajos de teclado: "/" busca, "N" agrega ─────────────────────────────
const searchField = ref<InstanceType<typeof SearchField> | null>(null);
const onShortcut = (event: KeyboardEvent) => {
    const target = event.target as HTMLElement | null;
    if (
        event.ctrlKey ||
        event.metaKey ||
        event.altKey ||
        sheetOpen.value ||
        document.body.classList.contains('swal2-shown') ||
        target?.closest('input, textarea, select, [contenteditable="true"]')
    ) {
        return;
    }
    if (event.key === '/') {
        event.preventDefault();
        searchField.value?.focus();
    } else if (event.key.toLowerCase() === 'n' && can('create products')) {
        event.preventDefault();
        openCreate();
    }
};
onMounted(() => {
    window.addEventListener('keydown', onShortcut);
    // Llega desde «Llegó mercadería» con un código que no existe: abre el alta con ese código.
    const pending = new URLSearchParams(window.location.search).get('scan');
    if (pending && /^[0-9A-Za-z-]{4,64}$/.test(pending)) {
        const url = new URL(window.location.href);
        url.searchParams.delete('scan');
        window.history.replaceState(window.history.state, '', url);
        void onScan(pending);
    }
});
onBeforeUnmount(() => window.removeEventListener('keydown', onShortcut));

// ── Ficha del producto ────────────────────────────────────────────────────
const sheetOpen = ref(false);
const editingId = ref<number | null>(null);
const currentImage = ref<string | null>(null);

const form = useForm({
    id_categories: props.categories?.[0]?.id ?? ('' as number | ''),
    code: '',
    name: '',
    description: '',
    unit_price: 0 as number | string,
    higher_price: 0 as number | string,
    stock: 0,
    expiration_date: '',
    promotion_discount: 0,
    state: 'active' as 'active' | 'inactive',
    image: null as File | null,
    // Costo (para la ganancia) y datos de la facturación electrónica (catálogos 07 y 03 de SUNAT).
    cost_price: null as number | string | null,
    tax_affectation: '10' as TaxAffectation,
    unit_code: 'NIU' as UnitCode,
    icbper: false,
    is_alcoholic: false,
    // Desde cuántas unidades avisar que queda poco (Compras, Tablero y caja).
    low_stock_at: 5 as number | '',
    // Sabores y empaques que se cobran igual: otro sabor, el pack (x6, x12) o el código del proveedor.
    barcodes: [] as {
        barcode: string;
        units_per_pack: number;
        label: string;
        // Precio del paquete (six pack, caja); vacío = unidades × precio unitario.
        price: number | string;
    }[],
    branch_id: props.stock_branch_id,
    // Saldo visto al abrir la ficha: el servidor no sobrescribe uno que cambió mientras tanto.
    expected_stock: null as number | null,
});

const deleteForm = useForm({});
const isEditing = computed(() => editingId.value !== null);
const editingProduct = computed(
    () => products.value.find((p) => p.id === editingId.value) ?? null,
);
const errors = computed(
    () => form.errors as Record<string, string | undefined>,
);
const barcodeErrors = computed(() =>
    Object.entries(errors.value)
        .filter(([key, message]) => key.startsWith('barcodes') && message)
        .map(([, message]) => message as string),
);

const resetForm = (): void => {
    editingId.value = null;
    form.reset();
    form.clearErrors();
    form.id_categories = props.categories?.[0]?.id ?? '';
    form.branch_id = props.stock_branch_id;
    form.image = null;
    currentImage.value = null;
    codeOwner.value = null;
    suggestionSource.value = null;
    newCode.value = null;
    newCategoryOpen.value = false;
};

const openCreate = (): void => {
    resetForm();
    sheetOpen.value = true;
};

/** Lotes recibidos del producto con lo que costó cada uno (null mientras carga). */
type PurchaseLot = {
    date: string;
    provider: string | null;
    units: number;
    presentation: string | null;
    unit_cost: number;
    total: number;
};
const purchases = ref<PurchaseLot[] | null>(null);
const loadPurchases = async (productId: number): Promise<void> => {
    purchases.value = null;
    try {
        const { data } = await axios.get<{ data: PurchaseLot[] }>(
            ProductsController.purchases.url(productId),
        );
        if (editingId.value === productId) {
            purchases.value = data.data;
        }
    } catch {
        purchases.value = [];
    }
};
const formatShortDate = (value: string): string =>
    new Date(value).toLocaleDateString('es-PE', {
        day: '2-digit',
        month: 'short',
        year: '2-digit',
    });

const startEdit = (products: Products): void => {
    editingId.value = products.id;
    if (can('view buys')) {
        void loadPurchases(products.id);
    }
    codeOwner.value = null;
    suggestionSource.value = null;
    newCode.value = null;
    newCategoryOpen.value = false;
    form.clearErrors();
    form.id_categories =
        products.id_categories ?? props.categories?.[0]?.id ?? '';
    form.code = products.code;
    form.name = products.name;
    form.description = products.description ?? '';
    form.unit_price = products.unit_price;
    form.higher_price = products.higher_price ?? 0;
    form.stock = products.stock;
    form.expected_stock = products.stock;
    form.expiration_date = products.expiration_date?.slice(0, 10) ?? '';
    form.promotion_discount = products.promotion_discount;
    form.state = products.state;
    form.image = null;
    form.cost_price = products.cost_price ?? null;
    form.tax_affectation = products.tax_affectation ?? '10';
    form.unit_code = products.unit_code ?? 'NIU';
    form.icbper = Boolean(products.icbper);
    form.is_alcoholic = Boolean(products.is_alcoholic);
    form.branch_id = props.stock_branch_id;
    form.low_stock_at = products.low_stock_at ?? 5;
    form.barcodes = (products.barcodes ?? []).map((b) => ({
        barcode: b.barcode,
        units_per_pack: b.units_per_pack,
        label: b.label ?? '',
        price: b.price ?? '',
    }));
    currentImage.value = products.image ?? null;
    sheetOpen.value = true;
};

const submit = (): void => {
    const wasEditing = isEditing.value;
    const options = {
        preserveScroll: true,
        forceFormData: true,
        onSuccess: () => {
            sheetOpen.value = false;
            resetForm();
            alerts.toast(
                wasEditing ? 'Producto actualizado' : 'Producto creado',
            );
        },
    };
    if (isEditing.value && editingId.value !== null) {
        // Laravel requires _method spoofing for PUT with multipart/form-data
        form.transform((data) => ({ ...data, _method: 'PUT' })).post(
            ProductsController.update.url(editingId.value),
            options,
        );
        return;
    }
    form.transform((data) => data).post(
        ProductsController.store.url(),
        options,
    );
};

const remove = async (products: Products): Promise<void> => {
    const confirmed = await alerts.confirm(
        `¿Eliminar «${products.name}»?`,
        'Deja de verse en el catálogo y en caja. Las ventas y compras pasadas lo siguen mostrando.',
        { danger: true, confirmText: 'Sí, eliminar' },
    );
    if (!confirmed) {
        return;
    }

    deleteForm.delete(ProductsController.destroy.url(products.id), {
        preserveScroll: true,
        onSuccess: () => {
            if (editingId.value === products.id) {
                sheetOpen.value = false;
                resetForm();
            }
            alerts.toast('Producto eliminado');
        },
        onError: (errs) =>
            alerts.error(
                'No se pudo eliminar',
                (errs as Record<string, string>).delete ??
                    'Inténtalo de nuevo en un momento.',
            ),
    });
};

const removeEditing = async (): Promise<void> => {
    const current = editingProduct.value;
    if (!current) {
        return;
    }
    sheetOpen.value = false;
    await afterSheetClose();
    await remove(current);
};

// ── Precio final y ganancia en vivo ──────────────────────────────────────
const finalPriceOf = (price: number | string, discount: number | string) => {
    const pct = Math.min(Math.max(Number(discount) || 0, 0), 100);

    return Math.round((Number(price) || 0) * (1 - pct / 100) * 100) / 100;
};
const hasCost = (value: unknown) =>
    value !== null && value !== undefined && value !== '';

// ── Escaneo: un código registrado abre su ficha; uno nuevo abre el alta con el código puesto ──
type BarcodeLookup = {
    code: string;
    valid: boolean;
    product: { id: number; code: string; name: string } | null;
    suggestion: {
        name: string;
        brand: string | null;
        source: 'openfoodfacts' | 'hyper';
    } | null;
    similar: SimilarProduct[];
};

const lookupBarcode = async (code: string): Promise<BarcodeLookup | null> => {
    try {
        const { data } = await axios.get<BarcodeLookup>(
            ProductsController.barcode.url({ query: { code } }),
        );

        return data;
    } catch {
        return null;
    }
};

const focusField = (id: string) =>
    nextTick(() => document.getElementById(id)?.focus());

// Producto que se abrirá cuando llegue en la lista (puede no estar en esta página).
const pendingEditId = ref<number | null>(null);
watch(products, (rows) => {
    if (pendingEditId.value === null) {
        return;
    }
    const row = rows.find((p) => p.id === pendingEditId.value);
    pendingEditId.value = null;
    if (row && can('edit products')) {
        startEdit(row);
    }
});

const openExisting = (product: { id: number; code: string }): void => {
    const row = products.value.find((p) => p.id === product.id);
    if (row) {
        if (can('edit products')) {
            startEdit(row);
        }

        return;
    }
    pendingEditId.value = product.id;
    filters.search = product.code;
};

const suggestionSource = ref<string | null>(null);
// Código nuevo recién consultado: arriba del alta se pregunta «¿Es otro sabor de…?».
const newCode = ref<{
    code: string;
    suggestedName: string | null;
    similar: SimilarProduct[];
} | null>(null);
const showSameProductHint = computed(
    () =>
        !isEditing.value &&
        newCode.value !== null &&
        newCode.value.code === form.code.trim().toUpperCase(),
);

const rememberNewCode = (lookup: BarcodeLookup): void => {
    newCode.value = lookup.valid
        ? {
              code: lookup.code,
              suggestedName: lookup.suggestion?.name ?? null,
              similar: lookup.similar ?? [],
          }
        : null;
};

const onSameProduct = (product: SimilarProduct, label: string | null): void => {
    sheetOpen.value = false;
    alerts.toast(
        `Listo: ${label ? `«${label}» ` : 'este código '}se cobra como «${product.name}».`,
    );
    router.reload({ only: ['products'] });
};

/** «Otro tamaño»: se copian los datos del parecido; solo cambia el nombre y el precio. */
const copyFrom = (product: SimilarProduct): void => {
    form.name = product.name;
    form.unit_price = product.unit_price;
    form.id_categories = product.id_categories ?? form.id_categories;
    form.cost_price = product.cost_price ?? null;
    form.tax_affectation = product.tax_affectation ?? '10';
    form.unit_code = product.unit_code ?? 'NIU';
    newCode.value = null;
    suggestionSource.value = `Copiado de «${product.name}»: cambia el tamaño en el nombre y el precio.`;
    nextTick(() => {
        const name = document.getElementById('name') as HTMLInputElement | null;
        name?.focus();
        name?.select();
    });
};
const codeOwner = ref<{ id: number; code: string; name: string } | null>(null);
const checkingCode = ref(false);

const applySuggestion = (lookup: BarcodeLookup): void => {
    suggestionSource.value = null;
    if (lookup.suggestion && form.name.trim() === '') {
        form.name = lookup.suggestion.name;
        suggestionSource.value =
            lookup.suggestion.source === 'hyper'
                ? 'Nombre que usan otros minimarkets con este código. Revísalo.'
                : 'Nombre sugerido por Open Food Facts. Revísalo.';
    }
};

/** Al escribir o escanear el código en el alta: avisa si ya existe y sugiere el nombre. */
const checkCode = async (): Promise<void> => {
    const code = form.code.trim();
    codeOwner.value = null;
    if (isEditing.value || code.length < 3 || checkingCode.value) {
        return;
    }
    checkingCode.value = true;
    const lookup = await lookupBarcode(code);
    checkingCode.value = false;
    if (!lookup || form.code.trim() !== code) {
        return;
    }
    if (lookup.product) {
        codeOwner.value = lookup.product;

        return;
    }
    rememberNewCode(lookup);
    applySuggestion(lookup);
    focusField(form.name.trim() === '' ? 'name' : 'unit_price');
};

/** Un código escaneado dentro de la ficha va a «Sabores y empaques» (si no es de otro producto). */
const addScannedBarcode = async (code: string): Promise<void> => {
    const normalized = code.trim().toUpperCase();
    if (
        normalized === form.code.trim().toUpperCase() ||
        form.barcodes.some((b) => b.barcode.trim().toUpperCase() === normalized)
    ) {
        alerts.toast('Ese código ya está en esta ficha.', 'info');

        return;
    }
    const lookup = await lookupBarcode(normalized);
    if (lookup?.product && lookup.product.id !== editingId.value) {
        alerts.toast(`Ese código es de «${lookup.product.name}».`, 'warning');

        return;
    }
    const empty = form.barcodes.findIndex((b) => b.barcode.trim() === '');
    const index = empty >= 0 ? empty : form.barcodes.length;
    if (empty < 0) {
        form.barcodes.push({
            barcode: '',
            units_per_pack: 1,
            label: '',
            price: '',
        });
    }
    form.barcodes[index].barcode = normalized;
    nextTick(() => document.getElementById(`extra-label-${index}`)?.focus());
};

/** Enter en un código de «Sabores y empaques»: avisa si es de otro producto y pasa al nombre corto. */
const checkExtraCode = async (index: number): Promise<void> => {
    const row = form.barcodes[index];
    const code = row?.barcode.trim().toUpperCase();
    if (!code) {
        return;
    }
    const lookup = await lookupBarcode(code);
    if (lookup?.product && lookup.product.id !== editingId.value) {
        alerts.toast(`Ese código es de «${lookup.product.name}».`, 'warning');

        return;
    }
    nextTick(() => document.getElementById(`extra-label-${index}`)?.focus());
};

const onScan = async (code: string): Promise<void> => {
    if (sheetOpen.value) {
        // Alta sin código: es el código principal. Si ya tiene, es otro sabor o empaque de esta ficha.
        if (!isEditing.value && form.code.trim() === '') {
            form.code = code;
            await checkCode();
        } else {
            await addScannedBarcode(code);
        }

        return;
    }

    const lookup = await lookupBarcode(code);
    if (!lookup) {
        // Sin permiso para el alta o sin conexión: al menos se busca en la lista.
        filters.search = code;

        return;
    }
    if (lookup.product) {
        openExisting(lookup.product);

        return;
    }
    if (!lookup.valid) {
        alerts.toast(
            `El código ${lookup.code} no es válido. Escanéalo otra vez.`,
            'warning',
        );

        return;
    }
    if (!can('create products')) {
        alerts.toast(`${lookup.code} no está registrado.`, 'info');

        return;
    }
    openCreate();
    form.code = lookup.code;
    rememberNewCode(lookup);
    applySuggestion(lookup);
    focusField(form.name.trim() === '' ? 'name' : 'unit_price');
};

useBarcodeScanner((code) => void onScan(code));

// ── Nueva categoría sin salir de la ficha ─────────────────────────────────
const newCategoryOpen = ref(false);
const newCategoryName = ref('');
const newCategoryError = ref<string | null>(null);
const savingCategory = ref(false);

const openNewCategory = (): void => {
    newCategoryOpen.value = true;
    newCategoryName.value = '';
    newCategoryError.value = null;
    focusField('new-category');
};

const saveCategory = async (): Promise<void> => {
    const name = newCategoryName.value.trim();
    if (name === '' || savingCategory.value) {
        newCategoryError.value = name === '' ? 'Escribe el nombre.' : null;

        return;
    }
    savingCategory.value = true;
    newCategoryError.value = null;
    try {
        const { data } = await axios.post<Category>(
            CategoryController.quickStore.url(),
            { name },
        );
        addedCategories.value.push(data);
        form.id_categories = data.id;
        newCategoryOpen.value = false;
        alerts.toast(`Categoría «${data.name}» creada.`);
    } catch (error) {
        newCategoryError.value =
            (axios.isAxiosError(error) &&
                (error.response?.data?.errors?.name?.[0] ??
                    error.response?.data?.message)) ||
            'No se pudo crear la categoría. Intenta otra vez.';
    } finally {
        savingCategory.value = false;
    }
};

const formFinalPrice = computed(() =>
    finalPriceOf(form.unit_price, form.promotion_discount),
);
const formMargin = computed(() =>
    hasCost(form.cost_price)
        ? Math.round((formFinalPrice.value - Number(form.cost_price)) * 100) /
          100
        : null,
);
const formMarginPct = computed(() =>
    formMargin.value !== null && formFinalPrice.value > 0
        ? Math.round((formMargin.value / formFinalPrice.value) * 100)
        : null,
);

const rowMargin = (p: Products) =>
    hasCost(p.cost_price)
        ? finalPriceOf(p.unit_price, p.promotion_discount) -
          Number(p.cost_price)
        : null;

const categoryName = (p: Products) =>
    p.category?.name ??
    categories.value.find((c) => c.id === p.id_categories)?.name ??
    'Sin categoría';

const TAX_OPTIONS: { value: TaxAffectation; label: string }[] = [
    { value: '10', label: 'Gravado con IGV' },
    { value: '20', label: 'Exonerado' },
    { value: '30', label: 'Inafecto' },
];
const UNIT_OPTIONS: { value: UnitCode; label: string }[] = [
    { value: 'NIU', label: 'Unidad' },
    { value: 'KGM', label: 'Kilo' },
    { value: 'LTR', label: 'Litro' },
    { value: 'ZZ', label: 'Servicio' },
];

const addBarcode = (): void => {
    form.barcodes.push({
        barcode: '',
        units_per_pack: 1,
        label: '',
        price: '',
    });
    const index = form.barcodes.length - 1;
    nextTick(() => document.getElementById(`extra-code-${index}`)?.focus());
};

/** «Se vende también por paquete»: six pack por defecto; el dueño cambia nombre, unidades y precio. */
const addPack = (): void => {
    form.barcodes.push({
        barcode: '',
        units_per_pack: 6,
        label: 'Six pack',
        price: '',
    });
    const index = form.barcodes.length - 1;
    nextTick(() => {
        const name = document.getElementById(
            `pack-name-${index}`,
        ) as HTMLInputElement | null;
        name?.focus();
        name?.select();
    });
};

/** Precio que cobra la caja si el paquete no tiene el suyo: unidades × precio unitario. */
const packFallbackPrice = (units: number): string =>
    formatMoney((Number(units) || 0) * formFinalPrice.value);

/**
 * «¿Cómo lo vendes?»: la unidad y cada paquete con su precio, lo que cuesta y lo que se gana. El costo
 * del paquete es el costo por unidad × lo que trae (docs/04 §15).
 */
const saleOptions = computed(() => {
    const unitCost = hasCost(form.cost_price) ? Number(form.cost_price) : null;
    const option = (name: string, units: number, price: number) => {
        const cost = unitCost === null ? null : unitCost * units;

        return {
            name,
            units,
            price,
            cost,
            profit: cost === null ? null : price - cost,
        };
    };

    return [
        option('Unidad', 1, formFinalPrice.value),
        ...packRows.value.map(({ row }) => {
            const units = Number(row.units_per_pack) || 0;
            const price =
                row.price === '' || row.price === null
                    ? units * formFinalPrice.value
                    : Number(row.price);

            return option(row.label || `Pack x${units}`, units, price);
        }),
    ];
});

const flavorRows = computed(() =>
    form.barcodes
        .map((row, index) => ({ row, index }))
        .filter(({ row }) => Number(row.units_per_pack) <= 1),
);
const packRows = computed(() =>
    form.barcodes
        .map((row, index) => ({ row, index }))
        .filter(({ row }) => Number(row.units_per_pack) > 1),
);
</script>

<template>
    <Head title="Productos" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <div class="space-y-5">
            <RoutePlate
                as="h1"
                title="Productos"
                :ink="branchInk"
                :subtitle="
                    stockBranchName
                        ? `Precios, costos y stock de ${stockBranchName}.`
                        : 'Precios, costos y stock de tu tienda.'
                "
            >
                <p
                    class="hidden items-center gap-2 text-sm text-muted-foreground lg:flex"
                >
                    <ScanLine aria-hidden="true" class="size-4" />
                    Escanea un código: abre su ficha o lo registra.
                </p>
                <CameraScanner @scan="(code: string) => void onScan(code)" />
                <Button
                    v-if="can('create products')"
                    type="button"
                    :class="touchButton"
                    @click="openCreate"
                >
                    <Plus aria-hidden="true" class="size-5" />
                    Nuevo producto
                    <kbd
                        class="ml-1 hidden rounded border border-brand-foreground/40 px-1.5 text-xs font-semibold sm:inline"
                        >N</kbd
                    >
                </Button>
            </RoutePlate>

            <!-- Filtros -->
            <div
                class="grid gap-3 sm:grid-cols-2 lg:grid-cols-[minmax(0,2fr)_repeat(3,minmax(0,1fr))]"
            >
                <div class="sm:col-span-2 lg:col-span-1">
                    <SearchField
                        ref="searchField"
                        v-model="filters.search"
                        label="Buscar producto por nombre o código"
                        placeholder="Buscar por nombre o código  ( / )"
                        :loading="loading && filters.search !== ''"
                    />
                </div>
                <select
                    v-model="filters.category_id"
                    aria-label="Categoría"
                    :class="fieldClass"
                >
                    <option value="">Todas las categorías</option>
                    <option v-for="c in categories" :key="c.id" :value="c.id">
                        {{ c.name }}
                    </option>
                </select>
                <select
                    v-model="filters.state"
                    aria-label="Estado"
                    :class="fieldClass"
                >
                    <option value="">Activos e inactivos</option>
                    <option value="active">Solo activos</option>
                    <option value="inactive">Solo inactivos</option>
                </select>
                <label
                    class="flex min-h-11 cursor-pointer items-center gap-2 rounded-md border px-3 text-sm font-semibold"
                    :class="
                        filters.without_cost ? 'border-brand bg-brand/5' : ''
                    "
                >
                    <input
                        v-model="filters.without_cost"
                        type="checkbox"
                        class="size-5 accent-brand"
                    />
                    Sin costo
                </label>
                <select
                    v-if="props.branches.length > 1"
                    :value="props.stock_branch_id ?? ''"
                    aria-label="Stock de la sucursal"
                    :class="fieldClass"
                    @change="selectStockBranch"
                >
                    <option
                        v-for="branch in props.branches"
                        :key="branch.id"
                        :value="branch.id"
                    >
                        Stock de {{ branch.name }}
                    </option>
                </select>
            </div>

            <LoadFailed v-if="failed" @retry="retry" />

            <section
                aria-label="Lista de productos"
                class="overflow-hidden rounded-lg border bg-card"
                :aria-busy="loading"
            >
                <BusyBar :active="loading" />

                <EmptyBlock
                    v-if="products.length === 0 && hasFilters"
                    :icon="SearchX"
                    title="Nada coincide"
                    text="Prueba con otra palabra, otro código o quita los filtros."
                >
                    <Button
                        type="button"
                        variant="outline"
                        :class="touchButton"
                        @click="clearFilters"
                    >
                        <X aria-hidden="true" /> Quitar filtros
                    </Button>
                </EmptyBlock>
                <EmptyBlock
                    v-else-if="products.length === 0"
                    :icon="PackageOpen"
                    title="Aún no hay productos"
                    text="Agrega el primero: con su código, precio y stock ya puedes venderlo en caja."
                >
                    <Button
                        v-if="can('create products')"
                        type="button"
                        :class="touchButton"
                        @click="openCreate"
                    >
                        <PackagePlus aria-hidden="true" /> Agregar producto
                    </Button>
                </EmptyBlock>

                <template v-else>
                    <!-- Escritorio y tablet: tabla densa -->
                    <div
                        class="hidden overflow-x-auto transition-opacity lg:block"
                        :class="loading ? 'opacity-60' : ''"
                    >
                        <table class="w-full text-sm">
                            <thead
                                class="border-b bg-muted/60 text-left text-xs font-semibold text-muted-foreground"
                            >
                                <tr>
                                    <th scope="col" class="px-4 py-3">
                                        Producto
                                    </th>
                                    <th
                                        scope="col"
                                        class="hidden px-4 py-3 xl:table-cell"
                                    >
                                        Categoría
                                    </th>
                                    <th
                                        scope="col"
                                        class="px-4 py-3 text-right"
                                    >
                                        Precio
                                    </th>
                                    <th
                                        scope="col"
                                        class="px-4 py-3 text-right"
                                    >
                                        Costo
                                    </th>
                                    <th
                                        scope="col"
                                        class="px-4 py-3 text-right"
                                    >
                                        Ganancia
                                    </th>
                                    <th scope="col" class="px-4 py-3">Stock</th>
                                    <th scope="col" class="px-4 py-3">Vence</th>
                                    <th scope="col" class="px-4 py-3">
                                        Estado
                                    </th>
                                    <th scope="col" class="px-4 py-3">
                                        <span class="sr-only">Acciones</span>
                                    </th>
                                </tr>
                            </thead>
                            <tbody class="divide-y">
                                <tr
                                    v-for="p in products"
                                    :key="p.id"
                                    class="transition-colors hover:bg-accent/50"
                                >
                                    <td class="px-4 py-2.5">
                                        <div class="flex items-center gap-3">
                                            <ImageThumb
                                                :src="p.image"
                                                :alt="p.name"
                                                :category="p.category?.name"
                                                size="sm"
                                            />
                                            <div class="min-w-0">
                                                <p
                                                    class="truncate font-semibold text-foreground"
                                                >
                                                    {{ p.name }}
                                                </p>
                                                <p
                                                    class="text-xs text-muted-foreground tabular-nums"
                                                >
                                                    {{ p.code }}
                                                    <span
                                                        v-if="
                                                            p.barcodes?.length
                                                        "
                                                    >
                                                        ·
                                                        {{ p.barcodes.length }}
                                                        {{
                                                            p.barcodes
                                                                .length === 1
                                                                ? 'sabor o empaque'
                                                                : 'sabores o empaques'
                                                        }}</span
                                                    >
                                                </p>
                                            </div>
                                        </div>
                                    </td>
                                    <td
                                        class="hidden px-4 py-2.5 text-muted-foreground xl:table-cell"
                                    >
                                        {{ categoryName(p) }}
                                    </td>
                                    <td
                                        class="px-4 py-2.5 text-right whitespace-nowrap tabular-nums"
                                    >
                                        <span class="font-semibold">{{
                                            formatMoney(
                                                finalPriceOf(
                                                    p.unit_price,
                                                    p.promotion_discount,
                                                ),
                                            )
                                        }}</span>
                                        <span
                                            v-if="
                                                Number(p.promotion_discount) > 0
                                            "
                                            class="block text-xs text-muted-foreground"
                                        >
                                            <s>{{
                                                formatMoney(p.unit_price)
                                            }}</s>
                                            −{{ p.promotion_discount }} %
                                        </span>
                                    </td>
                                    <td
                                        class="px-4 py-2.5 text-right whitespace-nowrap text-muted-foreground tabular-nums"
                                    >
                                        {{
                                            hasCost(p.cost_price)
                                                ? formatMoney(p.cost_price)
                                                : 'Sin costo'
                                        }}
                                    </td>
                                    <td
                                        class="px-4 py-2.5 text-right whitespace-nowrap tabular-nums"
                                    >
                                        <span
                                            v-if="rowMargin(p) !== null"
                                            class="inline-flex items-center gap-1 font-semibold"
                                            :class="
                                                (rowMargin(p) ?? 0) >= 0
                                                    ? 'text-success'
                                                    : 'text-destructive'
                                            "
                                        >
                                            <TrendingUp
                                                v-if="(rowMargin(p) ?? 0) >= 0"
                                                aria-hidden="true"
                                                class="size-4"
                                            />
                                            <TrendingDown
                                                v-else
                                                aria-hidden="true"
                                                class="size-4"
                                            />
                                            {{ formatMoney(rowMargin(p)) }}
                                        </span>
                                        <span
                                            v-else
                                            class="text-muted-foreground"
                                            >—</span
                                        >
                                    </td>
                                    <td class="px-4 py-2.5">
                                        <StockBadge
                                            :stock="p.stock"
                                            :low-at="p.low_stock_at"
                                        />
                                        <span
                                            v-if="packStock(p)"
                                            class="mt-1 block text-xs text-muted-foreground"
                                            >{{ packStock(p) }}</span
                                        >
                                    </td>
                                    <td class="px-4 py-2.5">
                                        <ExpiryBadge
                                            :date="p.expiration_date"
                                        />
                                    </td>
                                    <td class="px-4 py-2.5">
                                        <StateBadge
                                            :tone="
                                                p.state === 'active'
                                                    ? 'ok'
                                                    : 'muted'
                                            "
                                            :label="
                                                p.state === 'active'
                                                    ? 'Activo'
                                                    : 'Inactivo'
                                            "
                                        />
                                    </td>
                                    <td class="px-4 py-2.5">
                                        <div
                                            class="flex items-center justify-end gap-1"
                                        >
                                            <Button
                                                v-if="can('edit products')"
                                                type="button"
                                                variant="outline"
                                                class="h-11"
                                                @click="startEdit(p)"
                                            >
                                                <Pencil aria-hidden="true" />
                                                Editar
                                            </Button>
                                            <Button
                                                v-if="can('delete products')"
                                                type="button"
                                                variant="ghost"
                                                class="size-11 text-destructive hover:bg-destructive/10 hover:text-destructive"
                                                :aria-label="`Eliminar ${p.name}`"
                                                :title="`Eliminar ${p.name}`"
                                                :disabled="
                                                    deleteForm.processing
                                                "
                                                @click="remove(p)"
                                            >
                                                <Trash2 aria-hidden="true" />
                                            </Button>
                                        </div>
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>

                    <!-- Celular: filas con lo esencial; tocar abre la ficha -->
                    <ul
                        class="divide-y transition-opacity lg:hidden"
                        :class="loading ? 'opacity-60' : ''"
                    >
                        <li v-for="p in products" :key="p.id">
                            <component
                                :is="can('edit products') ? 'button' : 'div'"
                                :type="
                                    can('edit products') ? 'button' : undefined
                                "
                                class="flex w-full items-center gap-3 px-4 py-3 text-left"
                                :class="
                                    can('edit products')
                                        ? 'active:bg-accent'
                                        : ''
                                "
                                @click="can('edit products') && startEdit(p)"
                            >
                                <ImageThumb :src="p.image" :alt="p.name" />
                                <span class="min-w-0 flex-1">
                                    <span
                                        class="block truncate font-semibold text-foreground"
                                        >{{ p.name }}</span
                                    >
                                    <span
                                        class="mt-1 flex flex-wrap items-center gap-2 text-sm"
                                    >
                                        <StockBadge
                                            :stock="p.stock"
                                            :low-at="p.low_stock_at"
                                        />
                                        <span
                                            v-if="packStock(p)"
                                            class="text-xs text-muted-foreground"
                                            >{{ packStock(p) }}</span
                                        >
                                        <ExpiryBadge
                                            v-if="p.expiration_date"
                                            :date="p.expiration_date"
                                        />
                                        <StateBadge
                                            v-if="p.state !== 'active'"
                                            label="Inactivo"
                                        />
                                    </span>
                                </span>
                                <span
                                    class="shrink-0 text-right text-base font-bold tabular-nums"
                                >
                                    {{
                                        formatMoney(
                                            finalPriceOf(
                                                p.unit_price,
                                                p.promotion_discount,
                                            ),
                                        )
                                    }}
                                </span>
                            </component>
                        </li>
                    </ul>
                </template>

                <SimplePager
                    v-if="pagination"
                    class="border-t"
                    :prev-url="pagination.prev_page_url"
                    :next-url="pagination.next_page_url"
                    :from="pagination.from"
                    :to="pagination.to"
                    :total="pagination.total"
                    noun="productos"
                />
            </section>
        </div>

        <!-- Ficha del producto en panel lateral -->
        <FormSheet
            v-model:open="sheetOpen"
            wide
            :title="isEditing ? 'Editar producto' : 'Nuevo producto'"
            :description="
                isEditing
                    ? `${form.name || 'Producto'} · los cambios se ven al instante en caja.`
                    : 'Con nombre, código, precio y stock ya se puede vender.'
            "
        >
            <form
                id="product-form"
                class="space-y-8"
                novalidate
                @submit.prevent="submit"
            >
                <SameProductHint
                    v-if="showSameProductHint && newCode"
                    :code="newCode.code"
                    :suggested-name="newCode.suggestedName"
                    :similar="newCode.similar"
                    @attached="onSameProduct"
                    @copy="copyFrom"
                />

                <!-- Lo básico -->
                <fieldset class="grid gap-4 sm:grid-cols-2">
                    <legend class="plate-title mb-3 text-lg">Lo básico</legend>
                    <FieldBlock
                        label="Nombre"
                        for="name"
                        :error="form.errors.name"
                        class="sm:col-span-2"
                    >
                        <input
                            id="name"
                            v-model="form.name"
                            type="text"
                            required
                            placeholder="Ej.: Yogurt natural 1 L"
                            :aria-invalid="!!form.errors.name || undefined"
                            :class="fieldClass"
                        />
                        <p
                            v-if="suggestionSource"
                            class="mt-2 text-sm text-muted-foreground"
                        >
                            {{ suggestionSource }}
                        </p>
                    </FieldBlock>
                    <FieldBlock
                        label="Código"
                        for="code"
                        hint="Escanea el código de barras aquí o escribe uno propio."
                        :error="form.errors.code"
                    >
                        <div class="relative">
                            <Barcode
                                aria-hidden="true"
                                class="pointer-events-none absolute top-1/2 left-3 size-5 -translate-y-1/2 text-muted-foreground"
                            />
                            <input
                                id="code"
                                v-model="form.code"
                                type="text"
                                required
                                autocomplete="off"
                                placeholder="7750182006088"
                                aria-describedby="code-hint"
                                :aria-invalid="!!form.errors.code || undefined"
                                :class="[fieldClass, 'pl-10 tabular-nums']"
                                data-scan-target
                                @keydown.enter.prevent="checkCode"
                                @change="checkCode"
                            />
                        </div>
                        <div
                            v-if="codeOwner"
                            role="alert"
                            class="mt-2 flex flex-wrap items-center gap-2 rounded-md bg-destructive/10 px-3 py-2 text-sm font-semibold text-destructive"
                        >
                            Este código ya es de «{{ codeOwner.name }}».
                            <button
                                v-if="can('edit products')"
                                type="button"
                                class="underline underline-offset-2"
                                @click="openExisting(codeOwner)"
                            >
                                Abrir su ficha
                            </button>
                        </div>
                        <p
                            v-else-if="checkingCode"
                            class="mt-2 text-sm text-muted-foreground"
                            aria-live="polite"
                        >
                            Buscando el código…
                        </p>
                    </FieldBlock>
                    <FieldBlock
                        label="Categoría"
                        for="id_categories"
                        optional
                        :error="form.errors.id_categories"
                    >
                        <div v-if="!newCategoryOpen" class="flex gap-2">
                            <select
                                id="id_categories"
                                v-model="form.id_categories"
                                :aria-invalid="
                                    !!form.errors.id_categories || undefined
                                "
                                :class="[fieldClass, 'min-w-0 flex-1']"
                            >
                                <option value="">
                                    General (sin categoría)
                                </option>
                                <option
                                    v-for="c in categories"
                                    :key="c.id"
                                    :value="c.id"
                                >
                                    {{ c.name }}
                                </option>
                            </select>
                            <Button
                                v-if="canCreateCategories"
                                type="button"
                                variant="outline"
                                class="h-auto shrink-0"
                                @click="openNewCategory"
                            >
                                <Plus aria-hidden="true" class="size-4" />
                                Nueva
                            </Button>
                        </div>
                        <div v-else class="space-y-2">
                            <div class="flex gap-2">
                                <input
                                    id="new-category"
                                    v-model="newCategoryName"
                                    type="text"
                                    maxlength="255"
                                    autocomplete="off"
                                    placeholder="Ej.: Lácteos"
                                    aria-label="Nombre de la nueva categoría"
                                    :aria-invalid="
                                        !!newCategoryError || undefined
                                    "
                                    :class="[fieldClass, 'min-w-0 flex-1']"
                                    @keydown.enter.prevent="saveCategory"
                                    @keydown.esc.prevent.stop="
                                        newCategoryOpen = false
                                    "
                                />
                                <Button
                                    type="button"
                                    class="h-auto shrink-0"
                                    :disabled="savingCategory"
                                    @click="saveCategory"
                                >
                                    {{ savingCategory ? 'Creando…' : 'Crear' }}
                                </Button>
                                <Button
                                    type="button"
                                    variant="ghost"
                                    class="h-auto shrink-0"
                                    aria-label="Cancelar nueva categoría"
                                    @click="newCategoryOpen = false"
                                >
                                    <X aria-hidden="true" class="size-4" />
                                </Button>
                            </div>
                            <InputError
                                :message="newCategoryError ?? undefined"
                            />
                        </div>
                    </FieldBlock>
                    <FieldBlock
                        label="Descripción"
                        for="description"
                        optional
                        hint="Se muestra en la tienda online."
                        :error="form.errors.description"
                        class="sm:col-span-2"
                    >
                        <textarea
                            id="description"
                            v-model="form.description"
                            rows="2"
                            maxlength="255"
                            placeholder="Ej.: Yogurt natural sin azúcar, botella de 1 litro."
                            aria-describedby="description-hint"
                            :aria-invalid="
                                !!form.errors.description || undefined
                            "
                            :class="[fieldClass, 'h-auto py-2.5']"
                        />
                    </FieldBlock>
                </fieldset>

                <!-- Precio y ganancia -->
                <fieldset class="grid gap-4 sm:grid-cols-2">
                    <legend class="plate-title mb-3 text-lg">
                        Precio y ganancia
                    </legend>
                    <FieldBlock
                        label="Precio de venta (lo que cobras)"
                        for="unit_price"
                        hint="Por unidad, con IGV incluido, como lo paga el cliente."
                        :error="form.errors.unit_price"
                    >
                        <MoneyField
                            id="unit_price"
                            v-model="form.unit_price"
                            required
                            describedby="unit_price-hint"
                            :invalid="!!form.errors.unit_price"
                        />
                    </FieldBlock>
                    <FieldBlock
                        label="Costo (lo que te costó)"
                        for="cost_price"
                        optional
                        hint="Por unidad. Se calcula solo al registrar «Llegó mercadería»: el promedio de lo que pagaste."
                        :error="errors.cost_price"
                    >
                        <MoneyField
                            id="cost_price"
                            v-model="form.cost_price"
                            placeholder="Sin costo"
                            describedby="cost_price-hint"
                            :invalid="!!errors.cost_price"
                        />
                    </FieldBlock>
                    <FieldBlock
                        label="Descuento"
                        for="promotion_discount"
                        hint="Se aplica igual en caja y online."
                        :error="form.errors.promotion_discount"
                    >
                        <div class="relative">
                            <input
                                id="promotion_discount"
                                v-model.number="form.promotion_discount"
                                type="number"
                                inputmode="numeric"
                                min="0"
                                max="100"
                                aria-describedby="promotion_discount-hint"
                                :aria-invalid="
                                    !!form.errors.promotion_discount ||
                                    undefined
                                "
                                :class="[
                                    fieldClass,
                                    'pr-9 text-right tabular-nums',
                                ]"
                            />
                            <span
                                aria-hidden="true"
                                class="pointer-events-none absolute inset-y-0 right-3 grid place-items-center text-sm font-semibold text-muted-foreground"
                                >%</span
                            >
                        </div>
                    </FieldBlock>

                    <!-- Resultado en vivo: precio final − costo -->
                    <div
                        class="grid gap-3 rounded-md bg-muted px-4 py-3 sm:col-span-2 sm:grid-cols-2"
                        aria-live="polite"
                    >
                        <div>
                            <p class="text-sm text-muted-foreground">
                                Precio final al cliente
                            </p>
                            <p class="figure-poster mt-1 text-3xl">
                                {{ formatMoney(formFinalPrice) }}
                            </p>
                        </div>
                        <div>
                            <p class="text-sm text-muted-foreground">
                                Ganancia por unidad
                            </p>
                            <p
                                v-if="formMargin !== null"
                                class="figure-poster mt-1 flex items-center gap-2 text-3xl"
                                :class="
                                    formMargin > 0
                                        ? 'text-success'
                                        : formMargin < 0
                                          ? 'text-destructive'
                                          : 'text-foreground'
                                "
                            >
                                <TrendingUp
                                    v-if="formMargin > 0"
                                    aria-hidden="true"
                                    class="size-6"
                                />
                                <TrendingDown
                                    v-else-if="formMargin < 0"
                                    aria-hidden="true"
                                    class="size-6"
                                />
                                {{ formatMoney(formMargin) }}
                            </p>
                            <p class="mt-1 text-sm font-semibold">
                                <template v-if="formMargin === null">
                                    <span
                                        class="font-normal text-muted-foreground"
                                        >Escribe el costo para ver cuánto
                                        ganas.</span
                                    >
                                </template>
                                <template v-else-if="formMargin > 0">
                                    Ganas {{ formMarginPct }} % del precio.
                                </template>
                                <template v-else-if="formMargin < 0">
                                    Pierdes en cada venta: sube el precio o baja
                                    el descuento.
                                </template>
                                <template v-else>No ganas ni pierdes.</template>
                            </p>
                        </div>
                    </div>
                    <!-- Lo que costó cada lote (docs/04 §14) -->
                    <div
                        v-if="editingId && can('view buys')"
                        class="space-y-2 sm:col-span-2"
                    >
                        <p :class="labelClass">Lo que te costó cada lote</p>
                        <p
                            v-if="purchases === null"
                            class="text-sm text-muted-foreground"
                        >
                            Cargando…
                        </p>
                        <p
                            v-else-if="purchases.length === 0"
                            class="text-sm text-muted-foreground"
                        >
                            Aún no hay ingresos con costo. Regístralos en
                            Compras → «Llegó mercadería».
                        </p>
                        <ul v-else class="divide-y rounded-md border text-sm">
                            <li
                                v-for="(lot, index) in purchases"
                                :key="index"
                                class="flex flex-wrap items-center gap-x-3 gap-y-1 px-3 py-2"
                            >
                                <span class="w-24 text-muted-foreground">{{
                                    formatShortDate(lot.date)
                                }}</span>
                                <span class="min-w-0 flex-1 tabular-nums"
                                    >{{ lot.presentation ?? `${lot.units} u.` }}
                                    <span
                                        v-if="lot.provider"
                                        class="text-muted-foreground"
                                        >· {{ lot.provider }}</span
                                    ></span
                                >
                                <span class="font-semibold tabular-nums"
                                    >{{ formatMoney(lot.unit_cost) }} c/u</span
                                >
                            </li>
                        </ul>
                    </div>
                </fieldset>

                <!-- Stock -->
                <fieldset class="grid gap-4 sm:grid-cols-2">
                    <legend class="plate-title mb-3 text-lg">
                        Stock<template v-if="stockBranchName">
                            en {{ stockBranchName }}</template
                        >
                    </legend>
                    <FieldBlock
                        :label="
                            stockBranchName
                                ? `Stock en ${stockBranchName}`
                                : 'Stock'
                        "
                        for="stock"
                        hint="Unidades que hay ahora en la tienda."
                        :error="form.errors.stock || errors.expected_stock"
                    >
                        <input
                            id="stock"
                            v-model.number="form.stock"
                            type="number"
                            inputmode="numeric"
                            min="0"
                            required
                            aria-describedby="stock-hint"
                            :aria-invalid="!!form.errors.stock || undefined"
                            :class="[fieldClass, 'text-right tabular-nums']"
                        />
                    </FieldBlock>
                    <FieldBlock
                        label="Avísame cuando queden"
                        for="low_stock_at"
                        hint="Unidades o menos. Aparece en «Para reponer» de Compras y en el Tablero."
                        :error="errors.low_stock_at"
                    >
                        <input
                            id="low_stock_at"
                            v-model.number="form.low_stock_at"
                            type="number"
                            inputmode="numeric"
                            min="0"
                            aria-describedby="low_stock_at-hint"
                            :aria-invalid="!!errors.low_stock_at || undefined"
                            :class="[fieldClass, 'text-right tabular-nums']"
                        />
                    </FieldBlock>
                    <FieldBlock
                        label="Fecha de vencimiento"
                        for="expiration_date"
                        optional
                        :error="form.errors.expiration_date"
                    >
                        <input
                            id="expiration_date"
                            v-model="form.expiration_date"
                            type="date"
                            :aria-invalid="
                                !!form.errors.expiration_date || undefined
                            "
                            :class="fieldClass"
                        />
                    </FieldBlock>
                </fieldset>

                <!-- Sabores que se cobran igual (docs/04 §10) -->
                <fieldset class="space-y-3">
                    <legend class="plate-title mb-1 text-lg">
                        Sabores que se cobran igual
                    </legend>
                    <p class="text-sm text-muted-foreground">
                        Otro sabor o color con el mismo precio y el mismo stock:
                        escanéalo aquí.
                    </p>
                    <div
                        v-for="{ row, index } in flavorRows"
                        :key="index"
                        class="grid grid-cols-[minmax(0,1fr)_auto] items-end gap-2 sm:grid-cols-[minmax(0,1.2fr)_minmax(0,1fr)_auto]"
                    >
                        <label class="col-span-2 grid gap-1.5 sm:col-span-1">
                            <span :class="labelClass">Código</span>
                            <input
                                :id="`extra-code-${index}`"
                                v-model="row.barcode"
                                type="text"
                                inputmode="numeric"
                                autocomplete="off"
                                placeholder="Escanea aquí"
                                data-scan-target
                                :aria-invalid="
                                    !!errors[`barcodes.${index}.barcode`] ||
                                    undefined
                                "
                                :class="[fieldClass, 'tabular-nums']"
                                @keydown.enter.prevent="checkExtraCode(index)"
                            />
                        </label>
                        <label class="grid gap-1.5">
                            <span :class="labelClass">Sabor</span>
                            <input
                                :id="`extra-label-${index}`"
                                v-model="row.label"
                                type="text"
                                maxlength="40"
                                autocomplete="off"
                                placeholder="Ej.: Fresa"
                                :class="fieldClass"
                                @keydown.enter.prevent
                            />
                        </label>
                        <Button
                            type="button"
                            variant="ghost"
                            class="size-11 shrink-0 text-destructive hover:bg-destructive/10 hover:text-destructive"
                            :aria-label="`Quitar ${row.label || `código ${index + 1}`}`"
                            @click="form.barcodes.splice(index, 1)"
                        >
                            <X aria-hidden="true" />
                        </Button>
                    </div>
                    <Button
                        v-if="form.barcodes.length < 30"
                        type="button"
                        variant="outline"
                        :class="touchButton"
                        @click="addBarcode"
                    >
                        <ScanLine aria-hidden="true" /> Escanea otro sabor
                    </Button>
                </fieldset>

                <!-- Paquetes: six pack, caja, paquete x20 (docs/04 §11) -->
                <fieldset class="space-y-3">
                    <legend class="plate-title mb-1 text-lg">
                        ¿Cómo lo vendes?
                    </legend>
                    <p class="text-sm text-muted-foreground">
                        Por unidad siempre. Si también lo vendes en six pack,
                        caja o paquete, agrégalo abajo con su precio. El stock
                        se lleva en unidades: un six pack descuenta 6.
                    </p>
                    <div
                        v-if="packRows.length"
                        class="overflow-x-auto rounded-lg border"
                    >
                        <table class="w-full text-sm">
                            <thead
                                class="bg-muted/60 text-left text-xs font-semibold text-muted-foreground"
                            >
                                <tr>
                                    <th scope="col" class="px-3 py-2">
                                        Se vende como
                                    </th>
                                    <th
                                        scope="col"
                                        class="px-3 py-2 text-right"
                                    >
                                        Trae
                                    </th>
                                    <th
                                        scope="col"
                                        class="px-3 py-2 text-right"
                                    >
                                        Cobras
                                    </th>
                                    <th
                                        scope="col"
                                        class="px-3 py-2 text-right"
                                    >
                                        Te cuesta
                                    </th>
                                    <th
                                        scope="col"
                                        class="px-3 py-2 text-right"
                                    >
                                        Ganas
                                    </th>
                                </tr>
                            </thead>
                            <tbody class="divide-y tabular-nums">
                                <tr
                                    v-for="(option, optionIndex) in saleOptions"
                                    :key="optionIndex"
                                >
                                    <th
                                        scope="row"
                                        class="px-3 py-2 text-left font-semibold"
                                    >
                                        {{ option.name }}
                                    </th>
                                    <td class="px-3 py-2 text-right">
                                        {{ option.units }}
                                    </td>
                                    <td class="px-3 py-2 text-right">
                                        {{ formatMoney(option.price) }}
                                    </td>
                                    <td
                                        class="px-3 py-2 text-right text-muted-foreground"
                                    >
                                        {{
                                            option.cost === null
                                                ? '—'
                                                : formatMoney(option.cost)
                                        }}
                                    </td>
                                    <td
                                        class="px-3 py-2 text-right font-semibold"
                                        :class="
                                            option.profit !== null &&
                                            option.profit <= 0
                                                ? 'text-destructive'
                                                : ''
                                        "
                                    >
                                        {{
                                            option.profit === null
                                                ? 'Pon el costo'
                                                : formatMoney(option.profit)
                                        }}
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                    <div
                        v-for="{ row, index } in packRows"
                        :key="index"
                        class="grid grid-cols-2 items-end gap-2 rounded-lg border p-3 sm:grid-cols-[minmax(0,1fr)_5rem_7.5rem_minmax(0,1fr)_auto]"
                    >
                        <label class="grid gap-1.5">
                            <span :class="labelClass">Nombre</span>
                            <input
                                :id="`pack-name-${index}`"
                                v-model="row.label"
                                type="text"
                                maxlength="40"
                                autocomplete="off"
                                placeholder="Six pack"
                                :class="fieldClass"
                                @keydown.enter.prevent
                            />
                        </label>
                        <label class="grid gap-1.5">
                            <span :class="labelClass">Trae</span>
                            <input
                                v-model.number="row.units_per_pack"
                                type="number"
                                inputmode="numeric"
                                min="2"
                                :aria-label="`Unidades que trae ${row.label || 'el paquete'}`"
                                :class="[fieldClass, 'text-right tabular-nums']"
                            />
                        </label>
                        <label class="grid gap-1.5">
                            <span :class="labelClass">Precio</span>
                            <input
                                v-model="row.price"
                                type="number"
                                inputmode="decimal"
                                min="0"
                                step="0.10"
                                :placeholder="
                                    packFallbackPrice(row.units_per_pack)
                                "
                                :aria-invalid="
                                    !!errors[`barcodes.${index}.price`] ||
                                    undefined
                                "
                                :class="[fieldClass, 'text-right tabular-nums']"
                            />
                        </label>
                        <label class="grid gap-1.5">
                            <span :class="labelClass"
                                >Código
                                <span class="font-normal text-muted-foreground"
                                    >(si tiene)</span
                                ></span
                            >
                            <input
                                :id="`extra-code-${index}`"
                                v-model="row.barcode"
                                type="text"
                                inputmode="numeric"
                                autocomplete="off"
                                placeholder="Escanea aquí"
                                data-scan-target
                                :aria-invalid="
                                    !!errors[`barcodes.${index}.barcode`] ||
                                    undefined
                                "
                                :class="[fieldClass, 'tabular-nums']"
                                @keydown.enter.prevent="checkExtraCode(index)"
                            />
                        </label>
                        <Button
                            type="button"
                            variant="ghost"
                            class="size-11 shrink-0 text-destructive hover:bg-destructive/10 hover:text-destructive"
                            :aria-label="`Quitar ${row.label || 'paquete'}`"
                            @click="form.barcodes.splice(index, 1)"
                        >
                            <X aria-hidden="true" />
                        </Button>
                        <p
                            v-if="row.price === '' || row.price === null"
                            class="col-span-full text-sm text-muted-foreground"
                        >
                            Sin precio, la caja cobra
                            {{ row.units_per_pack }} ×
                            {{ formatMoney(formFinalPrice) }} =
                            {{ packFallbackPrice(row.units_per_pack) }}.
                        </p>
                    </div>
                    <InputError
                        v-for="message in barcodeErrors"
                        :key="message"
                        :message="message"
                    />
                    <Button
                        v-if="form.barcodes.length < 30"
                        type="button"
                        variant="outline"
                        :class="touchButton"
                        @click="addPack"
                    >
                        <Plus aria-hidden="true" /> Agregar paquete
                    </Button>
                </fieldset>

                <!-- Facturación -->
                <fieldset class="grid gap-4 sm:grid-cols-2">
                    <legend class="plate-title mb-3 text-lg">
                        Boleta, factura y alcohol
                    </legend>
                    <FieldBlock
                        label="Impuesto (IGV)"
                        for="tax_affectation"
                        hint="Casi todo es «Gravado con IGV»."
                        :error="errors.tax_affectation"
                    >
                        <select
                            id="tax_affectation"
                            v-model="form.tax_affectation"
                            aria-describedby="tax_affectation-hint"
                            :class="fieldClass"
                        >
                            <option
                                v-for="option in TAX_OPTIONS"
                                :key="option.value"
                                :value="option.value"
                            >
                                {{ option.label }}
                            </option>
                        </select>
                    </FieldBlock>
                    <FieldBlock
                        label="Se vende por"
                        for="unit_code"
                        :error="errors.unit_code"
                    >
                        <select
                            id="unit_code"
                            v-model="form.unit_code"
                            :class="fieldClass"
                        >
                            <option
                                v-for="option in UNIT_OPTIONS"
                                :key="option.value"
                                :value="option.value"
                            >
                                {{ option.label }}
                            </option>
                        </select>
                    </FieldBlock>
                    <label
                        class="flex min-h-11 cursor-pointer items-start gap-3 rounded-md border px-3 py-3 sm:col-span-2"
                    >
                        <input
                            v-model="form.icbper"
                            type="checkbox"
                            class="mt-0.5 size-5 shrink-0 accent-brand"
                        />
                        <span>
                            <span class="block text-sm font-semibold"
                                >Es bolsa plástica (impuesto ICBPER)</span
                            >
                            <span class="block text-sm text-muted-foreground"
                                >El impuesto a la bolsa se suma en la
                                boleta.</span
                            >
                        </span>
                    </label>
                    <InputError :message="errors.icbper" />
                    <label
                        class="flex min-h-11 cursor-pointer items-start gap-3 rounded-md border px-3 py-3 sm:col-span-2"
                    >
                        <input
                            v-model="form.is_alcoholic"
                            type="checkbox"
                            class="mt-0.5 size-5 shrink-0 accent-brand"
                        />
                        <span>
                            <span class="block text-sm font-semibold"
                                >Es bebida alcohólica (+18)</span
                            >
                            <span class="block text-sm text-muted-foreground"
                                >En la tienda online se pide confirmar la
                                mayoría de edad, y se respetan el horario y la
                                ley seca de Configuración → Venta de
                                alcohol.</span
                            >
                        </span>
                    </label>
                    <InputError :message="errors.is_alcoholic" />
                </fieldset>

                <!-- Imagen y estado -->
                <fieldset class="grid gap-4">
                    <legend class="plate-title mb-3 text-lg">
                        Imagen y estado
                    </legend>
                    <FieldBlock
                        label="Imagen del producto"
                        for="image"
                        optional
                        :error="errors.image"
                    >
                        <ImageField
                            id="image"
                            v-model="form.image"
                            :current="currentImage"
                            :editing="isEditing"
                        />
                    </FieldBlock>
                    <div class="grid gap-1.5">
                        <span id="state-label" :class="labelClass">Estado</span>
                        <div
                            role="radiogroup"
                            aria-labelledby="state-label"
                            class="inline-grid w-full grid-cols-2 gap-1 rounded-md bg-muted p-1 sm:w-80"
                        >
                            <label
                                v-for="option in [
                                    { value: 'active', label: 'Activo' },
                                    { value: 'inactive', label: 'Inactivo' },
                                ]"
                                :key="option.value"
                                class="flex h-11 cursor-pointer items-center justify-center rounded text-sm font-semibold transition-colors has-[:checked]:bg-card has-[:checked]:shadow-sm has-[:focus-visible]:outline-2 has-[:focus-visible]:outline-ring"
                            >
                                <input
                                    v-model="form.state"
                                    type="radio"
                                    name="state"
                                    :value="option.value"
                                    class="sr-only"
                                />
                                {{ option.label }}
                            </label>
                        </div>
                        <p class="text-sm text-muted-foreground">
                            Un producto inactivo no se vende en caja ni online.
                        </p>
                        <InputError :message="form.errors.state" />
                    </div>
                </fieldset>
            </form>

            <template #footer>
                <Button
                    v-if="editingProduct && can('delete products')"
                    type="button"
                    variant="ghost"
                    class="mr-auto h-11 text-destructive hover:bg-destructive/10 hover:text-destructive"
                    :disabled="deleteForm.processing || form.processing"
                    @click="removeEditing"
                >
                    <Trash2 aria-hidden="true" /> Eliminar
                </Button>
                <Button
                    type="button"
                    variant="outline"
                    :class="touchButton"
                    @click="sheetOpen = false"
                >
                    Cancelar
                </Button>
                <Button
                    type="submit"
                    form="product-form"
                    :class="touchButton"
                    :disabled="form.processing || deleteForm.processing"
                >
                    <span
                        v-if="form.processing"
                        aria-hidden="true"
                        class="size-4 animate-spin rounded-full border-2 border-current border-t-transparent"
                    />
                    {{ isEditing ? 'Guardar cambios' : 'Crear producto' }}
                </Button>
            </template>
        </FormSheet>
    </AppLayout>
</template>
