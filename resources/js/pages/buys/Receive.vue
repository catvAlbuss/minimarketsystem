<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import axios from 'axios';
import {
    ArrowLeft,
    CircleAlert,
    PackageCheck,
    ScanBarcode,
    Trash2,
    TrendingUp,
} from 'lucide-vue-next';
import { computed, nextTick, ref, watch } from 'vue';
import GoodsReceiptController from '@/actions/App/Http/Controllers/GoodsReceiptController';
import ProductsController from '@/actions/App/Http/Controllers/ProductsController';
import CameraScanner from '@/components/CameraScanner.vue';
import {
    fieldClass,
    labelClass,
    touchButton,
} from '@/components/catalog/fields';
import MoneyField from '@/components/catalog/MoneyField.vue';
import RoutePlate from '@/components/hyper/RoutePlate.vue';
import { Button } from '@/components/ui/button';
import { useAlerts } from '@/composables/useAlerts';
import { useBarcodeScanner } from '@/composables/useBarcodeScanner';
import AppLayout from '@/layouts/AppLayout.vue';
import { formatInteger, formatMoney } from '@/lib/format';
import buysRoutes from '@/routes/buys';
import { type BreadcrumbItem } from '@/types';

/**
 * «Llegó mercadería» (docs/04 §14): escanear lo que llegó, cuántas (unidades o paquetes) y cuánto se
 * pagó. Al guardar entra al stock, el costo de cada producto se promedia y queda lo invertido. Si un
 * lote salió más caro, avisa y ofrece subir el precio de venta.
 */
type Pack = { id: number; name: string; units: number };
type ReceivedProduct = {
    id: number;
    code: string;
    name: string;
    price: number;
    cost_price: number;
    stock: number;
    unit_code?: string | null;
    presentations: Pack[];
    presentation_id: number | null;
};
type CostMode = 'unit' | 'pack' | 'total';
type Row = {
    product: ReceivedProduct;
    /** null = por unidad; si no, el paquete en que llegó. */
    packId: number | null;
    quantity: number | '';
    costMode: CostMode;
    cost: number | string | null;
};
type PriceAlert = {
    product_id: number;
    name: string;
    kind: 'loss' | 'rise';
    lot_unit_cost: number;
    previous_cost: number | null;
    price: number;
    profit_before: number | null;
    profit_now: number;
    suggested_price: number | null;
};

const props = defineProps<{
    providers: { id: number; company_name: string }[];
    branches: { id: number; name: string }[];
    branch_id: number | null;
    canEditPrices: boolean;
}>();

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Compras', href: buysRoutes.index.url() },
    { title: 'Llegó mercadería', href: GoodsReceiptController.create.url() },
];

const alerts = useAlerts();
const branchId = ref<number | null>(props.branch_id);
const providerId = ref<number | ''>('');
const rows = ref<Row[]>([]);
const code = ref('');
const codeInput = ref<HTMLInputElement | null>(null);
const scanError = ref('');
/** Último código que no existe: el enlace abre su alta en Productos. */
const unknownCode = ref<string | null>(null);
const searching = ref(false);
const saving = ref(false);
const search = ref('');
const results = ref<{ id: number; name: string; code: string }[]>([]);
const errors = ref<Record<string, string>>({});
/** Resultado del último ingreso: lo invertido y los avisos de costo. */
const done = ref<{ total: number; alerts: PriceAlert[] } | null>(null);

const packOf = (row: Row): Pack | null =>
    row.product.presentations.find((p) => p.id === row.packId) ?? null;

/** Unidad de medida para mostrar: «u.» hoy; «kg» cuando se vendan productos a granel. */
const unitLabel = (product: ReceivedProduct): string =>
    product.unit_code === 'KGM' ? 'kg' : 'u.';

const quantityOf = (row: Row): number => {
    const value = Number(row.quantity);

    return Number.isFinite(value) && value > 0 ? Math.floor(value) : 0;
};
const unitsOf = (row: Row): number =>
    quantityOf(row) * (packOf(row)?.units ?? 1);
const costValue = (row: Row): number | null => {
    if (row.cost === null || row.cost === '') {
        return null;
    }
    const value = Number(row.cost);

    return Number.isFinite(value) && value >= 0 ? value : null;
};

/** Lo invertido en la fila; sin costo escrito, al costo que ya tenía el producto. */
const totalOf = (row: Row): number => {
    const cost = costValue(row);
    if (cost === null) {
        return unitsOf(row) * Number(row.product.cost_price);
    }
    if (row.costMode === 'total') {
        return cost;
    }
    if (row.costMode === 'pack' && packOf(row)) {
        return cost * quantityOf(row);
    }

    return cost * unitsOf(row);
};
const unitCostOf = (row: Row): number | null =>
    unitsOf(row) > 0 && costValue(row) !== null
        ? totalOf(row) / unitsOf(row)
        : null;

/** Aviso en la fila mientras se escribe: más caro que antes o más caro que el precio de venta. */
const hintOf = (row: Row): { tone: 'loss' | 'rise'; text: string } | null => {
    const unitCost = unitCostOf(row);
    if (unitCost === null) {
        return null;
    }
    if (unitCost >= Number(row.product.price)) {
        return {
            tone: 'loss',
            text: `Te cuesta ${formatMoney(unitCost)} y lo vendes a ${formatMoney(row.product.price)}: pierdes en cada uno.`,
        };
    }
    const before = Number(row.product.cost_price);
    if (before > 0 && unitCost > before * 1.05) {
        return {
            tone: 'rise',
            text: `Más caro que antes (${formatMoney(before)} c/u). Ganas ${formatMoney(Number(row.product.price) - unitCost)} por unidad.`,
        };
    }

    return null;
};

const totalUnits = computed(() =>
    rows.value.reduce((sum, row) => sum + unitsOf(row), 0),
);
const totalInvested = computed(() =>
    rows.value.reduce((sum, row) => sum + totalOf(row), 0),
);
const withoutCost = computed(
    () => rows.value.filter((row) => costValue(row) === null).length,
);

const focusCode = () => nextTick(() => codeInput.value?.focus());

/** Agrega lo escaneado o elegido; si ya está en la lista, suma 1 a esa fila. */
const addProduct = (product: ReceivedProduct): void => {
    done.value = null;
    const existing = rows.value.find((row) => row.product.id === product.id);
    if (existing) {
        existing.quantity = quantityOf(existing) + 1;
        alerts.toast(`${product.name}: ${existing.quantity}`);

        return;
    }
    rows.value.unshift({
        product,
        packId: product.presentation_id,
        quantity: 1,
        costMode: product.presentation_id ? 'pack' : 'unit',
        cost: null,
    });
    alerts.toast(product.name);
};

const fetchProduct = async (query: { code?: string; id?: number }) => {
    scanError.value = '';
    unknownCode.value = null;
    try {
        const { data } = await axios.get<{ data: ReceivedProduct }>(
            GoodsReceiptController.product.url({
                query: { ...query, branch_id: branchId.value ?? undefined },
            }),
        );
        addProduct(data.data);
    } catch (failure) {
        if (axios.isAxiosError(failure) && failure.response?.status === 404) {
            unknownCode.value = query.code ?? null;
        }
        scanError.value =
            (axios.isAxiosError(failure) && failure.response?.data?.message) ||
            'No se pudo buscar el producto. Revisa la conexión.';
    }
};

const onScan = (scanned: string) => {
    const value = scanned.trim();
    code.value = '';
    if (value.length > 0) {
        void fetchProduct({ code: value });
    }
};
useBarcodeScanner(onScan);

let searchTimer: ReturnType<typeof setTimeout> | undefined;
watch(search, (term) => {
    clearTimeout(searchTimer);
    if (term.trim().length < 2) {
        results.value = [];

        return;
    }
    searchTimer = setTimeout(async () => {
        try {
            const { data } = await axios.get<{
                data: { id: number; name: string; code: string }[];
            }>(ProductsController.lookup.url({ query: { search: term } }));
            results.value = data.data.slice(0, 8);
        } catch {
            results.value = [];
        }
    }, 250);
});

const pick = (id: number) => {
    search.value = '';
    results.value = [];
    searching.value = false;
    void fetchProduct({ id });
    focusCode();
};

const setPack = (row: Row, packId: number | null) => {
    row.packId = packId;
    // El costo escrito era de la otra forma (unidad o paquete): se vuelve a pedir.
    row.costMode = packId === null ? 'unit' : 'pack';
    row.cost = null;
};

const remove = (row: Row) => {
    rows.value = rows.value.filter((item) => item !== row);
};

const save = async () => {
    if (rows.value.length === 0) {
        await alerts.notice(
            'Escanea lo que llegó',
            'Pasa la pistola por cada producto o búscalo por su nombre.',
        );
        focusCode();

        return;
    }
    if (rows.value.some((row) => quantityOf(row) === 0)) {
        await alerts.notice(
            'Falta una cantidad',
            'Escribe cuántos llegaron de cada producto.',
        );

        return;
    }
    if (withoutCost.value > 0) {
        const goOn = await alerts.confirm(
            `${withoutCost.value} producto(s) sin lo que pagaste`,
            'Entran al stock con el costo que ya tenían. Para saber cuánto ganas, conviene escribir lo que pagaste.',
            { confirmText: 'Guardar así' },
        );
        if (!goOn) {
            return;
        }
    }

    saving.value = true;
    errors.value = {};
    try {
        const { data } = await axios.post<{
            message: string;
            data: { total: number; alerts: PriceAlert[] };
        }>(GoodsReceiptController.store.url(), {
            branch_id: branchId.value,
            id_provider: providerId.value === '' ? null : providerId.value,
            items: rows.value.map((row) => ({
                id_products: row.product.id,
                presentation_id: row.packId,
                quantity: quantityOf(row),
                cost_mode: row.costMode,
                cost: costValue(row),
            })),
        });
        done.value = { total: data.data.total, alerts: data.data.alerts };
        rows.value = [];
        void alerts.toast(data.message);
        focusCode();
    } catch (failure) {
        const response = axios.isAxiosError(failure) ? failure.response : null;
        errors.value = Object.fromEntries(
            Object.entries(response?.data?.errors ?? {}).map(([key, value]) => [
                key,
                String((value as string[])[0] ?? ''),
            ]),
        );
        await alerts.error(
            'No se pudo guardar',
            response?.data?.message ?? 'Revisa la conexión e intenta otra vez.',
        );
    } finally {
        saving.value = false;
    }
};

const usePrice = async (alert: PriceAlert) => {
    if (alert.suggested_price === null) {
        return;
    }
    try {
        const { data } = await axios.patch<{ message: string }>(
            ProductsController.updatePrice.url(alert.product_id),
            { unit_price: alert.suggested_price },
        );
        void alerts.toast(data.message);
        if (done.value) {
            done.value.alerts = done.value.alerts.filter(
                (item) => item.product_id !== alert.product_id,
            );
        }
    } catch {
        await alerts.error(
            'No se pudo cambiar el precio',
            'Cámbialo desde la ficha del producto.',
        );
    }
};
</script>

<template>
    <Head title="Llegó mercadería" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <div class="space-y-5 pb-28">
            <RoutePlate
                as="h1"
                title="Llegó mercadería"
                subtitle="Escanea lo que llegó, pon cuántas y cuánto pagaste. Entra al stock al guardar y queda lo que invertiste."
            >
                <Button as-child variant="outline" :class="touchButton">
                    <Link :href="buysRoutes.index.url()">
                        <ArrowLeft aria-hidden="true" class="size-5" />
                        Compras
                    </Link>
                </Button>
            </RoutePlate>

            <!-- Resultado del último ingreso -->
            <section
                v-if="done"
                aria-labelledby="done-title"
                class="space-y-3 rounded-lg border-2 border-success/50 bg-success/5 p-4"
            >
                <h2
                    id="done-title"
                    class="flex items-center gap-2 text-lg font-semibold"
                >
                    <PackageCheck aria-hidden="true" class="size-5" />
                    Guardado: invertiste {{ formatMoney(done.total) }}
                </h2>
                <ul v-if="done.alerts.length" class="space-y-2">
                    <li
                        v-for="alert in done.alerts"
                        :key="alert.product_id"
                        class="flex flex-wrap items-center gap-3 rounded-md border bg-card p-3"
                    >
                        <TrendingUp
                            aria-hidden="true"
                            class="size-5 shrink-0"
                            :class="
                                alert.kind === 'loss'
                                    ? 'text-destructive'
                                    : 'text-warning'
                            "
                        />
                        <div class="min-w-0 flex-1 text-sm">
                            <p class="font-semibold">{{ alert.name }}</p>
                            <p class="text-muted-foreground">
                                Este lote te costó
                                {{ formatMoney(alert.lot_unit_cost) }}
                                c/u<template
                                    v-if="alert.previous_cost !== null"
                                >
                                    (antes
                                    {{
                                        formatMoney(alert.previous_cost)
                                    }})</template
                                >. Lo vendes a {{ formatMoney(alert.price) }}:
                                <strong
                                    :class="
                                        alert.profit_now <= 0
                                            ? 'text-destructive'
                                            : 'text-foreground'
                                    "
                                    >{{
                                        alert.profit_now <= 0
                                            ? `pierdes ${formatMoney(-alert.profit_now)}`
                                            : `ganas ${formatMoney(alert.profit_now)}`
                                    }}</strong
                                >
                                por unidad<template
                                    v-if="alert.profit_before !== null"
                                >
                                    (antes
                                    {{
                                        formatMoney(alert.profit_before)
                                    }})</template
                                >.
                            </p>
                        </div>
                        <Button
                            v-if="canEditPrices && alert.suggested_price"
                            type="button"
                            class="h-11"
                            @click="usePrice(alert)"
                        >
                            Vender a {{ formatMoney(alert.suggested_price) }}
                        </Button>
                    </li>
                </ul>
            </section>

            <!-- Dónde y de quién -->
            <div class="grid gap-4 sm:grid-cols-2 lg:max-w-3xl">
                <label v-if="branches.length > 1" class="grid gap-1.5">
                    <span :class="labelClass">Sucursal que recibe</span>
                    <select v-model="branchId" :class="fieldClass">
                        <option
                            v-for="branch in branches"
                            :key="branch.id"
                            :value="branch.id"
                        >
                            {{ branch.name }}
                        </option>
                    </select>
                </label>
                <label class="grid gap-1.5">
                    <span :class="labelClass">Proveedor (opcional)</span>
                    <select v-model="providerId" :class="fieldClass">
                        <option value="">Sin proveedor / compra directa</option>
                        <option
                            v-for="provider in providers"
                            :key="provider.id"
                            :value="provider.id"
                        >
                            {{ provider.company_name }}
                        </option>
                    </select>
                </label>
            </div>

            <!-- Escanear o buscar -->
            <section
                aria-labelledby="scan-title"
                class="space-y-3 rounded-lg border bg-card p-4 lg:max-w-3xl"
            >
                <h2
                    id="scan-title"
                    class="flex items-center gap-2 font-semibold"
                >
                    <ScanBarcode aria-hidden="true" class="size-5" />
                    Escanea cada producto que llegó
                </h2>
                <form class="flex gap-2" @submit.prevent="onScan(code)">
                    <input
                        ref="codeInput"
                        v-model="code"
                        data-scan-target
                        type="text"
                        inputmode="numeric"
                        autocomplete="off"
                        aria-label="Código de barras"
                        placeholder="Código de barras (o escanea)"
                        :class="[fieldClass, 'h-14 text-lg']"
                    />
                    <Button type="submit" class="h-14 px-5">Agregar</Button>
                </form>
                <div class="flex flex-wrap items-center gap-3">
                    <CameraScanner @scan="onScan" />
                    <button
                        v-if="!searching"
                        type="button"
                        class="min-h-11 text-sm font-semibold underline underline-offset-2"
                        @click="searching = true"
                    >
                        No tiene código: buscar por nombre
                    </button>
                </div>
                <div v-if="searching" class="space-y-2">
                    <input
                        v-model="search"
                        type="search"
                        autocomplete="off"
                        aria-label="Buscar producto por nombre"
                        placeholder="Escribe el nombre, p. ej. arroz"
                        :class="fieldClass"
                    />
                    <ul
                        v-if="results.length"
                        class="divide-y rounded-md border"
                    >
                        <li v-for="result in results" :key="result.id">
                            <button
                                type="button"
                                class="flex min-h-11 w-full items-center justify-between gap-3 px-3 text-left hover:bg-accent"
                                @click="pick(result.id)"
                            >
                                <span class="font-semibold">{{
                                    result.name
                                }}</span>
                                <span
                                    class="text-xs text-muted-foreground tabular-nums"
                                    >{{ result.code }}</span
                                >
                            </button>
                        </li>
                    </ul>
                </div>
                <p
                    v-if="scanError"
                    role="alert"
                    class="flex items-center gap-2 rounded-md bg-destructive/10 px-3 py-2 text-sm font-semibold text-destructive"
                >
                    <CircleAlert aria-hidden="true" class="size-4 shrink-0" />
                    {{ scanError }}
                    <a
                        v-if="unknownCode"
                        :href="`/products?scan=${encodeURIComponent(unknownCode)}`"
                        target="_blank"
                        rel="noopener"
                        class="ml-auto underline underline-offset-2"
                        >Registrarlo (se abre aparte)</a
                    >
                </p>
            </section>

            <!-- Lo que llegó -->
            <ul v-if="rows.length" class="space-y-3 lg:max-w-3xl">
                <li
                    v-for="(row, index) in rows"
                    :key="row.product.id"
                    class="space-y-3 rounded-lg border bg-card p-4"
                >
                    <div class="flex items-start gap-3">
                        <div class="min-w-0 flex-1">
                            <p class="font-semibold">{{ row.product.name }}</p>
                            <p
                                class="text-sm text-muted-foreground tabular-nums"
                            >
                                Hay {{ formatInteger(row.product.stock) }}
                                {{ unitLabel(row.product) }} · Lo vendes a
                                {{ formatMoney(row.product.price) }}
                                <template
                                    v-if="Number(row.product.cost_price) > 0"
                                >
                                    · Te costaba
                                    {{ formatMoney(row.product.cost_price) }}
                                </template>
                            </p>
                        </div>
                        <button
                            type="button"
                            class="grid size-11 shrink-0 place-items-center rounded-md text-muted-foreground hover:bg-destructive/10 hover:text-destructive"
                            :aria-label="`Quitar ${row.product.name}`"
                            @click="remove(row)"
                        >
                            <Trash2 aria-hidden="true" class="size-5" />
                        </button>
                    </div>

                    <div
                        v-if="row.product.presentations.length"
                        role="group"
                        :aria-label="`Cómo llegó ${row.product.name}`"
                        class="flex flex-wrap gap-2"
                    >
                        <span :class="[labelClass, 'w-full']"
                            >¿Cómo llegó?</span
                        >
                        <button
                            v-for="option in [
                                { id: null, label: 'Unidades' },
                                ...row.product.presentations.map((p) => ({
                                    id: p.id,
                                    label: `${p.name} x${p.units}`,
                                })),
                            ]"
                            :key="option.id ?? 0"
                            type="button"
                            class="min-h-11 rounded-full border px-4 text-sm font-semibold"
                            :class="
                                row.packId === option.id
                                    ? 'border-brand bg-brand text-brand-foreground'
                                    : 'border-border bg-background hover:bg-accent'
                            "
                            :aria-pressed="row.packId === option.id"
                            @click="setPack(row, option.id)"
                        >
                            {{ option.label }}
                        </button>
                    </div>

                    <div class="grid gap-3 sm:grid-cols-[10rem_1fr]">
                        <label class="grid gap-1.5">
                            <span :class="labelClass">{{
                                packOf(row)
                                    ? `Cuántos ${packOf(row)?.name}`
                                    : 'Cuántas llegaron'
                            }}</span>
                            <input
                                v-model="row.quantity"
                                type="number"
                                inputmode="numeric"
                                min="1"
                                :aria-invalid="
                                    !!errors[`items.${index}.quantity`] ||
                                    undefined
                                "
                                :class="[
                                    fieldClass,
                                    'h-12 text-right text-lg tabular-nums',
                                ]"
                            />
                        </label>
                        <div class="grid gap-1.5">
                            <span :class="labelClass">¿Cuánto pagaste?</span>
                            <div class="flex gap-2">
                                <select
                                    v-model="row.costMode"
                                    :aria-label="`Cómo escribes el costo de ${row.product.name}`"
                                    :class="[fieldClass, 'h-12 w-auto']"
                                >
                                    <option value="unit">Por unidad</option>
                                    <option v-if="packOf(row)" value="pack">
                                        Por {{ packOf(row)?.name }}
                                    </option>
                                    <option value="total">En total</option>
                                </select>
                                <div class="flex-1">
                                    <MoneyField
                                        :id="`cost-${row.product.id}`"
                                        v-model="row.cost"
                                        placeholder="0.00"
                                        :label="`Lo que pagaste por ${row.product.name}`"
                                    />
                                </div>
                            </div>
                        </div>
                    </div>

                    <p class="text-sm tabular-nums">
                        = {{ formatInteger(unitsOf(row)) }}
                        {{ unitLabel(row.product) }}
                        <template v-if="unitCostOf(row) !== null">
                            · {{ formatMoney(unitCostOf(row)) }} c/u ·
                            <strong
                                >Total {{ formatMoney(totalOf(row)) }}</strong
                            >
                        </template>
                        <span v-else class="text-muted-foreground">
                            · sin costo: entra al costo que ya tenía</span
                        >
                    </p>
                    <p
                        v-if="hintOf(row)"
                        class="flex items-start gap-2 rounded-md px-3 py-2 text-sm font-semibold"
                        :class="
                            hintOf(row)?.tone === 'loss'
                                ? 'bg-destructive/10 text-destructive'
                                : 'bg-warning/15 text-foreground'
                        "
                    >
                        <CircleAlert
                            aria-hidden="true"
                            class="mt-0.5 size-4 shrink-0"
                        />
                        {{ hintOf(row)?.text }}
                    </p>
                </li>
            </ul>
            <p
                v-for="(message, key) in errors"
                :key="key"
                class="text-sm font-semibold text-destructive"
            >
                {{ message }}
            </p>

            <!-- Resumen fijo -->
            <div
                v-if="rows.length"
                class="fixed inset-x-0 bottom-0 z-20 border-t bg-card/95 px-4 py-3 backdrop-blur-sm"
            >
                <div
                    class="mx-auto flex max-w-5xl flex-wrap items-center gap-x-6 gap-y-2"
                >
                    <p class="text-sm tabular-nums">
                        {{ rows.length }} producto(s) ·
                        {{ formatInteger(totalUnits) }} unidades
                    </p>
                    <p class="text-lg font-bold tabular-nums">
                        Invertido: {{ formatMoney(totalInvested) }}
                    </p>
                    <Button
                        type="button"
                        class="ml-auto h-12 px-6 text-base"
                        :disabled="saving"
                        @click="save"
                    >
                        <PackageCheck aria-hidden="true" class="size-5" />
                        {{ saving ? 'Guardando…' : 'Guardar ingreso' }}
                    </Button>
                </div>
            </div>
        </div>
    </AppLayout>
</template>
