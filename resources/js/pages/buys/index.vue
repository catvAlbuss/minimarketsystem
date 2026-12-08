<script setup lang="ts">
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import {
    ClipboardList,
    PackageCheck,
    Plus,
    ReceiptText,
    Send,
    Trash2,
} from 'lucide-vue-next';
import { computed, reactive, ref } from 'vue';
import BuyController from '@/actions/App/Http/Controllers/BuyController';
import GoodsReceiptController from '@/actions/App/Http/Controllers/GoodsReceiptController';
import BusyBar from '@/components/catalog/BusyBar.vue';
import EmptyBlock from '@/components/catalog/EmptyBlock.vue';
import FieldBlock from '@/components/catalog/FieldBlock.vue';
import {
    PAYMENT_METHODS,
    fieldClass,
    labelClass,
    touchButton,
} from '@/components/catalog/fields';
import FormSheet from '@/components/catalog/FormSheet.vue';
import LoadFailed from '@/components/catalog/LoadFailed.vue';
import MoneyField from '@/components/catalog/MoneyField.vue';
import StateBadge from '@/components/catalog/StateBadge.vue';
import StockBadge from '@/components/catalog/StockBadge.vue';
import { useCan } from '@/components/catalog/useCan';
import { useFlashToast } from '@/components/catalog/useFlashToast';
import { useVisitLoading } from '@/components/catalog/useVisitLoading';
import RoutePlate from '@/components/hyper/RoutePlate.vue';
import InputError from '@/components/InputError.vue';
import SimplePager from '@/components/SimplePager.vue';
import { Button } from '@/components/ui/button';
import { useAlerts } from '@/composables/useAlerts';
import AppLayout from '@/layouts/AppLayout.vue';
import { formatInteger, formatMoney } from '@/lib/format';
import { stockBreakdown } from '@/lib/packs';
import { routeInk } from '@/lib/routeColors';
import buyDetailsRoutes from '@/routes/buy_details';
import buysRoutes from '@/routes/buys';
import { type BreadcrumbItem } from '@/types';
import type {
    Provider,
    StaffMember as User,
    Buy,
    Product,
    PurchasePack,
} from '@/types/buys';

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Compras', href: buysRoutes.index.url() },
];

type Props = {
    // simplePaginate del servidor: la página actual y los enlaces anterior/siguiente.
    buys: {
        data: (Buy & { received_at?: string | null })[];
        prev_page_url: string | null;
        next_page_url: string | null;
        from?: number | null;
        to?: number | null;
    };
    providers: Provider[];
    users: User[];
    low_stock_products?: Product[];
    // Sucursal de la reposición: la orden de compra se registra en ella (ADR-010).
    branches: { id: number; name: string }[];
    stock_branch_id: number | null;
};

const props = defineProps<Props>();
const can = useCan();
const alerts = useAlerts();
const { loading, failed, retry } = useVisitLoading();
useFlashToast();

const buys = computed(() => props.buys?.data ?? []);
const providers = computed(() => props.providers ?? []);
const lowStockProducts = computed(() => props.low_stock_products ?? []);
const outOfStockProducts = computed(() =>
    lowStockProducts.value.filter((product) => Number(product.stock) === 0),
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

const selectStockBranch = (event: Event) => {
    router.get(
        buysRoutes.index.url(),
        { branch_id: (event.target as HTMLSelectElement).value },
        { preserveScroll: true },
    );
};

// ── Registrar una compra (comprobante ya recibido) ───────────────────────
const sheetOpen = ref(false);
const form = useForm({
    id_provider: props.providers?.[0]?.id ?? ('' as number | ''),
    id_users: props.users?.[0]?.id ?? '',
    // Solo cuenta para un usuario global: el resto compra siempre para su sucursal.
    branch_id: props.stock_branch_id,
    voucher_number: '',
    total: 0 as number | string,
    payment_method: 'cash',
    payment_status: 'pending',
    date_time: '',
});

const buyErrors = computed(
    () => form.errors as Record<string, string | undefined>,
);

const openBuySheet = () => {
    form.clearErrors();
    sheetOpen.value = true;
};

const submit = (): void => {
    form.post(BuyController.store.url(), {
        preserveScroll: true,
        onSuccess: () => {
            sheetOpen.value = false;
            form.reset();
            form.id_provider = props.providers?.[0]?.id ?? '';
            form.id_users = props.users?.[0]?.id ?? '';
            form.branch_id = props.stock_branch_id;
            alerts.toast('Compra registrada');
        },
    });
};

// ── Pedido de reposición ──────────────────────────────────────────────────
const targetRestockTo = ref(20);
const selectedProductIds = ref<number[]>([]);
const restockByProduct = reactive<Record<number, number | ''>>({});
// Cómo se pide cada producto: por unidad ('') o por una de sus cajas/paquetes (su id), docs/04 §11.
const packByProduct = reactive<Record<number, number | ''>>({});
// Costo unitario de compra por producto (opcional: sin él se usa el costo actual del producto).
const costByProduct = reactive<Record<number, number | string | null>>({});

const orderForm = useForm<{
    branch_id: number | null;
    id_provider: number | string;
    payment_method: string;
    items: {
        id_products: number;
        quantity: number;
        presentation_id?: number;
        unit_cost?: number;
    }[];
}>({
    branch_id: props.stock_branch_id,
    id_provider: props.providers?.[0]?.id ?? '',
    payment_method: 'cash',
    items: [],
});
const orderErrors = computed(
    () => orderForm.errors as Record<string, string | undefined>,
);
const orderItemErrors = computed(() =>
    Object.entries(orderErrors.value)
        .filter(([key, message]) => key.startsWith('items') && message)
        .map(([, message]) => message as string),
);

/** La caja o el paquete elegido para pedir el producto; null = por unidad. */
const packOf = (product: Product): PurchasePack | null =>
    product.presentations?.find(
        (pack) => pack.id === Number(packByProduct[product.id]),
    ) ?? null;

/** Cajas que alcanzan para llegar al stock objetivo (o unidades, si se pide por unidad). */
const suggestedQuantity = (product: Product): number => {
    const missing = Math.max(
        1,
        Number(targetRestockTo.value) - Number(product.stock || 0),
    );

    return Math.ceil(missing / (packOf(product)?.units ?? 1));
};

const quantityOf = (product: Product): number => {
    const raw = Number(restockByProduct[product.id]);

    return Number.isFinite(raw) && raw >= 1
        ? Math.floor(raw)
        : suggestedQuantity(product);
};

const costOf = (product: Product): number | null => {
    const raw = costByProduct[product.id];
    if (raw === null || raw === undefined || raw === '') {
        return null;
    }
    const value = Number(raw);

    return Number.isFinite(value) && value >= 0 ? value : null;
};

/** Unidades que entran al stock: 3 cajas x24 = 72. */
const unitsOf = (product: Product): number =>
    quantityOf(product) * (packOf(product)?.units ?? 1);

/** Cambia entre unidades y cajas: la cantidad y el costo escritos eran de la otra forma. */
const setPack = (product: Product, event: Event): void => {
    const value = (event.target as HTMLSelectElement).value;
    packByProduct[product.id] = value === '' ? '' : Number(value);
    restockByProduct[product.id] = '';
    costByProduct[product.id] = null;
    ensureSelected(product.id);
};

const subtotalOf = (product: Product): number | null => {
    const cost = costOf(product);

    return cost === null
        ? null
        : Math.round(cost * quantityOf(product) * 100) / 100;
};

/** Cantidad escrita a mano; vacía vuelve a la sugerida. Escribirla marca el producto. */
const setQuantity = (product: Product, event: Event): void => {
    const value = (event.target as HTMLInputElement).value;
    restockByProduct[product.id] = value === '' ? '' : Number(value);
    ensureSelected(product.id);
};

const isSelected = (id: number): boolean =>
    selectedProductIds.value.includes(id);

const toggleSelection = (id: number): void => {
    selectedProductIds.value = isSelected(id)
        ? selectedProductIds.value.filter((value) => value !== id)
        : [...selectedProductIds.value, id];
};

const ensureSelected = (id: number): void => {
    if (!isSelected(id)) {
        selectedProductIds.value = [...selectedProductIds.value, id];
    }
};

const selectAllFromList = (products: Product[]): void => {
    selectedProductIds.value = Array.from(
        new Set([...selectedProductIds.value, ...products.map((p) => p.id)]),
    );
};

const clearSelection = (): void => {
    selectedProductIds.value = [];
};

const allSelected = computed(
    () =>
        lowStockProducts.value.length > 0 &&
        lowStockProducts.value.every((p) => isSelected(p.id)),
);
const toggleAll = () =>
    allSelected.value
        ? clearSelection()
        : selectAllFromList(lowStockProducts.value);

const selectedProducts = computed(() =>
    lowStockProducts.value.filter((product) => isSelected(product.id)),
);
const selectedItemsCount = computed(() => selectedProducts.value.length);
const selectedTotalUnits = computed(() =>
    selectedProducts.value.reduce((sum, product) => sum + unitsOf(product), 0),
);
const selectedKnownTotal = computed(() =>
    selectedProducts.value.reduce(
        (sum, product) => sum + (subtotalOf(product) ?? 0),
        0,
    ),
);
const selectedWithoutCost = computed(
    () => selectedProducts.value.filter((p) => costOf(p) === null).length,
);

const selectedProviderName = computed(
    () =>
        providers.value.find(
            (item) => Number(item.id) === Number(orderForm.id_provider),
        )?.company_name ?? '',
);

const createOrder = async (): Promise<void> => {
    if (!orderForm.id_provider) {
        await alerts.notice(
            'Elige un proveedor',
            'El pedido se envía a un proveedor: elígelo arriba de la lista.',
        );
        return;
    }
    if (selectedProducts.value.length === 0) {
        await alerts.notice(
            'Marca al menos un producto',
            'Toca la casilla de los productos que quieres pedir.',
        );
        return;
    }

    const items = selectedProducts.value.map((product) => {
        const cost = costOf(product);

        const pack = packOf(product);

        return {
            id_products: product.id,
            quantity: quantityOf(product),
            ...(pack === null ? {} : { presentation_id: pack.id }),
            ...(cost === null ? {} : { unit_cost: cost }),
        };
    });
    const totalUnits = selectedTotalUnits.value;

    const estimate =
        selectedWithoutCost.value === items.length
            ? 'El total sale del costo actual de cada producto.'
            : `Total estimado: ${formatMoney(selectedKnownTotal.value)}${
                  selectedWithoutCost.value > 0
                      ? ` más ${selectedWithoutCost.value} producto(s) a su costo actual`
                      : ''
              }.`;

    const confirmed = await alerts.confirm(
        `¿Pedir a ${selectedProviderName.value}?`,
        `${items.length} producto(s), ${formatInteger(totalUnits)} unidades. ${estimate}`,
        { confirmText: 'Sí, crear pedido' },
    );
    if (!confirmed) {
        return;
    }

    orderForm.items = items;
    orderForm.post(buysRoutes.order.url(), {
        preserveScroll: true,
        onSuccess: () => {
            selectedProductIds.value = [];
            Object.keys(restockByProduct).forEach(
                (key) => delete restockByProduct[Number(key)],
            );
            Object.keys(costByProduct).forEach(
                (key) => delete costByProduct[Number(key)],
            );
            Object.keys(packByProduct).forEach(
                (key) => delete packByProduct[Number(key)],
            );
        },
        onError: () =>
            alerts.error(
                'No se pudo crear el pedido',
                'Revisa las cantidades y los costos marcados en rojo.',
            ),
    });
};

// ── Historial ─────────────────────────────────────────────────────────────
const deleteForm = useForm({});

const STATUS: Record<string, { label: string; tone: 'ok' | 'warn' | 'muted' }> =
    {
        delivered: { label: 'Entregado', tone: 'ok' },
        pending: { label: 'Pendiente', tone: 'warn' },
        cancelled: { label: 'Cancelado', tone: 'muted' },
    };

const formatDate = (value?: string | null): string => {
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

const deleteBuy = async (buy: Buy): Promise<void> => {
    const detailsCount = Number(buy.buy_details_count ?? 0);
    const confirmed = await alerts.confirm(
        `¿Eliminar la compra ${buy.voucher_number}?`,
        `De ${buy.provider?.company_name ?? 'proveedor sin nombre'}. ${
            detailsCount > 0
                ? `También se borran sus ${detailsCount} producto(s).`
                : ''
        }`,
        { danger: true, confirmText: 'Sí, eliminar' },
    );
    if (!confirmed) {
        return;
    }

    deleteForm.delete(buysRoutes.destroy.url(buy.id), {
        preserveScroll: true,
        onSuccess: () => alerts.toast('Compra eliminada'),
        onError: (errs) =>
            alerts.error(
                'No se pudo eliminar',
                (errs as Record<string, string>).delete ??
                    'Inténtalo de nuevo en un momento.',
            ),
    });
};
</script>

<template>
    <Head title="Compras" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <div class="space-y-8">
            <RoutePlate
                as="h1"
                title="Compras"
                subtitle="Pide lo que falta y registra lo que llega."
            >
                <Button
                    v-if="can('view buys')"
                    as-child
                    variant="outline"
                    :class="touchButton"
                >
                    <Link :href="buyDetailsRoutes.index.url()">
                        <ClipboardList aria-hidden="true" class="size-5" />
                        Detalle de compras
                    </Link>
                </Button>
                <Button
                    v-if="can('create buys')"
                    type="button"
                    variant="outline"
                    :class="touchButton"
                    @click="openBuySheet"
                >
                    <Plus aria-hidden="true" class="size-5" />
                    Registrar compra
                </Button>
                <!-- Lo de todos los días: escanear lo que llegó y cuánto costó (docs/04 §14). -->
                <Button v-if="can('create buys')" as-child :class="touchButton">
                    <Link :href="GoodsReceiptController.create.url()">
                        <PackageCheck aria-hidden="true" class="size-5" />
                        Llegó mercadería
                    </Link>
                </Button>
            </RoutePlate>

            <LoadFailed v-if="failed" @retry="retry" />

            <!-- Reponer stock -->
            <section aria-label="Por reponer" class="space-y-4">
                <RoutePlate
                    title="Por reponer"
                    :ink="branchInk"
                    :subtitle="
                        lowStockProducts.length === 0
                            ? 'Nada por reponer: todo está por encima de su mínimo.'
                            : `${outOfStockProducts.length} agotados y ${lowStockProducts.length - outOfStockProducts.length} con 5 o menos${stockBranchName ? ` en ${stockBranchName}` : ''}.`
                    "
                >
                    <select
                        v-if="props.branches.length > 1"
                        :value="props.stock_branch_id ?? ''"
                        aria-label="Sucursal que repone"
                        :class="[fieldClass, 'w-auto']"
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
                </RoutePlate>

                <div
                    v-if="lowStockProducts.length > 0"
                    class="overflow-clip rounded-lg border bg-card"
                >
                    <BusyBar :active="loading" />

                    <!-- Datos del pedido -->
                    <div
                        class="grid gap-3 border-b p-4 sm:grid-cols-2 lg:grid-cols-[minmax(0,2fr)_minmax(0,1fr)_minmax(0,1fr)]"
                    >
                        <FieldBlock
                            label="Proveedor"
                            for="order_provider"
                            :error="orderForm.errors.id_provider"
                            class="sm:col-span-2 lg:col-span-1"
                        >
                            <select
                                id="order_provider"
                                v-model="orderForm.id_provider"
                                :aria-invalid="
                                    !!orderForm.errors.id_provider || undefined
                                "
                                :class="fieldClass"
                            >
                                <option value="" disabled>
                                    Elige el proveedor
                                </option>
                                <option
                                    v-for="provider in providers"
                                    :key="provider.id"
                                    :value="provider.id"
                                >
                                    {{ provider.company_name }}
                                </option>
                            </select>
                        </FieldBlock>
                        <FieldBlock label="Pago" for="order_payment">
                            <select
                                id="order_payment"
                                v-model="orderForm.payment_method"
                                :class="fieldClass"
                            >
                                <option
                                    v-for="(label, key) in PAYMENT_METHODS"
                                    :key="key"
                                    :value="key"
                                >
                                    {{ label }}
                                </option>
                            </select>
                        </FieldBlock>
                        <FieldBlock
                            label="Llenar hasta"
                            for="order_target"
                            hint="Unidades que quieres tener."
                        >
                            <input
                                id="order_target"
                                v-model.number="targetRestockTo"
                                type="number"
                                inputmode="numeric"
                                min="1"
                                aria-describedby="order_target-hint"
                                :class="[fieldClass, 'text-right tabular-nums']"
                            />
                        </FieldBlock>
                    </div>

                    <!-- Atajos de selección -->
                    <div
                        class="flex flex-wrap items-center gap-2 border-b px-4 py-2"
                    >
                        <Button
                            v-if="outOfStockProducts.length > 0"
                            type="button"
                            variant="outline"
                            class="h-11"
                            @click="selectAllFromList(outOfStockProducts)"
                        >
                            Marcar agotados ({{ outOfStockProducts.length }})
                        </Button>
                        <Button
                            type="button"
                            variant="ghost"
                            class="h-11"
                            @click="toggleAll"
                        >
                            {{ allSelected ? 'Desmarcar todo' : 'Marcar todo' }}
                        </Button>
                    </div>

                    <!-- Escritorio -->
                    <div
                        class="hidden overflow-x-auto transition-opacity md:block"
                        :class="loading ? 'opacity-60' : ''"
                    >
                        <table class="w-full text-sm">
                            <thead
                                class="border-b bg-muted/60 text-left text-xs font-semibold text-muted-foreground"
                            >
                                <tr>
                                    <th scope="col" class="w-14 px-4 py-3">
                                        <span class="sr-only">Pedir</span>
                                    </th>
                                    <th scope="col" class="px-2 py-3">
                                        Producto
                                    </th>
                                    <th scope="col" class="px-4 py-3">Stock</th>
                                    <th
                                        scope="col"
                                        class="w-44 px-4 py-3 text-right"
                                    >
                                        Cantidad
                                    </th>
                                    <th
                                        scope="col"
                                        class="w-44 px-4 py-3 text-right"
                                    >
                                        Costo (unidad o caja)
                                    </th>
                                    <th
                                        scope="col"
                                        class="w-32 px-4 py-3 text-right"
                                    >
                                        Subtotal
                                    </th>
                                </tr>
                            </thead>
                            <tbody class="divide-y">
                                <tr
                                    v-for="product in lowStockProducts"
                                    :key="product.id"
                                    class="transition-colors"
                                    :class="
                                        isSelected(product.id)
                                            ? 'bg-brand/5'
                                            : 'hover:bg-accent/50'
                                    "
                                >
                                    <td class="px-4 py-1.5">
                                        <label
                                            class="grid size-11 cursor-pointer place-items-center"
                                        >
                                            <input
                                                type="checkbox"
                                                class="size-5 accent-brand"
                                                :checked="
                                                    isSelected(product.id)
                                                "
                                                :aria-label="`Pedir ${product.name}`"
                                                @change="
                                                    toggleSelection(product.id)
                                                "
                                            />
                                        </label>
                                    </td>
                                    <td class="px-2 py-1.5">
                                        <p
                                            class="font-semibold text-foreground"
                                        >
                                            {{ product.name }}
                                        </p>
                                        <p
                                            class="text-xs text-muted-foreground tabular-nums"
                                        >
                                            {{ product.code }}
                                        </p>
                                    </td>
                                    <td class="px-4 py-1.5">
                                        <StockBadge :stock="product.stock" />
                                        <p
                                            v-if="
                                                stockBreakdown(
                                                    product.stock,
                                                    product.presentations,
                                                )
                                            "
                                            class="mt-1 text-xs text-muted-foreground"
                                        >
                                            {{
                                                stockBreakdown(
                                                    product.stock,
                                                    product.presentations,
                                                )
                                            }}
                                        </p>
                                    </td>
                                    <td class="px-4 py-1.5">
                                        <div class="flex gap-2">
                                            <input
                                                :value="
                                                    restockByProduct[
                                                        product.id
                                                    ] ?? ''
                                                "
                                                type="number"
                                                inputmode="numeric"
                                                min="1"
                                                :placeholder="
                                                    String(
                                                        suggestedQuantity(
                                                            product,
                                                        ),
                                                    )
                                                "
                                                :aria-label="`Cantidad de ${product.name}`"
                                                :class="[
                                                    fieldClass,
                                                    'min-w-16 text-right tabular-nums placeholder:text-foreground',
                                                ]"
                                                @input="
                                                    setQuantity(product, $event)
                                                "
                                            />
                                            <select
                                                v-if="
                                                    product.presentations
                                                        ?.length
                                                "
                                                :value="
                                                    packByProduct[product.id] ??
                                                    ''
                                                "
                                                :aria-label="`Cómo pides ${product.name}`"
                                                :class="[fieldClass, 'w-auto']"
                                                @change="
                                                    setPack(product, $event)
                                                "
                                            >
                                                <option value="">
                                                    Unidades
                                                </option>
                                                <option
                                                    v-for="pack in product.presentations"
                                                    :key="pack.id"
                                                    :value="pack.id"
                                                >
                                                    {{ pack.name }} (x{{
                                                        pack.units
                                                    }})
                                                </option>
                                            </select>
                                        </div>
                                        <p
                                            v-if="packOf(product)"
                                            class="mt-1 text-right text-xs text-muted-foreground tabular-nums"
                                        >
                                            =
                                            {{
                                                formatInteger(unitsOf(product))
                                            }}
                                            unidades
                                        </p>
                                    </td>
                                    <td class="px-4 py-1.5">
                                        <MoneyField
                                            :id="`cost-${product.id}`"
                                            v-model="costByProduct[product.id]"
                                            placeholder="Actual"
                                            :label="
                                                packOf(product)
                                                    ? `Costo de una ${packOf(product)?.name} de ${product.name}`
                                                    : `Costo unitario de ${product.name}`
                                            "
                                            @update:model-value="
                                                ensureSelected(product.id)
                                            "
                                        />
                                    </td>
                                    <td
                                        class="px-4 py-1.5 text-right font-semibold whitespace-nowrap tabular-nums"
                                    >
                                        <template
                                            v-if="subtotalOf(product) !== null"
                                        >
                                            {{
                                                formatMoney(subtotalOf(product))
                                            }}
                                        </template>
                                        <span
                                            v-else
                                            class="font-normal text-muted-foreground"
                                            >Costo actual</span
                                        >
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>

                    <!-- Celular -->
                    <ul
                        class="divide-y transition-opacity md:hidden"
                        :class="loading ? 'opacity-60' : ''"
                    >
                        <li
                            v-for="product in lowStockProducts"
                            :key="product.id"
                            class="space-y-3 px-4 py-3"
                            :class="isSelected(product.id) ? 'bg-brand/5' : ''"
                        >
                            <label
                                class="flex min-h-11 cursor-pointer items-center gap-3"
                            >
                                <input
                                    type="checkbox"
                                    class="size-5 shrink-0 accent-brand"
                                    :checked="isSelected(product.id)"
                                    @change="toggleSelection(product.id)"
                                />
                                <span class="min-w-0 flex-1">
                                    <span class="block font-semibold">{{
                                        product.name
                                    }}</span>
                                    <span
                                        class="block text-xs text-muted-foreground tabular-nums"
                                        >{{ product.code }}</span
                                    >
                                    <span
                                        v-if="
                                            stockBreakdown(
                                                product.stock,
                                                product.presentations,
                                            )
                                        "
                                        class="block text-xs text-muted-foreground"
                                        >Hay
                                        {{
                                            stockBreakdown(
                                                product.stock,
                                                product.presentations,
                                            )
                                        }}</span
                                    >
                                </span>
                                <StockBadge :stock="product.stock" />
                            </label>
                            <div
                                v-if="isSelected(product.id)"
                                class="grid grid-cols-2 gap-3 pl-8"
                            >
                                <label
                                    v-if="product.presentations?.length"
                                    class="col-span-2 grid gap-1.5"
                                >
                                    <span :class="labelClass"
                                        >¿Cómo lo pides?</span
                                    >
                                    <select
                                        :value="packByProduct[product.id] ?? ''"
                                        :class="fieldClass"
                                        @change="setPack(product, $event)"
                                    >
                                        <option value="">Unidades</option>
                                        <option
                                            v-for="pack in product.presentations"
                                            :key="pack.id"
                                            :value="pack.id"
                                        >
                                            {{ pack.name }} (x{{ pack.units }})
                                        </option>
                                    </select>
                                </label>
                                <label class="grid gap-1.5">
                                    <span :class="labelClass">{{
                                        packOf(product)
                                            ? `Cuántas (${packOf(product)?.name})`
                                            : 'Cantidad'
                                    }}</span>
                                    <input
                                        :value="
                                            restockByProduct[product.id] ?? ''
                                        "
                                        type="number"
                                        inputmode="numeric"
                                        min="1"
                                        :placeholder="
                                            String(suggestedQuantity(product))
                                        "
                                        :class="[
                                            fieldClass,
                                            'text-right tabular-nums placeholder:text-foreground',
                                        ]"
                                        @input="setQuantity(product, $event)"
                                    />
                                </label>
                                <label class="grid gap-1.5">
                                    <span :class="labelClass">{{
                                        packOf(product)
                                            ? 'Costo por caja'
                                            : 'Costo unitario'
                                    }}</span>
                                    <MoneyField
                                        :id="`cost-m-${product.id}`"
                                        v-model="costByProduct[product.id]"
                                        placeholder="Actual"
                                    />
                                </label>
                                <p
                                    class="col-span-2 text-right text-sm tabular-nums"
                                >
                                    <template v-if="packOf(product)"
                                        >{{ formatInteger(unitsOf(product)) }}
                                        unidades ·
                                    </template>
                                    Subtotal:
                                    <strong
                                        v-if="subtotalOf(product) !== null"
                                        >{{
                                            formatMoney(subtotalOf(product))
                                        }}</strong
                                    >
                                    <span v-else class="text-muted-foreground"
                                        >a costo actual</span
                                    >
                                </p>
                            </div>
                        </li>
                    </ul>

                    <div
                        v-for="message in orderItemErrors"
                        :key="message"
                        class="px-4 pb-2"
                    >
                        <InputError :message="message" />
                    </div>

                    <!-- Resumen fijo del pedido -->
                    <div
                        class="sticky bottom-0 z-10 flex flex-wrap items-center gap-x-6 gap-y-2 border-t bg-card/95 px-4 py-3 backdrop-blur-sm"
                    >
                        <dl class="flex flex-wrap gap-x-6 gap-y-1 text-sm">
                            <div class="flex items-baseline gap-1.5">
                                <dt class="text-muted-foreground">Productos</dt>
                                <dd class="font-bold tabular-nums">
                                    {{ selectedItemsCount }}
                                </dd>
                            </div>
                            <div class="flex items-baseline gap-1.5">
                                <dt class="text-muted-foreground">Unidades</dt>
                                <dd class="font-bold tabular-nums">
                                    {{ formatInteger(selectedTotalUnits) }}
                                </dd>
                            </div>
                            <div class="flex items-baseline gap-1.5">
                                <dt class="text-muted-foreground">
                                    Total estimado
                                </dt>
                                <dd class="font-bold tabular-nums">
                                    {{ formatMoney(selectedKnownTotal) }}
                                    <span
                                        v-if="selectedWithoutCost > 0"
                                        class="font-normal text-muted-foreground"
                                    >
                                        + {{ selectedWithoutCost }} a costo
                                        actual</span
                                    >
                                </dd>
                            </div>
                        </dl>
                        <Button
                            v-if="can('create buys')"
                            type="button"
                            class="ml-auto"
                            :class="touchButton"
                            :disabled="
                                orderForm.processing || selectedItemsCount === 0
                            "
                            @click="createOrder"
                        >
                            <span
                                v-if="orderForm.processing"
                                aria-hidden="true"
                                class="size-4 animate-spin rounded-full border-2 border-current border-t-transparent"
                            />
                            <Send v-else aria-hidden="true" />
                            Crear pedido
                        </Button>
                    </div>
                </div>

                <div v-else class="rounded-lg border bg-card">
                    <EmptyBlock
                        :icon="PackageCheck"
                        title="Todo con stock"
                        text="Cuando un producto llegue a su mínimo (en su ficha: «Avísame cuando queden») aparecerá aquí para pedirlo."
                    />
                </div>
            </section>

            <!-- Historial -->
            <section aria-label="Historial de compras" class="space-y-4">
                <RoutePlate title="Historial de compras" />

                <div class="overflow-hidden rounded-lg border bg-card">
                    <BusyBar :active="loading" />
                    <EmptyBlock
                        v-if="buys.length === 0"
                        :icon="ReceiptText"
                        title="Aún no hay compras"
                        text="Registra la primera con el comprobante del proveedor o crea un pedido de reposición."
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
                                    <th scope="col" class="px-4 py-3">
                                        Proveedor
                                    </th>
                                    <th
                                        scope="col"
                                        class="hidden px-4 py-3 lg:table-cell"
                                    >
                                        Registró
                                    </th>
                                    <th scope="col" class="px-4 py-3">Pago</th>
                                    <th
                                        scope="col"
                                        class="px-4 py-3 text-right"
                                    >
                                        Productos
                                    </th>
                                    <th
                                        scope="col"
                                        class="px-4 py-3 text-right"
                                    >
                                        Total
                                    </th>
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
                                    v-for="buy in buys"
                                    :key="buy.id"
                                    class="transition-colors hover:bg-accent/50"
                                >
                                    <td class="px-4 py-2.5">
                                        <p
                                            class="max-w-[16rem] truncate font-semibold tabular-nums"
                                            :title="buy.voucher_number"
                                        >
                                            {{ buy.voucher_number }}
                                        </p>
                                        <p
                                            class="text-xs text-muted-foreground"
                                        >
                                            {{
                                                formatDate(
                                                    buy.date_time ||
                                                        buy.created_at,
                                                )
                                            }}
                                        </p>
                                    </td>
                                    <td class="px-4 py-2.5">
                                        {{
                                            buy.provider?.company_name ??
                                            'Sin proveedor'
                                        }}
                                    </td>
                                    <td
                                        class="hidden px-4 py-2.5 text-muted-foreground lg:table-cell"
                                    >
                                        {{
                                            buy.user
                                                ? `${buy.user.name} ${buy.user.lastname ?? ''}`
                                                : '—'
                                        }}
                                    </td>
                                    <td
                                        class="px-4 py-2.5 text-muted-foreground"
                                    >
                                        {{
                                            PAYMENT_METHODS[
                                                buy.payment_method
                                            ] ?? buy.payment_method
                                        }}
                                    </td>
                                    <td
                                        class="px-4 py-2.5 text-right tabular-nums"
                                    >
                                        {{ buy.buy_details_count ?? 0 }}
                                    </td>
                                    <td
                                        class="px-4 py-2.5 text-right font-semibold whitespace-nowrap tabular-nums"
                                    >
                                        {{ formatMoney(buy.total) }}
                                    </td>
                                    <td class="px-4 py-2.5">
                                        <StateBadge
                                            :tone="
                                                STATUS[buy.payment_status]
                                                    ?.tone ?? 'muted'
                                            "
                                            :label="
                                                STATUS[buy.payment_status]
                                                    ?.label ??
                                                buy.payment_status
                                            "
                                        />
                                    </td>
                                    <td class="px-4 py-2">
                                        <div class="flex justify-end">
                                            <Button
                                                v-if="
                                                    can('delete buys') &&
                                                    !buy.received_at
                                                "
                                                type="button"
                                                variant="ghost"
                                                class="size-11 text-destructive hover:bg-destructive/10 hover:text-destructive"
                                                :aria-label="`Eliminar compra ${buy.voucher_number}`"
                                                :title="`Eliminar compra ${buy.voucher_number}`"
                                                :disabled="
                                                    deleteForm.processing
                                                "
                                                @click="deleteBuy(buy)"
                                            >
                                                <Trash2 aria-hidden="true" />
                                            </Button>
                                        </div>
                                    </td>
                                </tr>
                            </tbody>
                        </table>

                        <ul
                            class="divide-y transition-opacity md:hidden"
                            :class="loading ? 'opacity-60' : ''"
                        >
                            <li
                                v-for="buy in buys"
                                :key="buy.id"
                                class="flex items-center gap-3 px-4 py-3"
                            >
                                <div class="min-w-0 flex-1">
                                    <p class="truncate font-semibold">
                                        {{
                                            buy.provider?.company_name ??
                                            'Sin proveedor'
                                        }}
                                    </p>
                                    <p
                                        class="truncate text-xs text-muted-foreground tabular-nums"
                                    >
                                        {{ buy.voucher_number }} ·
                                        {{
                                            formatDate(
                                                buy.date_time || buy.created_at,
                                            )
                                        }}
                                    </p>
                                    <StateBadge
                                        class="mt-1"
                                        :tone="
                                            STATUS[buy.payment_status]?.tone ??
                                            'muted'
                                        "
                                        :label="
                                            STATUS[buy.payment_status]?.label ??
                                            buy.payment_status
                                        "
                                    />
                                </div>
                                <p class="text-right font-bold tabular-nums">
                                    {{ formatMoney(buy.total) }}
                                </p>
                                <Button
                                    v-if="
                                        can('delete buys') && !buy.received_at
                                    "
                                    type="button"
                                    variant="ghost"
                                    class="size-11 shrink-0 text-destructive hover:bg-destructive/10 hover:text-destructive"
                                    :aria-label="`Eliminar compra ${buy.voucher_number}`"
                                    :disabled="deleteForm.processing"
                                    @click="deleteBuy(buy)"
                                >
                                    <Trash2 aria-hidden="true" />
                                </Button>
                            </li>
                        </ul>
                    </template>
                    <SimplePager
                        class="border-t"
                        :prev-url="props.buys.prev_page_url"
                        :next-url="props.buys.next_page_url"
                        :from="props.buys.from"
                        :to="props.buys.to"
                        noun="compras"
                    />
                </div>
            </section>
        </div>

        <!-- Registrar compra -->
        <FormSheet
            v-model:open="sheetOpen"
            title="Registrar compra"
            description="Copia los datos del comprobante del proveedor."
        >
            <form
                id="buy-form"
                class="grid gap-5"
                novalidate
                @submit.prevent="submit"
            >
                <FieldBlock
                    label="Proveedor"
                    for="id_provider"
                    :error="form.errors.id_provider"
                >
                    <select
                        id="id_provider"
                        v-model="form.id_provider"
                        required
                        :aria-invalid="!!form.errors.id_provider || undefined"
                        :class="fieldClass"
                    >
                        <option value="" disabled>Elige el proveedor</option>
                        <option
                            v-for="provider in providers"
                            :key="provider.id"
                            :value="provider.id"
                        >
                            {{ provider.company_name }}
                        </option>
                    </select>
                </FieldBlock>
                <FieldBlock
                    label="N.° de comprobante"
                    for="voucher_number"
                    hint="Tal como figura en la boleta o factura."
                    :error="form.errors.voucher_number"
                >
                    <input
                        id="voucher_number"
                        v-model="form.voucher_number"
                        type="text"
                        required
                        maxlength="255"
                        autocomplete="off"
                        placeholder="Ej.: F001-001245"
                        aria-describedby="voucher_number-hint"
                        :aria-invalid="
                            !!form.errors.voucher_number || undefined
                        "
                        :class="[fieldClass, 'tabular-nums']"
                    />
                </FieldBlock>
                <div class="grid gap-5 sm:grid-cols-2">
                    <FieldBlock
                        label="Total pagado"
                        for="total"
                        :error="form.errors.total"
                    >
                        <MoneyField
                            id="total"
                            v-model="form.total"
                            required
                            :invalid="!!form.errors.total"
                        />
                    </FieldBlock>
                    <FieldBlock
                        label="Fecha"
                        for="date_time"
                        optional
                        hint="Si la dejas vacía, se usa hoy."
                        :error="form.errors.date_time"
                    >
                        <input
                            id="date_time"
                            v-model="form.date_time"
                            type="date"
                            aria-describedby="date_time-hint"
                            :class="fieldClass"
                        />
                    </FieldBlock>
                    <FieldBlock
                        label="Forma de pago"
                        for="payment_method"
                        :error="form.errors.payment_method"
                    >
                        <select
                            id="payment_method"
                            v-model="form.payment_method"
                            required
                            :class="fieldClass"
                        >
                            <option
                                v-for="(label, key) in PAYMENT_METHODS"
                                :key="key"
                                :value="key"
                            >
                                {{ label }}
                            </option>
                        </select>
                    </FieldBlock>
                    <FieldBlock
                        label="Estado"
                        for="payment_status"
                        :error="form.errors.payment_status"
                    >
                        <select
                            id="payment_status"
                            v-model="form.payment_status"
                            required
                            :class="fieldClass"
                        >
                            <option value="pending">Pendiente</option>
                            <option value="delivered">Entregado</option>
                            <option value="cancelled">Cancelado</option>
                        </select>
                    </FieldBlock>
                </div>
                <InputError :message="buyErrors.branch_id" />
            </form>

            <template #footer>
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
                    form="buy-form"
                    :class="touchButton"
                    :disabled="form.processing"
                >
                    <span
                        v-if="form.processing"
                        aria-hidden="true"
                        class="size-4 animate-spin rounded-full border-2 border-current border-t-transparent"
                    />
                    Registrar compra
                </Button>
            </template>
        </FormSheet>
    </AppLayout>
</template>
