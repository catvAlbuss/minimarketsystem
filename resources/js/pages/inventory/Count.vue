<script setup lang="ts">
import { Head, router } from '@inertiajs/vue3';
import axios from 'axios';
import {
    Barcode,
    CircleAlert,
    CircleCheck,
    ClipboardCheck,
    PackagePlus,
    ScanLine,
    Undo2,
} from 'lucide-vue-next';
import { computed, nextTick, onMounted, reactive, ref, watch } from 'vue';
import InventoryCountController from '@/actions/App/Http/Controllers/InventoryCountController';
import CameraScanner from '@/components/CameraScanner.vue';
import {
    fieldClass,
    labelClass,
    touchButton,
} from '@/components/catalog/fields';
import ImageThumb from '@/components/catalog/ImageThumb.vue';
import SameProductHint, {
    type SimilarProduct,
} from '@/components/catalog/SameProductHint.vue';
import { useFlashToast } from '@/components/catalog/useFlashToast';
import RoutePlate from '@/components/hyper/RoutePlate.vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { useAlerts } from '@/composables/useAlerts';
import AppLayout from '@/layouts/AppLayout.vue';
import { formatInteger } from '@/lib/format';
import { type BreadcrumbItem } from '@/types';

/**
 * Conteo de inventario por escaneo (docs/04 §8). Pensado para la pistola lectora (escribe el código y un
 * Enter): escanear → escribir cuántos hay → Enter, sin tocar el mouse. Varias personas cuentan a la vez
 * en el mismo conteo. Un código que no existe se da de alta aquí con el nombre sugerido por su EAN.
 */
type Summary = {
    id: number;
    branch_id: number;
    started_at: string;
    counted_products: number;
    counted_units: number;
    catalog_products: number;
    with_difference: number;
};
type LineProduct = {
    id: number;
    code: string;
    name: string;
    image: string | null;
};
type Line = {
    product: LineProduct;
    counted: number;
    system: number;
    difference: number;
};
type Suggestion = {
    name: string;
    brand: string | null;
    quantity: string | null;
    image_url: string | null;
};
type CountedResult = { status: 'counted' | 'created'; added: number } & Line;
type ScanResult =
    | ({ status: 'counted' | 'created'; added: number } & Line)
    | {
          status: 'unknown';
          code: string;
          valid: boolean;
          suggestion: Suggestion | null;
          similar?: SimilarProduct[];
      };

const props = defineProps<{
    branches: { id: number; name: string }[];
    branchId: number | null;
    branchName: string | null;
    count: Summary | null;
    history: {
        id: number;
        status: string;
        status_label: string;
        started_by: string | null;
        closed_at: string | null;
        adjusted_products: number;
    }[];
    categories: { id: number; name: string }[];
    canCreateProducts: boolean;
    canEditProducts?: boolean;
}>();

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Conteo de inventario', href: '/inventory/counts' },
];
const alerts = useAlerts();
useFlashToast();

const summary = ref<Summary | null>(props.count);
// Al empezar, aplicar o anular, el servidor manda el conteo nuevo (o ninguno).
watch(
    () => props.count,
    (count) => {
        summary.value = count;
        view.value = 'scan';
        recent.value = [];
        last.value = null;
        if (count) {
            focusCode();
        }
    },
);
const view = ref<'scan' | 'review'>('scan');

// ── Escaneo ────────────────────────────────────────────────────────────────────────────────────────
const mode = ref<'quantity' | 'one'>('quantity');
const code = ref('');
const quantity = ref<number | ''>('');
const pendingCode = ref<string | null>(null);
const busy = ref(false);
const scanError = ref('');
const last = ref<CountedResult | null>(null);
const recent = ref<(Line & { added: number; at: string })[]>([]);
const codeInput = ref<HTMLInputElement | null>(null);
const quantityInput = ref<HTMLInputElement | null>(null);

const focusCode = () => nextTick(() => codeInput.value?.focus());
onMounted(focusCode);

/** Pitido corto (bien) o doble grave (código nuevo / error): se cuenta sin mirar la pantalla. */
let audio: AudioContext | null = null;
const beep = (ok: boolean) => {
    try {
        audio ??= new AudioContext();
        const tones = ok ? [880] : [330, 260];
        tones.forEach((frequency, index) => {
            const oscillator = audio!.createOscillator();
            const gain = audio!.createGain();
            oscillator.frequency.value = frequency;
            gain.gain.value = 0.08;
            oscillator.connect(gain).connect(audio!.destination);
            const start = audio!.currentTime + index * 0.16;
            oscillator.start(start);
            oscillator.stop(start + 0.12);
        });
    } catch {
        // Sin audio no pasa nada.
    }
};

/** «12*7750…» cuenta 12 de una vez, en cualquier modo. */
const parseCode = (raw: string): { code: string; quantity: number | null } => {
    const match = raw.trim().match(/^(\d{1,5})\s*[*xX]\s*(.+)$/);

    return match
        ? { code: match[2].trim(), quantity: Number(match[1]) }
        : { code: raw.trim(), quantity: null };
};

const onCodeEnter = () => {
    const parsed = parseCode(code.value);
    if (!parsed.code || busy.value) {
        return;
    }
    if (parsed.quantity !== null || mode.value === 'one') {
        void send(parsed.code, parsed.quantity ?? 1);

        return;
    }
    pendingCode.value = parsed.code;
    quantity.value = '';
    nextTick(() => quantityInput.value?.focus());
};

const onQuantityEnter = () => {
    const units = Number(quantity.value);
    if (!pendingCode.value || !Number.isInteger(units) || units < 1) {
        scanError.value = 'Escribe cuántas unidades hay (1 o más).';

        return;
    }
    void send(pendingCode.value, units);
};

const onCamera = (scanned: string) => {
    code.value = scanned;
    onCodeEnter();
};

const remember = (line: Line, added: number) => {
    recent.value = [
        {
            ...line,
            added,
            at: new Date().toLocaleTimeString('es-PE', {
                hour: '2-digit',
                minute: '2-digit',
            }),
        },
        ...recent.value.filter((r) => r.product.id !== line.product.id),
    ].slice(0, 12);
};

const refreshSummary = async () => {
    if (!summary.value) {
        return;
    }
    const { data } = await axios.get(
        InventoryCountController.review.url(summary.value.id),
    );
    summary.value = data.summary;
    reviewLines.value = data.lines;
};

const send = async (scanned: string, units: number) => {
    if (!summary.value) {
        return;
    }
    busy.value = true;
    scanError.value = '';
    try {
        const { data } = await axios.post<ScanResult>(
            InventoryCountController.scan.url(summary.value.id),
            {
                code: scanned,
                quantity: units,
            },
        );
        if (data.status === 'unknown') {
            beep(false);
            openNewProduct(data, units);

            return;
        }
        beep(true);
        last.value = data;
        remember(data, data.added);
        if (summary.value && data.counted === data.added) {
            summary.value.counted_products += 1;
        }
        if (summary.value) {
            summary.value.counted_units += data.added;
        }
        code.value = '';
        quantity.value = '';
        pendingCode.value = null;
        focusCode();
    } catch (error: unknown) {
        beep(false);
        const status = axios.isAxiosError(error)
            ? error.response?.status
            : undefined;
        scanError.value =
            status === 403 || status === 409
                ? 'Este conteo ya se cerró. Actualiza la página.'
                : status === 429
                  ? 'Demasiados escaneos seguidos: espera unos segundos.'
                  : 'No se pudo registrar. Revisa la conexión y vuelve a escanear.';
        focusCode();
    } finally {
        busy.value = false;
    }
};

// ── Corrección del total de un producto ─────────────────────────────────────────────────────────
const correcting = ref<number | null>(null);
const correction = ref<number | ''>('');
const startCorrection = (line: Line) => {
    correcting.value = line.product.id;
    correction.value = line.counted;
};
const saveCorrection = async (line: Line) => {
    if (
        !summary.value ||
        correction.value === '' ||
        Number(correction.value) < 0
    ) {
        return;
    }
    const { data } = await axios.put<Line>(
        InventoryCountController.setLine.url([
            summary.value.id,
            line.product.id,
        ]),
        { counted: Number(correction.value) },
    );
    const delta = data.counted - line.counted;
    summary.value.counted_units += delta;
    recent.value = recent.value.map((r) =>
        r.product.id === data.product.id ? { ...r, ...data } : r,
    );
    reviewLines.value = reviewLines.value.map((r) =>
        r.product.id === data.product.id ? data : r,
    );
    if (last.value?.product.id === data.product.id) {
        last.value = { ...last.value, ...data };
    }
    correcting.value = null;
    focusCode();
};

// ── Código nuevo: alta rápida ───────────────────────────────────────────────────────────────────
const newProduct = reactive({
    open: false,
    code: '',
    valid: true,
    suggestion: null as Suggestion | null,
    similar: [] as SimilarProduct[],
    name: '',
    unit_price: '' as number | '',
    counted: 1 as number | '',
    id_categories: '' as number | '',
    useImage: true,
    errors: {} as Record<string, string>,
    saving: false,
});
const nameInput = ref<HTMLInputElement | null>(null);
const priceInput = ref<HTMLInputElement | null>(null);

const openNewProduct = (
    result: Extract<ScanResult, { status: 'unknown' }>,
    units: number,
) => {
    Object.assign(newProduct, {
        open: true,
        code: result.code,
        valid: result.valid,
        suggestion: result.suggestion,
        similar: result.similar ?? [],
        name: result.suggestion?.name ?? '',
        unit_price: '',
        counted: units,
        useImage: true,
        errors: {},
    });
    code.value = '';
    quantity.value = '';
    pendingCode.value = null;
    nextTick(() =>
        (newProduct.name ? priceInput.value : nameInput.value)?.focus(),
    );
};

/** «Sí, otro sabor»: el código ya se cobra como ese producto; se cuenta ahí mismo. */
const onSameProduct = (product: SimilarProduct, label: string | null) => {
    const units = newProduct.counted === '' ? 1 : Number(newProduct.counted);
    newProduct.open = false;
    alerts.toast(
        `${label ? `«${label}»` : 'El código'} se cuenta como «${product.name}».`,
    );
    void send(newProduct.code, Math.max(1, units));
};

/** «Otro tamaño»: se copian categoría y precio del parecido; solo cambia el nombre y el precio. */
const copyFrom = (product: SimilarProduct) => {
    newProduct.name = product.name;
    newProduct.unit_price = Number(product.unit_price);
    newProduct.id_categories = product.id_categories ?? '';
    newProduct.similar = [];
    nextTick(() => {
        nameInput.value?.focus();
        nameInput.value?.select();
    });
};

const closeNewProduct = () => {
    newProduct.open = false;
    focusCode();
};

const createProduct = async () => {
    if (!summary.value || newProduct.saving) {
        return;
    }
    newProduct.saving = true;
    newProduct.errors = {};
    try {
        const { data } = await axios.post<CountedResult>(
            InventoryCountController.createProduct.url(summary.value.id),
            {
                code: newProduct.code,
                name: newProduct.name,
                unit_price:
                    newProduct.unit_price === '' ? null : newProduct.unit_price,
                counted: newProduct.counted === '' ? 0 : newProduct.counted,
                id_categories: newProduct.id_categories || null,
                image_url: newProduct.useImage
                    ? (newProduct.suggestion?.image_url ?? null)
                    : null,
            },
        );
        beep(true);
        last.value = data;
        remember(data, data.added);
        summary.value.counted_products += 1;
        summary.value.counted_units += data.added;
        summary.value.catalog_products += 1;
        closeNewProduct();
    } catch (error: unknown) {
        if (axios.isAxiosError(error) && error.response?.status === 422) {
            newProduct.errors = Object.fromEntries(
                Object.entries(
                    error.response.data.errors as Record<string, string[]>,
                ).map(([k, v]) => [k, v[0]]),
            );
        } else {
            newProduct.errors = {
                name: 'No se pudo crear. Revisa la conexión e intenta otra vez.',
            };
        }
    } finally {
        newProduct.saving = false;
    }
};

// ── Revisar y aplicar ─────────────────────────────────────────────────────────────────────────────
const reviewLines = ref<Line[]>([]);
const reviewFilter = ref<'diff' | 'all'>('diff');
const reviewLoading = ref(false);
const uncounted = ref<'keep' | 'zero'>('keep');
const applying = ref(false);

const shownLines = computed(() =>
    reviewFilter.value === 'diff'
        ? reviewLines.value.filter((l) => l.difference !== 0)
        : reviewLines.value,
);
const missing = computed(() =>
    summary.value
        ? Math.max(
              summary.value.catalog_products - summary.value.counted_products,
              0,
          )
        : 0,
);
const progress = computed(() =>
    summary.value && summary.value.catalog_products > 0
        ? Math.min(
              100,
              Math.round(
                  (summary.value.counted_products /
                      summary.value.catalog_products) *
                      100,
              ),
          )
        : 0,
);

const openReview = async () => {
    view.value = 'review';
    reviewLoading.value = true;
    try {
        await refreshSummary();
    } finally {
        reviewLoading.value = false;
    }
};

const backToScan = () => {
    view.value = 'scan';
    focusCode();
};

const apply = async () => {
    if (!summary.value) {
        return;
    }
    const zeroText =
        uncounted.value === 'zero' && missing.value > 0
            ? ` Los ${formatInteger(missing.value)} productos que no escaneaste quedarán en 0.`
            : '';
    const ok = await alerts.confirm(
        '¿Aplicar el conteo?',
        `El stock de ${props.branchName ?? 'la sucursal'} pasará a lo contado y cada diferencia quedará en el kardex.${zeroText}`,
        { confirmText: 'Sí, aplicar', danger: uncounted.value === 'zero' },
    );
    if (!ok) {
        return;
    }
    applying.value = true;
    router.post(
        InventoryCountController.apply.url(summary.value.id),
        { uncounted: uncounted.value },
        {
            onError: (errors) =>
                void alerts.error(
                    'No se pudo aplicar',
                    Object.values(errors)[0] ?? '',
                ),
            onFinish: () => (applying.value = false),
        },
    );
};

const cancelCount = async () => {
    if (!summary.value) {
        return;
    }
    const ok = await alerts.confirm(
        '¿Anular el conteo?',
        'Se descarta todo lo escaneado y el stock no cambia.',
        { confirmText: 'Sí, anular', danger: true },
    );
    if (ok) {
        router.post(InventoryCountController.cancel.url(summary.value.id));
    }
};

const start = () =>
    router.post(
        InventoryCountController.store.url(),
        { branch_id: props.branchId },
        { onSuccess: focusCode },
    );

const chooseBranch = (event: Event) =>
    router.get(InventoryCountController.index.url(), {
        branch_id: (event.target as HTMLSelectElement).value,
    });

const signed = (value: number) =>
    value > 0 ? `+${formatInteger(value)}` : formatInteger(value);
const diffClass = (value: number) =>
    value === 0
        ? 'text-muted-foreground'
        : value > 0
          ? 'text-success'
          : 'text-destructive';
</script>

<template>
    <Head title="Conteo de inventario" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <div class="space-y-5">
            <RoutePlate
                as="h1"
                title="Conteo de inventario"
                :subtitle="
                    branchName
                        ? `${branchName}: escanea cada producto y escribe cuántos hay. Al aplicar, el stock queda igual a lo contado.`
                        : 'Escanea cada producto y escribe cuántos hay. Al aplicar, el stock queda igual a lo contado.'
                "
            >
                <div v-if="summary" class="flex flex-wrap gap-2">
                    <Button
                        v-if="view === 'scan'"
                        type="button"
                        :class="touchButton"
                        @click="openReview"
                    >
                        <ClipboardCheck aria-hidden="true" class="size-5" />
                        Revisar y aplicar
                    </Button>
                    <Button
                        v-else
                        type="button"
                        variant="outline"
                        :class="touchButton"
                        @click="backToScan"
                    >
                        <ScanLine aria-hidden="true" class="size-5" />
                        Seguir escaneando
                    </Button>
                </div>
            </RoutePlate>

            <!-- Usuario global: primero la sucursal -->
            <div
                v-if="branchId === null"
                class="max-w-md space-y-2 rounded-lg border p-4"
            >
                <label for="count-branch" :class="labelClass"
                    >¿Qué sucursal vas a contar?</label
                >
                <select
                    id="count-branch"
                    :class="fieldClass"
                    @change="chooseBranch"
                >
                    <option value="">Elige la sucursal</option>
                    <option v-for="b in branches" :key="b.id" :value="b.id">
                        {{ b.name }}
                    </option>
                </select>
            </div>

            <!-- Sin conteo abierto -->
            <section
                v-else-if="!summary"
                class="grid gap-5 lg:grid-cols-[minmax(0,1fr)_minmax(0,22rem)]"
            >
                <div class="space-y-4 rounded-lg border p-5">
                    <h2 class="plate-title text-lg">Cómo funciona</h2>
                    <ol class="space-y-3 text-sm">
                        <li class="flex gap-3">
                            <span
                                class="figure-poster text-2xl leading-none text-brand"
                                >1</span
                            >
                            <span
                                ><strong>Escanea</strong> el producto con la
                                pistola (o la cámara del celular).</span
                            >
                        </li>
                        <li class="flex gap-3">
                            <span
                                class="figure-poster text-2xl leading-none text-brand"
                                >2</span
                            >
                            <span
                                ><strong>Escribe cuántos hay</strong> y presiona
                                Enter. Si está en dos lugares, escanéalo otra
                                vez: se suma.</span
                            >
                        </li>
                        <li class="flex gap-3">
                            <span
                                class="figure-poster text-2xl leading-none text-brand"
                                >3</span
                            >
                            <span
                                >Si el código
                                <strong>no está registrado</strong>, lo creas
                                ahí mismo: casi siempre el nombre ya viene
                                escrito.</span
                            >
                        </li>
                        <li class="flex gap-3">
                            <span
                                class="figure-poster text-2xl leading-none text-brand"
                                >4</span
                            >
                            <span
                                ><strong>Revisa y aplica</strong>: el stock
                                queda igual a lo contado y las diferencias
                                quedan en el kardex.</span
                            >
                        </li>
                    </ol>
                    <p class="text-sm text-muted-foreground">
                        Pueden contar varias personas a la vez, cada una en su
                        pasillo: todo va al mismo conteo. Puedes seguir
                        vendiendo mientras cuentas.
                    </p>
                    <Button type="button" :class="touchButton" @click="start">
                        <ScanLine aria-hidden="true" class="size-5" />
                        Empezar conteo
                    </Button>
                </div>

                <div class="rounded-lg border">
                    <h2 class="border-b px-4 py-3 font-semibold">
                        Conteos anteriores
                    </h2>
                    <p
                        v-if="history.length === 0"
                        class="px-4 py-6 text-sm text-muted-foreground"
                    >
                        Todavía no hay conteos.
                    </p>
                    <ul v-else class="divide-y">
                        <li
                            v-for="h in history"
                            :key="h.id"
                            class="flex items-center justify-between gap-3 px-4 py-3 text-sm"
                        >
                            <span>
                                <span class="font-semibold">#{{ h.id }}</span>
                                <span class="text-muted-foreground">
                                    ·
                                    {{
                                        h.closed_at
                                            ? new Date(
                                                  h.closed_at,
                                              ).toLocaleDateString('es-PE', {
                                                  day: '2-digit',
                                                  month: 'short',
                                              })
                                            : ''
                                    }}
                                    · {{ h.started_by }}</span
                                >
                            </span>
                            <span
                                :class="
                                    h.status === 'applied'
                                        ? 'text-success'
                                        : 'text-muted-foreground'
                                "
                            >
                                {{ h.status_label
                                }}<template v-if="h.status === 'applied'">
                                    ·
                                    {{ formatInteger(h.adjusted_products) }}
                                    {{
                                        h.adjusted_products === 1
                                            ? 'ajuste'
                                            : 'ajustes'
                                    }}</template
                                >
                            </span>
                        </li>
                    </ul>
                </div>
            </section>

            <template v-else>
                <!-- Avance -->
                <div class="rounded-lg border p-4">
                    <div
                        class="flex flex-wrap items-baseline justify-between gap-2"
                    >
                        <p>
                            <span class="figure-poster text-3xl tabular-nums">{{
                                formatInteger(summary.counted_products)
                            }}</span>
                            <span class="text-muted-foreground">
                                de
                                {{ formatInteger(summary.catalog_products) }}
                                productos contados</span
                            >
                        </p>
                        <p class="text-sm text-muted-foreground">
                            {{ formatInteger(summary.counted_units) }} unidades
                            ·
                            <button
                                type="button"
                                class="underline-offset-4 hover:underline"
                                @click="cancelCount"
                            >
                                Anular conteo
                            </button>
                        </p>
                    </div>
                    <div
                        class="mt-3 h-2.5 overflow-hidden rounded-full bg-muted"
                        role="progressbar"
                        :aria-valuenow="summary.counted_products"
                        aria-valuemin="0"
                        :aria-valuemax="summary.catalog_products"
                        aria-label="Productos contados"
                    >
                        <div
                            class="h-full rounded-full bg-brand transition-[width]"
                            :style="{ width: `${progress}%` }"
                        />
                    </div>
                </div>

                <!-- ESCANEAR -->
                <div
                    v-if="view === 'scan'"
                    class="grid gap-5 lg:grid-cols-[minmax(0,1fr)_minmax(0,24rem)]"
                >
                    <div class="space-y-4">
                        <fieldset
                            class="flex flex-wrap gap-2"
                            aria-label="Cómo cuentas"
                        >
                            <label
                                v-for="option in [
                                    {
                                        id: 'quantity',
                                        label: 'Escaneo y escribo cuántos hay',
                                    },
                                    { id: 'one', label: 'Cada escaneo suma 1' },
                                ]"
                                :key="option.id"
                                class="flex min-h-11 cursor-pointer items-center gap-2 rounded-lg border px-3 text-sm font-semibold"
                                :class="
                                    mode === option.id
                                        ? 'border-brand bg-brand/5'
                                        : 'border-border'
                                "
                            >
                                <input
                                    v-model="mode"
                                    type="radio"
                                    name="count-mode"
                                    :value="option.id"
                                    class="size-4 accent-[var(--brand)]"
                                    @change="focusCode"
                                />
                                {{ option.label }}
                            </label>
                        </fieldset>

                        <form
                            class="grid gap-3 sm:grid-cols-[minmax(0,1fr)_9rem]"
                            @submit.prevent
                        >
                            <div class="grid gap-1.5">
                                <label for="scan-code" :class="labelClass"
                                    >Código de barras</label
                                >
                                <div class="relative">
                                    <Barcode
                                        aria-hidden="true"
                                        class="pointer-events-none absolute top-1/2 left-3 size-5 -translate-y-1/2 text-muted-foreground"
                                    />
                                    <input
                                        id="scan-code"
                                        ref="codeInput"
                                        v-model="code"
                                        type="text"
                                        inputmode="numeric"
                                        autocomplete="off"
                                        autocapitalize="off"
                                        spellcheck="false"
                                        placeholder="Escanea aquí"
                                        :disabled="busy || newProduct.open"
                                        :class="[
                                            fieldClass,
                                            'h-14 pl-11 font-mono text-xl sm:text-xl',
                                        ]"
                                        @keydown.enter.prevent="onCodeEnter"
                                    />
                                </div>
                            </div>
                            <div
                                v-if="mode === 'quantity'"
                                class="grid gap-1.5"
                            >
                                <label for="scan-quantity" :class="labelClass"
                                    >Cuántos hay</label
                                >
                                <input
                                    id="scan-quantity"
                                    ref="quantityInput"
                                    v-model="quantity"
                                    type="number"
                                    inputmode="numeric"
                                    min="1"
                                    placeholder="0"
                                    :disabled="!pendingCode || busy"
                                    :class="[
                                        fieldClass,
                                        'h-14 text-right text-xl tabular-nums sm:text-xl',
                                    ]"
                                    @keydown.enter.prevent="onQuantityEnter"
                                    @keydown.esc="
                                        ((pendingCode = null), focusCode())
                                    "
                                />
                            </div>
                        </form>
                        <p class="text-sm text-muted-foreground">
                            <template v-if="pendingCode"
                                >Código
                                <span class="font-mono">{{ pendingCode }}</span
                                >: escribe cuántos hay y Enter (Esc para
                                cancelar).</template
                            >
                            <template v-else
                                >Atajo:
                                <span class="font-mono">24*7750182002363</span>
                                cuenta 24 de una vez.</template
                            >
                        </p>
                        <CameraScanner @scan="onCamera" />
                        <p
                            v-if="scanError"
                            class="flex items-center gap-2 rounded-md bg-destructive/10 px-3 py-2 text-sm font-semibold text-destructive"
                            role="alert"
                        >
                            <CircleAlert
                                aria-hidden="true"
                                class="size-4 shrink-0"
                            />{{ scanError }}
                        </p>

                        <!-- Código nuevo -->
                        <section
                            v-if="newProduct.open"
                            aria-labelledby="new-product-title"
                            class="space-y-4 rounded-lg border-2 border-now p-4"
                        >
                            <div class="flex items-start gap-3">
                                <ImageThumb
                                    v-if="newProduct.suggestion?.image_url"
                                    :src="newProduct.suggestion.image_url"
                                    :alt="newProduct.name"
                                />
                                <div>
                                    <h2
                                        id="new-product-title"
                                        class="font-semibold"
                                    >
                                        Código nuevo:
                                        <span class="font-mono">{{
                                            newProduct.code
                                        }}</span>
                                    </h2>
                                    <p class="text-sm text-muted-foreground">
                                        <template v-if="!newProduct.valid"
                                            >El código no parece válido: vuelve
                                            a escanearlo antes de
                                            crearlo.</template
                                        >
                                        <template
                                            v-else-if="newProduct.suggestion"
                                            >Nombre sugerido por su código de
                                            barras: revísalo y pon el
                                            precio.</template
                                        >
                                        <template v-else
                                            >No lo encontramos en el catálogo
                                            público: escribe el
                                            nombre.</template
                                        >
                                    </p>
                                </div>
                            </div>

                            <SameProductHint
                                v-if="
                                    newProduct.valid &&
                                    (newProduct.similar.length > 0 ||
                                        canEditProducts)
                                "
                                :code="newProduct.code"
                                :suggested-name="newProduct.suggestion?.name"
                                :similar="newProduct.similar"
                                @attached="onSameProduct"
                                @copy="copyFrom"
                            />

                            <p v-if="!canCreateProducts" class="text-sm">
                                Tu usuario no puede crear productos. Anota el
                                código y pide a un administrador que lo
                                registre.
                            </p>
                            <form
                                v-else
                                class="grid gap-3 sm:grid-cols-2"
                                @submit.prevent="createProduct"
                            >
                                <div class="grid gap-1.5 sm:col-span-2">
                                    <label for="new-name" :class="labelClass"
                                        >Nombre</label
                                    >
                                    <input
                                        id="new-name"
                                        ref="nameInput"
                                        v-model="newProduct.name"
                                        maxlength="255"
                                        :class="fieldClass"
                                        :aria-invalid="
                                            !!newProduct.errors.name ||
                                            undefined
                                        "
                                    />
                                    <InputError
                                        :message="
                                            newProduct.errors.name ||
                                            newProduct.errors.code
                                        "
                                    />
                                </div>
                                <div class="grid gap-1.5">
                                    <label for="new-price" :class="labelClass"
                                        >Precio de venta (S/)</label
                                    >
                                    <input
                                        id="new-price"
                                        ref="priceInput"
                                        v-model="newProduct.unit_price"
                                        type="number"
                                        inputmode="decimal"
                                        min="0"
                                        step="0.1"
                                        :class="[
                                            fieldClass,
                                            'text-right tabular-nums',
                                        ]"
                                        :aria-invalid="
                                            !!newProduct.errors.unit_price ||
                                            undefined
                                        "
                                    />
                                    <InputError
                                        :message="newProduct.errors.unit_price"
                                    />
                                    <p class="text-xs text-muted-foreground">
                                        Con 0 queda inactivo hasta que le pongas
                                        precio.
                                    </p>
                                </div>
                                <div class="grid gap-1.5">
                                    <label for="new-counted" :class="labelClass"
                                        >Cuántos hay</label
                                    >
                                    <input
                                        id="new-counted"
                                        v-model="newProduct.counted"
                                        type="number"
                                        inputmode="numeric"
                                        min="0"
                                        :class="[
                                            fieldClass,
                                            'text-right tabular-nums',
                                        ]"
                                    />
                                    <InputError
                                        :message="newProduct.errors.counted"
                                    />
                                </div>
                                <div class="grid gap-1.5">
                                    <label
                                        for="new-category"
                                        :class="labelClass"
                                        >Categoría
                                        <span
                                            class="font-normal text-muted-foreground"
                                            >(opcional)</span
                                        ></label
                                    >
                                    <select
                                        id="new-category"
                                        v-model="newProduct.id_categories"
                                        :class="fieldClass"
                                    >
                                        <option value="">General</option>
                                        <option
                                            v-for="c in categories"
                                            :key="c.id"
                                            :value="c.id"
                                        >
                                            {{ c.name }}
                                        </option>
                                    </select>
                                </div>
                                <label
                                    v-if="newProduct.suggestion?.image_url"
                                    class="flex min-h-11 items-center gap-2 self-end text-sm"
                                >
                                    <input
                                        v-model="newProduct.useImage"
                                        type="checkbox"
                                        class="size-4 accent-[var(--brand)]"
                                    />
                                    Usar la foto sugerida
                                </label>
                                <div class="flex flex-wrap gap-2 sm:col-span-2">
                                    <Button
                                        type="submit"
                                        :class="touchButton"
                                        :disabled="newProduct.saving"
                                    >
                                        <PackagePlus
                                            aria-hidden="true"
                                            class="size-5"
                                        />
                                        {{
                                            newProduct.saving
                                                ? 'Creando…'
                                                : 'Crear y contar'
                                        }}
                                    </Button>
                                    <Button
                                        type="button"
                                        variant="outline"
                                        :class="touchButton"
                                        @click="closeNewProduct"
                                        >Omitir</Button
                                    >
                                </div>
                            </form>
                        </section>

                        <!-- Último escaneo -->
                        <section
                            v-else-if="last"
                            aria-live="polite"
                            class="flex items-center gap-4 rounded-lg border-2 border-success/60 bg-success/5 p-4"
                        >
                            <ImageThumb
                                :src="last.product.image"
                                :alt="last.product.name"
                            />
                            <div class="min-w-0 flex-1">
                                <p
                                    class="flex items-center gap-1.5 text-sm font-semibold text-success"
                                >
                                    <CircleCheck
                                        aria-hidden="true"
                                        class="size-4"
                                    />
                                    {{
                                        last.status === 'created'
                                            ? 'Creado y contado'
                                            : `+${formatInteger(last.added)}`
                                    }}
                                </p>
                                <p class="truncate text-lg font-semibold">
                                    {{ last.product.name }}
                                </p>
                                <p class="text-sm text-muted-foreground">
                                    Sistema: {{ formatInteger(last.system) }} ·
                                    <span :class="diffClass(last.difference)"
                                        >diferencia
                                        {{ signed(last.difference) }}</span
                                    >
                                </p>
                            </div>
                            <p class="text-right">
                                <span
                                    class="figure-poster block text-4xl tabular-nums"
                                    >{{ formatInteger(last.counted) }}</span
                                >
                                <span class="text-xs text-muted-foreground"
                                    >contados</span
                                >
                            </p>
                        </section>
                    </div>

                    <!-- Recientes -->
                    <aside
                        class="rounded-lg border"
                        aria-labelledby="recent-title"
                    >
                        <h2
                            id="recent-title"
                            class="border-b px-4 py-3 font-semibold"
                        >
                            Lo último que contaste
                        </h2>
                        <p
                            v-if="recent.length === 0"
                            class="px-4 py-6 text-sm text-muted-foreground"
                        >
                            Aquí verás cada producto que escanees, para
                            corregirlo si te equivocas.
                        </p>
                        <ul v-else class="divide-y">
                            <li
                                v-for="r in recent"
                                :key="r.product.id"
                                class="px-4 py-2.5"
                            >
                                <div
                                    class="flex items-center justify-between gap-3"
                                >
                                    <div class="min-w-0">
                                        <p
                                            class="truncate text-sm font-semibold"
                                        >
                                            {{ r.product.name }}
                                        </p>
                                        <p
                                            class="text-xs text-muted-foreground"
                                        >
                                            {{ r.at }} · sistema
                                            {{ formatInteger(r.system) }}
                                        </p>
                                    </div>
                                    <form
                                        v-if="correcting === r.product.id"
                                        class="flex items-center gap-1"
                                        @submit.prevent="saveCorrection(r)"
                                    >
                                        <input
                                            v-model="correction"
                                            type="number"
                                            min="0"
                                            inputmode="numeric"
                                            aria-label="Total contado"
                                            class="h-9 w-20 rounded-md border px-2 text-right tabular-nums"
                                        />
                                        <Button type="submit" size="sm"
                                            >OK</Button
                                        >
                                    </form>
                                    <button
                                        v-else
                                        type="button"
                                        class="flex min-h-9 items-center gap-1 rounded-md px-2 text-right hover:bg-accent"
                                        :aria-label="`Corregir ${r.product.name}: ${r.counted} contados`"
                                        @click="startCorrection(r)"
                                    >
                                        <span
                                            class="text-lg font-semibold tabular-nums"
                                            >{{
                                                formatInteger(r.counted)
                                            }}</span
                                        >
                                        <Undo2
                                            aria-hidden="true"
                                            class="size-4 text-muted-foreground"
                                        />
                                    </button>
                                </div>
                            </li>
                        </ul>
                    </aside>
                </div>

                <!-- REVISAR Y APLICAR -->
                <div v-else class="space-y-4">
                    <div class="grid gap-3 sm:grid-cols-3">
                        <div class="rounded-lg border p-4">
                            <p class="text-sm text-muted-foreground">
                                Contados
                            </p>
                            <p class="figure-poster text-3xl tabular-nums">
                                {{ formatInteger(summary.counted_products) }}
                            </p>
                        </div>
                        <div class="rounded-lg border p-4">
                            <p class="text-sm text-muted-foreground">
                                Con diferencia
                            </p>
                            <p
                                class="figure-poster text-3xl tabular-nums"
                                :class="
                                    summary.with_difference
                                        ? 'text-destructive'
                                        : ''
                                "
                            >
                                {{ formatInteger(summary.with_difference) }}
                            </p>
                        </div>
                        <div class="rounded-lg border p-4">
                            <p class="text-sm text-muted-foreground">
                                Sin contar
                            </p>
                            <p class="figure-poster text-3xl tabular-nums">
                                {{ formatInteger(missing) }}
                            </p>
                        </div>
                    </div>

                    <div class="rounded-lg border">
                        <div
                            class="flex flex-wrap items-center gap-2 border-b px-4 py-3"
                        >
                            <button
                                v-for="f in [
                                    { id: 'diff', label: 'Con diferencia' },
                                    { id: 'all', label: 'Todos' },
                                ]"
                                :key="f.id"
                                type="button"
                                class="min-h-9 rounded-full border px-3 text-sm font-semibold"
                                :class="
                                    reviewFilter === f.id
                                        ? 'border-brand bg-brand/10'
                                        : 'border-border'
                                "
                                :aria-pressed="reviewFilter === f.id"
                                @click="reviewFilter = f.id as 'diff' | 'all'"
                            >
                                {{ f.label }}
                            </button>
                        </div>
                        <p
                            v-if="reviewLoading"
                            class="px-4 py-6 text-sm text-muted-foreground"
                        >
                            Cargando…
                        </p>
                        <p
                            v-else-if="shownLines.length === 0"
                            class="px-4 py-6 text-sm text-muted-foreground"
                        >
                            {{
                                reviewFilter === 'diff'
                                    ? 'Ningún producto contado tiene diferencia con el sistema.'
                                    : 'Todavía no se contó ningún producto.'
                            }}
                        </p>
                        <div v-else class="overflow-x-auto">
                            <table class="w-full text-sm">
                                <thead class="text-left text-muted-foreground">
                                    <tr>
                                        <th class="px-4 py-2 font-semibold">
                                            Producto
                                        </th>
                                        <th
                                            class="px-4 py-2 text-right font-semibold"
                                        >
                                            Sistema
                                        </th>
                                        <th
                                            class="px-4 py-2 text-right font-semibold"
                                        >
                                            Contado
                                        </th>
                                        <th
                                            class="px-4 py-2 text-right font-semibold"
                                        >
                                            Diferencia
                                        </th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y">
                                    <tr
                                        v-for="l in shownLines"
                                        :key="l.product.id"
                                    >
                                        <td class="px-4 py-2">
                                            <p class="font-semibold">
                                                {{ l.product.name }}
                                            </p>
                                            <p
                                                class="font-mono text-xs text-muted-foreground"
                                            >
                                                {{ l.product.code }}
                                            </p>
                                        </td>
                                        <td
                                            class="px-4 py-2 text-right tabular-nums"
                                        >
                                            {{ formatInteger(l.system) }}
                                        </td>
                                        <td class="px-4 py-2 text-right">
                                            <form
                                                v-if="
                                                    correcting === l.product.id
                                                "
                                                class="flex justify-end gap-1"
                                                @submit.prevent="
                                                    saveCorrection(l)
                                                "
                                            >
                                                <input
                                                    v-model="correction"
                                                    type="number"
                                                    min="0"
                                                    aria-label="Total contado"
                                                    class="h-9 w-20 rounded-md border px-2 text-right tabular-nums"
                                                />
                                                <Button type="submit" size="sm"
                                                    >OK</Button
                                                >
                                            </form>
                                            <button
                                                v-else
                                                type="button"
                                                class="rounded-md px-2 py-1 font-semibold tabular-nums hover:bg-accent"
                                                :aria-label="`Corregir ${l.product.name}`"
                                                @click="startCorrection(l)"
                                            >
                                                {{ formatInteger(l.counted) }}
                                            </button>
                                        </td>
                                        <td
                                            class="px-4 py-2 text-right font-semibold tabular-nums"
                                            :class="diffClass(l.difference)"
                                        >
                                            {{ signed(l.difference) }}
                                        </td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                    </div>

                    <fieldset class="space-y-2 rounded-lg border p-4">
                        <legend class="px-1 font-semibold">
                            Lo que no escaneaste ({{ formatInteger(missing) }})
                        </legend>
                        <label
                            class="flex min-h-11 cursor-pointer items-start gap-3 text-sm"
                        >
                            <input
                                v-model="uncounted"
                                type="radio"
                                value="keep"
                                class="mt-1 size-4 accent-[var(--brand)]"
                            />
                            <span
                                ><strong>Dejar su stock como está.</strong> Para
                                contar solo una parte (un pasillo, una
                                categoría).</span
                            >
                        </label>
                        <label
                            class="flex min-h-11 cursor-pointer items-start gap-3 text-sm"
                        >
                            <input
                                v-model="uncounted"
                                type="radio"
                                value="zero"
                                class="mt-1 size-4 accent-[var(--brand)]"
                            />
                            <span
                                ><strong>Ponerlo en 0.</strong> Solo si contaste
                                toda la tienda: lo que no escaneaste no
                                está.</span
                            >
                        </label>
                        <Button
                            type="button"
                            :class="[touchButton, 'mt-2']"
                            :disabled="
                                applying || summary.counted_products === 0
                            "
                            @click="apply"
                        >
                            <ClipboardCheck aria-hidden="true" class="size-5" />
                            {{ applying ? 'Aplicando…' : 'Aplicar conteo' }}
                        </Button>
                    </fieldset>
                </div>
            </template>
        </div>
    </AppLayout>
</template>
