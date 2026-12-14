<script setup lang="ts">
import axios from 'axios';
import {
    Banknote,
    CircleCheck,
    CreditCard,
    QrCode,
    Search,
    Smartphone,
    Split,
    TriangleAlert,
    UserRound,
    X,
} from 'lucide-vue-next';
import { computed, nextTick, ref, watch } from 'vue';
import type { Component } from 'vue';
import CustomerController from '@/actions/App/Http/Controllers/CustomerController';
import SaleController from '@/actions/App/Http/Controllers/SaleController';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogTitle,
} from '@/components/ui/dialog';
import { Spinner } from '@/components/ui/spinner';
import { useAlerts } from '@/composables/useAlerts';
import PosKey from './PosKey.vue';
import PosSplitPayment from './PosSplitPayment.vue';
import {
    amount,
    toneText,
    type PaymentMethod,
    type PosCartItem,
    type PosCustomer,
} from './types';

/**
 * Cobro de la venta: cómo paga (botones grandes), vuelto si paga en efectivo, comprobante y cliente
 * por DNI/RUC. Los precios y el total final los decide el servidor (CreatePosSale); aquí solo se envían
 * productos y cantidades.
 */
const props = defineProps<{
    items: PosCartItem[];
    total: number;
    branchId: number | null;
    customers: PosCustomer[];
    showIgv?: boolean;
}>();

const open = defineModel<boolean>('open', { required: true });

const emit = defineEmits<{
    sold: [saleId: number];
    settled: [];
}>();

const alerts = useAlerts();
const IGV_RATE = 0.18;

const methods: {
    value: PaymentMethod;
    label: string;
    icon: Component;
    key: string;
}[] = [
    { value: 'cash', label: 'Efectivo', icon: Banknote, key: '1' },
    { value: 'card', label: 'Tarjeta', icon: CreditCard, key: '2' },
    { value: 'yape', label: 'Yape', icon: Smartphone, key: '3' },
    { value: 'plin', label: 'Plin', icon: QrCode, key: '4' },
];

const paymentMethod = ref<PaymentMethod>('cash');
const voucher = ref<'ticket' | 'invoice'>('ticket');
const tendered = ref<number | ''>('');
// Pago dividido: una parte con paymentMethod y el resto con secondMethod (docs/04 §16).
const isSplit = ref(false);
const firstAmount = ref<number | ''>('');
const secondMethod = ref<PaymentMethod>('cash');
const splitPanel = ref<InstanceType<typeof PosSplitPayment> | null>(null);
const tenderedInput = ref<HTMLInputElement | null>(null);

// Copia local: los clientes buscados o creados en caja se recuerdan durante el turno.
const customerList = ref<PosCustomer[]>([...props.customers]);
const customerDni = ref('');
const selectedCustomer = ref<PosCustomer | null>(null);
const isSearchingCustomer = ref(false);
const customerError = ref('');
/** Aviso de SUNAT del RUC buscado (de baja, no habido…): se puede vender, pero la factura no conviene. */
const sunatWarning = ref<string | null>(null);
const isManualCustomer = ref(false);
const isSavingCustomer = ref(false);
const manualCustomerData = ref({ name: '', last_name: '', address: '' });
const isProcessingSale = ref(false);

// --- Pago dividido ---
const restAmount = computed(() => {
    if (firstAmount.value === '') return null;
    // En céntimos: el resto es exacto y las dos partes suman el total.
    const first = Math.round(Number(firstAmount.value) * 100);
    const rest = Math.round(props.total * 100) - first;

    return first > 0 && rest > 0 ? rest / 100 : null;
});
const splitPayments = computed<{ method: PaymentMethod; amount: number }[]>(
    () =>
        isSplit.value && restAmount.value !== null
            ? [
                  {
                      method: paymentMethod.value,
                      amount: Math.round(Number(firstAmount.value) * 100) / 100,
                  },
                  { method: secondMethod.value, amount: restAmount.value },
              ]
            : [],
);
const splitPending = computed(
    () => isSplit.value && splitPayments.value.length === 0,
);
/** Lo que entra en efectivo: todo, la parte en efectivo o nada. El vuelto se calcula sobre esto. */
const cashDue = computed(() => {
    if (!isSplit.value) {
        return paymentMethod.value === 'cash' ? props.total : 0;
    }

    return splitPayments.value.find((p) => p.method === 'cash')?.amount ?? 0;
});

// --- Vuelto (solo en pantalla: el servidor no lo necesita) ---
const change = computed(() =>
    tendered.value === '' ? null : Number(tendered.value) - cashDue.value,
);
const shortfall = computed(
    () => cashDue.value > 0 && change.value !== null && change.value < -0.001,
);
const quickAmounts = computed(() =>
    [10, 20, 50, 100, 200].filter((bill) => bill > cashDue.value).slice(0, 3),
);

const methodHint = computed(() => {
    const parts = isSplit.value
        ? splitPayments.value
        : [{ method: paymentMethod.value, amount: props.total }];

    return parts
        .map((part) => {
            const due = `S/ ${amount(part.amount)}`;

            return {
                cash: '',
                card: `Cobra ${due} en el POS de tarjeta y espera el voucher aprobado.`,
                yape: `Pide al cliente que yapee ${due}. Confirma cuando veas el aviso en tu celular.`,
                plin: `Pide al cliente que plinee ${due}. Confirma cuando veas el aviso en tu celular.`,
            }[part.method];
        })
        .filter(Boolean)
        .join(' ');
});

const isFinePointer = () =>
    typeof window !== 'undefined' &&
    window.matchMedia('(pointer: fine)').matches;

const focusTendered = () => {
    void nextTick(() => {
        if (isSplit.value) {
            if (isFinePointer()) splitPanel.value?.focus();
        } else if (paymentMethod.value === 'cash' && isFinePointer()) {
            tenderedInput.value?.focus();
        }
    });
};

const selectMethod = (method: PaymentMethod) => {
    paymentMethod.value = method;
    if (secondMethod.value === method) {
        secondMethod.value = method === 'cash' ? 'yape' : 'cash';
    }
    focusTendered();
};

const toggleSplit = () => {
    isSplit.value = !isSplit.value;
    firstAmount.value = '';
    tendered.value = '';
    selectMethod(paymentMethod.value);
};

const resetCheckout = () => {
    paymentMethod.value = 'cash';
    voucher.value = 'ticket';
    tendered.value = '';
    isSplit.value = false;
    firstAmount.value = '';
    secondMethod.value = 'cash';
    selectedCustomer.value = null;
    customerDni.value = '';
    customerError.value = '';
    sunatWarning.value = null;
    isManualCustomer.value = false;
    manualCustomerData.value = { name: '', last_name: '', address: '' };
};

watch(open, (isOpen) => {
    if (!isOpen && !isProcessingSale.value) {
        resetCheckout();
    }
});

const onOpenAutoFocus = (event: Event) => {
    // En el celular no se abre el teclado solo; en la PC el cursor espera el monto que entrega el cliente.
    event.preventDefault();
    focusTendered();
};

const isTypingTarget = (target: EventTarget | null) =>
    target instanceof HTMLElement &&
    (target.tagName === 'INPUT' || target.tagName === 'TEXTAREA');

const onKeydown = (event: KeyboardEvent) => {
    if (event.key === 'F9') {
        event.preventDefault();
        void submitSale();

        return;
    }
    if (isTypingTarget(event.target)) {
        return;
    }
    if (event.key === '5') {
        event.preventDefault();
        toggleSplit();

        return;
    }
    const method = methods.find((m) => m.key === event.key);
    if (method) {
        event.preventDefault();
        selectMethod(method.value);
    }
};

// --- Cliente ---
const clearCustomer = () => {
    selectedCustomer.value = null;
    customerDni.value = '';
    customerError.value = '';
    isManualCustomer.value = false;
};

const searchCustomer = async () => {
    if (!customerDni.value) return;

    customerError.value = '';
    sunatWarning.value = null;
    isManualCustomer.value = false;

    const known = customerList.value.find((c) => c.dni === customerDni.value);
    if (known) {
        selectedCustomer.value = known;

        return;
    }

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
            sunatWarning.value = response.data.sunat?.warning ?? null;
            if (!customerList.value.find((c) => c.dni === response.data.dni)) {
                customerList.value.push(response.data);
            }
        } else {
            customerError.value =
                response.data.message ||
                'No encontramos ese documento. Escribe los datos del cliente.';
            isManualCustomer.value = true;
            selectedCustomer.value = null;
        }
    } catch (e: unknown) {
        const status = axios.isAxiosError(e) ? e.response?.status : undefined;
        const message = axios.isAxiosError(e)
            ? e.response?.data?.message
            : undefined;
        customerError.value =
            status === 429
                ? 'Muchas búsquedas seguidas. Espera un minuto o escribe los datos.'
                : message ||
                  'Sin conexión con RENIEC/SUNAT. Escribe los datos.';
        isManualCustomer.value = true;
        selectedCustomer.value = null;
    } finally {
        isSearchingCustomer.value = false;
    }
};

const saveManualCustomer = async () => {
    if (!manualCustomerData.value.name) {
        customerError.value = 'Escribe el nombre o la razón social.';

        return;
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

        const response = await axios.post(
            CustomerController.store.url(),
            payload,
            { headers: { Accept: 'application/json' } },
        );

        if (response.data.success) {
            selectedCustomer.value = response.data.customer;
            customerList.value.push(response.data.customer);
            isManualCustomer.value = false;
            customerError.value = '';
        }
    } catch (e: unknown) {
        const message = axios.isAxiosError(e)
            ? e.response?.data?.message
            : undefined;
        void alerts.error(
            'No se guardó el cliente',
            message || 'Revisa los datos e inténtalo otra vez.',
        );
    } finally {
        isSavingCustomer.value = false;
    }
};

// --- Venta ---
const submitSale = async () => {
    if (isProcessingSale.value || props.items.length === 0) return;

    if (splitPending.value) {
        splitPanel.value?.focus();

        return;
    }

    if (shortfall.value) {
        tenderedInput.value?.focus();

        return;
    }

    if (!selectedCustomer.value && voucher.value === 'invoice') {
        customerError.value = 'Para factura, busca primero el RUC del cliente.';

        return;
    }

    // Sin cliente elegido, la venta va al cliente genérico (consumidor final).
    const finalCustomerId =
        selectedCustomer.value?.id && selectedCustomer.value.id !== -1
            ? selectedCustomer.value.id
            : (customerList.value[0]?.id ?? null);

    if (!finalCustomerId) {
        void alerts.error(
            'Falta el cliente genérico',
            'La tienda no tiene «consumidor final». Pide al administrador que lo cree.',
        );

        return;
    }

    const payload = {
        id_customers: finalCustomerId.toString(),
        igv: IGV_RATE,
        payment_method: paymentMethod.value,
        // Cuánto entra por cada medio; el servidor comprueba que sume el total.
        payments: isSplit.value ? splitPayments.value : null,
        voucher: voucher.value,
        document: '',
        // Sucursal de la venta: el servidor la fija para el personal de sucursal; un usuario global elige.
        branch_id: props.branchId,
        items: props.items.map((item) => ({
            id: item.id,
            quantity: item.cart_quantity,
            presentation_id: item.presentation?.id ?? null,
        })),
    };

    isProcessingSale.value = true;

    try {
        const response = await axios.post(SaleController.store.url(), payload, {
            headers: { Accept: 'application/json' },
        });

        if (response.data.success) {
            emit('sold', Number(response.data.sale_id));
            open.value = false;
            resetCheckout();
        }
    } catch (e: unknown) {
        const message = axios.isAxiosError(e)
            ? e.response?.data?.message
            : undefined;
        void alerts.error(
            'No se registró la venta',
            message || 'Revisa la conexión e inténtalo otra vez.',
        );
    } finally {
        isProcessingSale.value = false;
        emit('settled');
    }
};

const fieldClass =
    'h-12 w-full rounded-md border border-input bg-background px-3 text-base text-foreground placeholder:text-muted-foreground focus-visible:border-ring';
</script>

<template>
    <Dialog v-model:open="open">
        <DialogContent
            :show-close-button="false"
            class="max-h-[92svh] gap-0 overflow-y-auto border-border bg-card p-0 text-card-foreground sm:max-w-2xl"
            @open-auto-focus="onOpenAutoFocus"
            @keydown="onKeydown"
            @interact-outside="isProcessingSale && $event.preventDefault()"
            @escape-key-down="isProcessingSale && $event.preventDefault()"
        >
            <header
                class="flex items-start justify-between gap-4 border-b border-border px-5 pt-5 pb-4 sm:px-6"
            >
                <div class="flex items-stretch gap-3">
                    <span
                        aria-hidden="true"
                        class="w-1.5 shrink-0 rounded-full bg-brand"
                    />
                    <div>
                        <DialogTitle class="plate-title text-2xl"
                            >Cobrar</DialogTitle
                        >
                        <DialogDescription
                            class="mt-1 text-sm text-muted-foreground"
                        >
                            {{ items.length }}
                            {{ items.length === 1 ? 'producto' : 'productos' }}
                            <template v-if="showIgv">· IGV incluido</template>
                        </DialogDescription>
                    </div>
                </div>
                <div class="flex items-start gap-3">
                    <p
                        class="figure-poster text-5xl text-foreground sm:text-6xl"
                    >
                        <span class="mr-1 text-2xl">S/</span>{{ amount(total) }}
                    </p>
                    <button
                        type="button"
                        class="-mt-1 -mr-2 grid size-11 shrink-0 place-items-center rounded-md text-muted-foreground hover:bg-accent hover:text-foreground"
                        aria-label="Cerrar el cobro"
                        :disabled="isProcessingSale"
                        @click="open = false"
                    >
                        <X aria-hidden="true" class="size-5" />
                    </button>
                </div>
            </header>

            <div class="space-y-6 px-5 py-5 sm:px-6">
                <!-- Cómo paga -->
                <fieldset>
                    <legend class="mb-2 text-base font-semibold">
                        ¿Cómo paga?
                    </legend>
                    <div
                        role="radiogroup"
                        aria-label="Medio de pago"
                        class="grid grid-cols-2 gap-2 sm:grid-cols-4"
                    >
                        <button
                            v-for="method in methods"
                            :key="method.value"
                            type="button"
                            role="radio"
                            :aria-checked="paymentMethod === method.value"
                            class="relative flex min-h-20 flex-col items-center justify-center gap-1.5 rounded-lg border-2 px-2 py-3 text-base font-semibold transition-[border-color,background-color] duration-150"
                            :class="
                                paymentMethod === method.value
                                    ? 'border-brand bg-brand text-brand-foreground'
                                    : 'border-border bg-background text-foreground hover:border-brand/60'
                            "
                            @click="selectMethod(method.value)"
                        >
                            <component
                                :is="method.icon"
                                aria-hidden="true"
                                class="size-7"
                            />
                            {{ method.label }}
                            <span class="absolute top-1.5 right-1.5">
                                <PosKey
                                    :tone="
                                        paymentMethod === method.value
                                            ? 'onBrand'
                                            : 'muted'
                                    "
                                    >{{ method.key }}</PosKey
                                >
                            </span>
                        </button>
                    </div>
                    <button
                        type="button"
                        class="mt-2 inline-flex min-h-11 items-center gap-2 rounded-md border border-border px-3 text-sm font-semibold hover:bg-accent"
                        :aria-pressed="isSplit"
                        @click="toggleSplit"
                    >
                        <Split aria-hidden="true" class="size-4" />
                        {{
                            isSplit
                                ? 'Pagar todo con un solo medio'
                                : 'Dividir el pago en dos medios'
                        }}
                        <PosKey>5</PosKey>
                    </button>
                </fieldset>

                <PosSplitPayment
                    v-if="isSplit"
                    ref="splitPanel"
                    v-model:first-amount="firstAmount"
                    v-model:second="secondMethod"
                    :methods="methods"
                    :first="paymentMethod"
                    :rest="restAmount"
                    :total="total"
                    @submit="submitSale"
                />

                <!-- Efectivo: con cuánto paga y vuelto -->
                <div
                    v-if="cashDue > 0"
                    class="grid gap-4 rounded-lg bg-muted p-4 sm:grid-cols-[minmax(0,1fr)_auto] sm:items-end"
                >
                    <div class="space-y-2">
                        <label
                            for="pos-tendered"
                            class="block text-sm font-semibold text-foreground"
                            >{{
                                isSplit
                                    ? `Efectivo recibido para S/ ${amount(cashDue)} (opcional)`
                                    : 'Paga con (opcional)'
                            }}</label
                        >
                        <div class="relative">
                            <span
                                class="pointer-events-none absolute inset-y-0 left-3 grid place-items-center text-lg font-semibold text-muted-foreground"
                                >S/</span
                            >
                            <input
                                id="pos-tendered"
                                ref="tenderedInput"
                                v-model.number="tendered"
                                type="number"
                                inputmode="decimal"
                                min="0"
                                step="0.10"
                                placeholder="0.00"
                                class="h-14 w-full rounded-md border border-input bg-background pr-3 pl-10 text-2xl font-semibold text-foreground tabular-nums placeholder:text-muted-foreground/60 focus-visible:border-ring"
                                @keydown.enter.prevent="submitSale"
                            />
                        </div>
                        <div class="flex flex-wrap gap-2">
                            <button
                                type="button"
                                class="min-h-11 rounded-md border border-border bg-background px-3 text-sm font-semibold hover:bg-accent"
                                @click="tendered = Number(cashDue.toFixed(2))"
                            >
                                Exacto
                            </button>
                            <button
                                v-for="bill in quickAmounts"
                                :key="bill"
                                type="button"
                                class="min-h-11 rounded-md border border-border bg-background px-3 text-sm font-semibold tabular-nums hover:bg-accent"
                                @click="tendered = bill"
                            >
                                S/ {{ bill }}
                            </button>
                        </div>
                    </div>
                    <div class="min-w-44 sm:text-right" aria-live="polite">
                        <template v-if="change === null">
                            <p class="text-sm text-muted-foreground">Vuelto</p>
                            <p
                                class="figure-poster text-4xl text-muted-foreground/60"
                            >
                                —
                            </p>
                        </template>
                        <template v-else-if="shortfall">
                            <p
                                class="flex items-center gap-1 text-sm font-semibold sm:justify-end"
                                :class="toneText.destructive"
                            >
                                <TriangleAlert
                                    aria-hidden="true"
                                    class="size-4"
                                />
                                Falta
                            </p>
                            <p
                                class="figure-poster text-4xl"
                                :class="toneText.destructive"
                            >
                                S/ {{ amount(Math.abs(change)) }}
                            </p>
                        </template>
                        <template v-else>
                            <p
                                class="flex items-center gap-1 text-sm font-semibold sm:justify-end"
                                :class="toneText.success"
                            >
                                <CircleCheck
                                    aria-hidden="true"
                                    class="size-4"
                                />
                                Vuelto
                            </p>
                            <p class="figure-poster text-5xl text-foreground">
                                <span class="mr-1 text-xl">S/</span
                                >{{ amount(change) }}
                            </p>
                        </template>
                    </div>
                </div>
                <p
                    v-if="methodHint"
                    class="flex items-start gap-3 rounded-lg bg-muted p-4 text-base text-foreground"
                >
                    <component
                        :is="
                            isSplit
                                ? Split
                                : methods.find((m) => m.value === paymentMethod)
                                      ?.icon
                        "
                        aria-hidden="true"
                        class="mt-0.5 size-5 shrink-0 text-muted-foreground"
                    />
                    {{ methodHint }}
                </p>

                <!-- Comprobante -->
                <fieldset>
                    <legend class="mb-2 text-base font-semibold">
                        Comprobante
                    </legend>
                    <div
                        role="radiogroup"
                        aria-label="Comprobante"
                        class="inline-grid w-full grid-cols-2 gap-1 rounded-lg bg-muted p-1 sm:w-auto"
                    >
                        <button
                            v-for="option in [
                                { value: 'ticket', label: 'Boleta' },
                                { value: 'invoice', label: 'Factura' },
                            ] as const"
                            :key="option.value"
                            type="button"
                            role="radio"
                            :aria-checked="voucher === option.value"
                            class="min-h-11 rounded-md px-6 text-base font-semibold transition-colors"
                            :class="
                                voucher === option.value
                                    ? 'bg-card text-foreground shadow-[0_1px_3px_color-mix(in_oklch,var(--rail)_25%,transparent)]'
                                    : 'text-muted-foreground hover:text-foreground'
                            "
                            @click="voucher = option.value"
                        >
                            {{ option.label }}
                        </button>
                    </div>
                </fieldset>

                <!-- Cliente -->
                <div class="space-y-2">
                    <label
                        for="pos-customer-doc"
                        class="block text-base font-semibold"
                    >
                        Cliente
                        <span class="font-normal text-muted-foreground">{{
                            voucher === 'invoice'
                                ? '(RUC obligatorio)'
                                : '(opcional: DNI o RUC)'
                        }}</span>
                    </label>

                    <div
                        v-if="selectedCustomer"
                        class="flex min-h-14 items-center gap-3 rounded-lg border border-border bg-background px-3"
                    >
                        <UserRound
                            aria-hidden="true"
                            class="size-5 shrink-0"
                            :class="toneText.success"
                        />
                        <span class="min-w-0 flex-1">
                            <span class="block truncate font-semibold">
                                {{ selectedCustomer.name }}
                                {{
                                    selectedCustomer.last_name === '-'
                                        ? ''
                                        : selectedCustomer.last_name
                                }}
                            </span>
                            <span
                                class="block text-sm text-muted-foreground tabular-nums"
                                >{{ selectedCustomer.dni }}</span
                            >
                        </span>
                        <button
                            type="button"
                            class="min-h-11 rounded-md px-3 text-sm font-semibold text-muted-foreground hover:bg-accent hover:text-foreground"
                            @click="clearCustomer"
                        >
                            Cambiar
                        </button>
                    </div>

                    <div v-else class="flex gap-2">
                        <input
                            id="pos-customer-doc"
                            v-model.trim="customerDni"
                            type="text"
                            inputmode="numeric"
                            maxlength="11"
                            autocomplete="off"
                            placeholder="Sin documento: consumidor final"
                            :class="fieldClass"
                            :aria-invalid="customerError ? true : undefined"
                            :aria-describedby="
                                customerError ? 'pos-customer-error' : undefined
                            "
                            @keydown.enter.prevent="searchCustomer"
                        />
                        <button
                            type="button"
                            class="inline-flex h-12 shrink-0 items-center gap-2 rounded-md border border-border bg-secondary px-4 text-base font-semibold text-secondary-foreground hover:bg-accent disabled:opacity-50"
                            :disabled="isSearchingCustomer || !customerDni"
                            @click="searchCustomer"
                        >
                            <Spinner
                                v-if="isSearchingCustomer"
                                class="size-4"
                            />
                            <Search v-else aria-hidden="true" class="size-4" />
                            {{ isSearchingCustomer ? 'Buscando…' : 'Buscar' }}
                        </button>
                    </div>

                    <p
                        v-if="selectedCustomer && sunatWarning"
                        role="status"
                        class="flex items-start gap-2 text-sm font-medium"
                        :class="toneText.warning"
                    >
                        <TriangleAlert
                            aria-hidden="true"
                            class="mt-0.5 size-4 shrink-0"
                        />
                        {{ sunatWarning }}
                    </p>

                    <p
                        v-if="customerError"
                        id="pos-customer-error"
                        class="text-sm font-medium"
                        :class="toneText.destructive"
                    >
                        {{ customerError }}
                    </p>

                    <div
                        v-if="isManualCustomer && !selectedCustomer"
                        class="grid gap-2 rounded-lg bg-muted p-3 sm:grid-cols-2"
                    >
                        <input
                            v-model="manualCustomerData.name"
                            type="text"
                            :placeholder="
                                customerDni.length === 11
                                    ? 'Razón social'
                                    : 'Nombres'
                            "
                            aria-label="Nombres o razón social"
                            :class="fieldClass"
                        />
                        <input
                            v-if="customerDni.length !== 11"
                            v-model="manualCustomerData.last_name"
                            type="text"
                            placeholder="Apellidos"
                            aria-label="Apellidos"
                            :class="fieldClass"
                        />
                        <input
                            v-model="manualCustomerData.address"
                            type="text"
                            placeholder="Dirección (opcional)"
                            aria-label="Dirección"
                            :class="[
                                fieldClass,
                                customerDni.length === 11
                                    ? ''
                                    : 'sm:col-span-2',
                            ]"
                        />
                        <button
                            type="button"
                            class="inline-flex min-h-12 items-center justify-center gap-2 rounded-md bg-foreground px-4 text-base font-semibold text-background hover:opacity-90 disabled:opacity-50 sm:col-span-2"
                            :disabled="isSavingCustomer"
                            @click="saveManualCustomer"
                        >
                            <Spinner v-if="isSavingCustomer" class="size-4" />
                            {{
                                isSavingCustomer
                                    ? 'Guardando…'
                                    : 'Guardar cliente'
                            }}
                        </button>
                    </div>
                </div>
            </div>

            <footer
                class="sticky bottom-0 flex flex-col-reverse gap-2 border-t border-border bg-card px-5 py-4 sm:flex-row sm:items-center sm:justify-end sm:px-6"
            >
                <button
                    type="button"
                    class="inline-flex min-h-12 items-center justify-center gap-2 rounded-md px-5 text-base font-semibold text-muted-foreground hover:bg-accent hover:text-foreground"
                    :disabled="isProcessingSale"
                    @click="open = false"
                >
                    Volver al ticket
                    <PosKey class="hidden sm:inline-flex">Esc</PosKey>
                </button>
                <button
                    type="button"
                    class="inline-flex min-h-14 items-center justify-center gap-3 rounded-lg bg-brand px-6 text-brand-foreground transition-[filter] hover:brightness-110 disabled:cursor-not-allowed disabled:opacity-50 sm:min-w-72"
                    :disabled="isProcessingSale || shortfall || splitPending"
                    @click="submitSale"
                >
                    <Spinner v-if="isProcessingSale" class="size-5" />
                    <span class="plate-title text-2xl">
                        {{
                            isProcessingSale
                                ? 'Registrando…'
                                : `Cobrar S/ ${amount(total)}`
                        }}
                    </span>
                    <PosKey v-if="!isProcessingSale" tone="onBrand">F9</PosKey>
                </button>
            </footer>
        </DialogContent>
    </Dialog>
</template>
