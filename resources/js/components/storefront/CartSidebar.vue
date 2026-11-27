<script setup lang="ts">
import {
    ArrowRight,
    ChevronLeft,
    CircleCheck,
    ImageOff,
    LoaderCircle,
    LocateFixed,
    Minus,
    Plus,
    ShoppingBag,
    Store,
    Trash2,
    Truck,
    Upload,
    X,
} from 'lucide-vue-next';
import {
    DialogClose,
    DialogContent,
    DialogDescription,
    DialogOverlay,
    DialogPortal,
    DialogRoot,
    DialogTitle,
} from 'reka-ui';
import { computed, ref, watch } from 'vue';
import type {
    CartEntry,
    DeliveryConfig,
    OnlinePayments,
    Product,
} from '@/composables/useStorefront';
import { soles } from './format';
import TurnstileWidget from './TurnstileWidget.vue';

type PaymentMethod = 'cash' | 'card' | 'yape' | 'plin' | 'online';

const props = defineProps<{
    cartItems: CartEntry[];
    cartTotal: number;
    cartCount: number;
    checkoutLoading: boolean;
    checkoutMessage: string;
    checkoutError: string;
    paymentMethod: PaymentMethod;
    voucher: 'ticket' | 'invoice';
    document: string;
    customerDni: string;
    customerName: string;
    customerLastName: string;
    customerEmail: string;
    customerAddress: string;
    customerPhone: string;
    deliveryType: 'store' | 'delivery';
    deliveryDistance: number | '';
    operationNumber: string;
    paymentCapture: File | null;
    open: boolean;
    captchaToken: string | null;
    captchaResetKey: number;
    turnstileSiteKey: string | null;
    canLocate: boolean;
    customerLocated: boolean;
    locatingCustomer: boolean;
    locationError: string;
    estimatedDistance: number | null;
    outOfDeliveryZone: boolean;
    deliveryFee: number;
    deliveryConfig: DeliveryConfig;
    // Pago en línea con Culqi, si la tienda lo activó (docs/14).
    onlinePayments?: OnlinePayments;
}>();

const emit = defineEmits<{
    add: [product: Product];
    decrease: [productId: number];
    remove: [productId: number];
    checkout: [];
    'update:paymentMethod': [v: PaymentMethod];
    'update:voucher': [v: 'ticket' | 'invoice'];
    'update:document': [v: string];
    'update:customerDni': [v: string];
    'update:customerName': [v: string];
    'update:customerLastName': [v: string];
    'update:customerEmail': [v: string];
    'update:customerAddress': [v: string];
    'update:customerPhone': [v: string];
    'update:deliveryType': [v: 'store' | 'delivery'];
    'update:deliveryDistance': [v: number | ''];
    'update:operationNumber': [v: string];
    'update:paymentCapture': [v: File | null];
    locate: [];
    'update:captchaToken': [v: string | null];
    close: [];
}>();

const steps = [
    { id: 1, label: 'Carrito' },
    { id: 2, label: 'Entrega y datos' },
    { id: 3, label: 'Pago' },
] as const;
type Step = (typeof steps)[number]['id'];

const step = ref<Step>(1);
const showErrors = ref(false);
const isEmpty = computed(() => props.cartItems.length === 0);
const isDone = computed(() => !!props.checkoutMessage && isEmpty.value);
const requiresPaymentDetails = computed(() =>
    ['yape', 'plin'].includes(props.paymentMethod),
);

const subtotal = computed(() =>
    props.cartItems.reduce(
        (sum, row) => sum + row.quantity * Number(row.product.final_price),
        0,
    ),
);
const savings = computed(() =>
    props.cartItems.reduce(
        (sum, row) =>
            sum +
            row.quantity *
                Math.max(
                    0,
                    Number(row.product.unit_price) -
                        Number(row.product.final_price),
                ),
        0,
    ),
);

const fieldErrors = computed(() => ({
    dni:
        props.customerDni.trim().length === 8
            ? ''
            : 'Escribe los 8 dígitos de tu DNI.',
    name: props.customerName.trim().length >= 2 ? '' : 'Escribe tus nombres.',
    lastName:
        props.customerLastName.trim().length >= 2
            ? ''
            : 'Escribe tus apellidos.',
    email: /^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(props.customerEmail.trim())
        ? ''
        : 'Escribe un correo válido. Ahí te llega tu comprobante.',
    address:
        props.deliveryType === 'delivery' &&
        props.customerAddress.trim().length < 5
            ? 'Escribe la dirección de entrega.'
            : '',
    distance:
        props.deliveryType === 'delivery' &&
        (props.estimatedDistance === null || props.estimatedDistance <= 0)
            ? 'Usa tu ubicación o indica la distancia.'
            : '',
    operation:
        requiresPaymentDetails.value && props.operationNumber.trim().length < 4
            ? 'Escribe el número de operación.'
            : '',
    capture:
        requiresPaymentDetails.value && !props.paymentCapture
            ? 'Sube la captura del pago.'
            : '',
}));

const hasDeliveryAndCustomer = computed(() => {
    const e = fieldErrors.value;
    return (
        !e.dni &&
        !e.name &&
        !e.lastName &&
        !e.email &&
        !e.address &&
        !e.distance &&
        !props.outOfDeliveryZone
    );
});
const hasPaymentInfo = computed(
    () => !fieldErrors.value.operation && !fieldErrors.value.capture,
);
const captchaReady = computed(
    () => !props.turnstileSiteKey || !!props.captchaToken,
);

const canReach = (target: Step): boolean => {
    if (target === 1) return true;
    if (target === 2) return !isEmpty.value;
    return !isEmpty.value && hasDeliveryAndCustomer.value;
};

const goTo = (target: Step) => {
    if (target > step.value) {
        showErrors.value = true;
        if (!canReach(target)) return;
    }
    showErrors.value = false;
    step.value = target;
};

const confirm = () => {
    showErrors.value = true;
    if (!hasPaymentInfo.value || !captchaReady.value || props.checkoutLoading)
        return;
    emit('checkout');
};

const errorFor = (key: keyof typeof fieldErrors.value) =>
    showErrors.value ? fieldErrors.value[key] : '';

/** El carrito se abre desde varios botones: al cerrar, el foco vuelve al que lo abrió. */
let opener: HTMLElement | null = null;
const restoreFocus = (event: Event) => {
    if (opener?.isConnected) {
        event.preventDefault();
        opener.focus();
    }
    opener = null;
};

watch(
    () => props.open,
    (isOpen) => {
        if (isOpen) {
            opener =
                window.document.activeElement instanceof HTMLElement
                    ? window.document.activeElement
                    : null;
            step.value = 1;
            showErrors.value = false;
        }
    },
);

const value = (event: Event) => (event.target as HTMLInputElement).value;
const digits = (event: Event, max: number) =>
    value(event).replace(/\D/g, '').slice(0, max);

const captureName = computed(() => props.paymentCapture?.name ?? '');

const paymentOptions = computed<
    { id: PaymentMethod; label: string; hint: string }[]
>(() => [
    ...(props.onlinePayments?.online
        ? [
              {
                  id: 'online' as const,
                  label: 'Pagar ahora',
                  hint: props.onlinePayments.test_mode
                      ? 'Tarjeta o Yape · modo de prueba'
                      : 'Tarjeta o Yape · seguro con Culqi',
              },
          ]
        : []),
    { id: 'yape', label: 'Yape', hint: 'Sube la captura' },
    { id: 'plin', label: 'Plin', hint: 'Sube la captura' },
    { id: 'cash', label: 'Efectivo', hint: 'Al recibir o recoger' },
    { id: 'card', label: 'Tarjeta', hint: 'Al recibir o recoger' },
]);

const field =
    'h-12 w-full rounded-md border border-input bg-background px-3 text-base text-foreground placeholder:text-muted-foreground focus-visible:border-ring focus-visible:outline-2 focus-visible:outline-offset-0 aria-invalid:border-destructive';
const label = 'mb-1.5 block text-sm font-medium';
const errorText =
    'mt-1 text-sm text-destructive dark:text-[color-mix(in_oklch,var(--destructive)_55%,white)]';
const choice =
    'flex min-h-14 items-center gap-3 rounded-md border px-3 py-2 text-left transition-colors';
const choiceOn = 'border-brand ring-1 ring-brand bg-card';
const choiceOff = 'border-border bg-card hover:bg-secondary';
const primaryButton =
    'inline-flex h-12 flex-1 items-center justify-center gap-2 rounded-md bg-brand px-5 text-base font-semibold text-brand-foreground transition-[filter] hover:brightness-95 disabled:cursor-not-allowed disabled:opacity-50';
</script>

<template>
    <DialogRoot
        :open="open"
        @update:open="(isOpen: boolean) => !isOpen && emit('close')"
    >
        <DialogPortal>
            <DialogOverlay
                class="fixed inset-0 z-50 bg-foreground/40 data-[state=closed]:animate-out data-[state=closed]:fade-out-0 data-[state=open]:animate-in data-[state=open]:fade-in-0 dark:bg-black/60"
            />
            <DialogContent
                @close-auto-focus="restoreFocus"
                class="fixed inset-y-0 right-0 z-50 flex w-full flex-col bg-background text-foreground shadow-xl data-[state=closed]:animate-out data-[state=closed]:slide-out-to-right data-[state=open]:animate-in data-[state=open]:slide-in-from-right sm:max-w-md sm:border-l sm:border-border"
            >
                <header class="border-b border-border px-4 pt-3 pb-3">
                    <div class="flex items-center justify-between gap-3">
                        <DialogTitle class="plate-title text-2xl">
                            {{ isDone ? 'Pedido listo' : 'Tu carrito' }}
                        </DialogTitle>
                        <DialogClose
                            class="-mr-2 flex size-11 items-center justify-center rounded-md hover:bg-secondary"
                            aria-label="Cerrar carrito"
                        >
                            <X class="size-5" aria-hidden="true" />
                        </DialogClose>
                    </div>
                    <DialogDescription class="sr-only">
                        Revisa tus productos y completa tu pedido en tres pasos.
                    </DialogDescription>

                    <ol
                        v-if="!isEmpty && !isDone"
                        class="mt-2 grid grid-cols-3 gap-1.5"
                        aria-label="Pasos del pedido"
                    >
                        <li v-for="s in steps" :key="s.id">
                            <button
                                type="button"
                                class="flex min-h-11 w-full flex-col justify-end gap-1.5 text-left text-xs font-medium disabled:cursor-not-allowed"
                                :class="
                                    step === s.id
                                        ? 'text-foreground'
                                        : 'text-muted-foreground'
                                "
                                :aria-current="
                                    step === s.id ? 'step' : undefined
                                "
                                :disabled="s.id > step && !canReach(s.id)"
                                @click="goTo(s.id)"
                            >
                                <span>{{ s.id }}. {{ s.label }}</span>
                                <span
                                    class="h-1 w-full rounded-full transition-colors duration-300"
                                    :class="
                                        s.id <= step ? 'bg-brand' : 'bg-muted'
                                    "
                                    aria-hidden="true"
                                />
                            </button>
                        </li>
                    </ol>
                </header>

                <!-- Pedido registrado -->
                <section
                    v-if="isDone"
                    class="flex flex-1 flex-col items-center justify-center gap-4 px-6 text-center"
                    role="status"
                >
                    <CircleCheck
                        class="size-14 text-success"
                        aria-hidden="true"
                    />
                    <p class="text-xl font-semibold">¡Gracias por tu compra!</p>
                    <p class="max-w-xs text-muted-foreground">
                        {{ checkoutMessage }} Te escribiremos si hace falta
                        confirmar algo.
                    </p>
                    <DialogClose
                        class="mt-2 inline-flex h-12 items-center rounded-md bg-brand px-6 font-semibold text-brand-foreground hover:brightness-95"
                    >
                        Seguir comprando
                    </DialogClose>
                </section>

                <!-- Carrito vacío -->
                <section
                    v-else-if="isEmpty"
                    class="flex flex-1 flex-col items-center justify-center gap-3 px-6 text-center"
                >
                    <ShoppingBag
                        class="size-12 text-muted-foreground"
                        aria-hidden="true"
                    />
                    <p class="text-lg font-semibold">Tu carrito está vacío</p>
                    <p class="max-w-xs text-sm text-muted-foreground">
                        Toca “Agregar” en cualquier producto y aparecerá aquí.
                    </p>
                    <DialogClose
                        class="mt-2 inline-flex h-12 items-center rounded-md border border-border px-6 font-semibold hover:bg-secondary"
                    >
                        Ver productos
                    </DialogClose>
                </section>

                <template v-else>
                    <div class="flex-1 overflow-y-auto overscroll-contain">
                        <!-- Paso 1: carrito -->
                        <ul
                            v-if="step === 1"
                            class="divide-y divide-border px-4"
                        >
                            <li
                                v-for="row in cartItems"
                                :key="row.product.id"
                                class="flex gap-3 py-3"
                            >
                                <span
                                    class="flex size-16 shrink-0 items-center justify-center overflow-hidden rounded-md bg-secondary dark:bg-foreground/90"
                                >
                                    <img
                                        v-if="row.product.image"
                                        :src="row.product.image"
                                        alt=""
                                        loading="lazy"
                                        class="h-full w-full object-contain p-1 mix-blend-multiply dark:mix-blend-normal"
                                    />
                                    <ImageOff
                                        v-else
                                        class="size-5 text-muted-foreground dark:text-background/70"
                                        aria-hidden="true"
                                    />
                                </span>
                                <div class="min-w-0 flex-1">
                                    <div class="flex items-start gap-2">
                                        <p
                                            class="line-clamp-2 flex-1 text-sm leading-tight font-medium"
                                        >
                                            {{ row.product.name }}
                                        </p>
                                        <button
                                            type="button"
                                            class="-mt-2 -mr-2 flex size-11 shrink-0 items-center justify-center rounded-md text-muted-foreground hover:bg-secondary hover:text-destructive"
                                            :aria-label="`Eliminar ${row.product.name}`"
                                            @click="
                                                emit('remove', row.product.id)
                                            "
                                        >
                                            <Trash2
                                                class="size-4"
                                                aria-hidden="true"
                                            />
                                        </button>
                                    </div>
                                    <div
                                        class="mt-1 flex items-center justify-between gap-3"
                                    >
                                        <div
                                            class="flex h-11 items-stretch overflow-hidden rounded-md border border-border"
                                            role="group"
                                            :aria-label="`Cantidad de ${row.product.name}`"
                                        >
                                            <button
                                                type="button"
                                                class="flex w-11 items-center justify-center hover:bg-secondary"
                                                :aria-label="`Quitar una unidad de ${row.product.name}`"
                                                @click="
                                                    emit(
                                                        'decrease',
                                                        row.product.id,
                                                    )
                                                "
                                            >
                                                <Minus
                                                    class="size-4"
                                                    aria-hidden="true"
                                                />
                                            </button>
                                            <output
                                                class="flex w-9 items-center justify-center font-semibold tabular-nums"
                                                >{{ row.quantity }}</output
                                            >
                                            <button
                                                type="button"
                                                class="flex w-11 items-center justify-center hover:bg-secondary disabled:opacity-40"
                                                :disabled="
                                                    row.quantity >=
                                                    row.product.max_quantity
                                                "
                                                :aria-label="`Agregar una unidad de ${row.product.name}`"
                                                @click="
                                                    emit('add', row.product)
                                                "
                                            >
                                                <Plus
                                                    class="size-4"
                                                    aria-hidden="true"
                                                />
                                            </button>
                                        </div>
                                        <p
                                            class="text-right font-semibold tabular-nums"
                                        >
                                            {{
                                                soles(
                                                    row.quantity *
                                                        Number(
                                                            row.product
                                                                .final_price,
                                                        ),
                                                )
                                            }}
                                        </p>
                                    </div>
                                    <p
                                        v-if="
                                            row.quantity >=
                                            row.product.max_quantity
                                        "
                                        class="mt-1 text-xs text-muted-foreground"
                                    >
                                        Máximo {{ row.product.max_quantity }}
                                        por pedido.
                                    </p>
                                </div>
                            </li>
                        </ul>

                        <!-- Paso 2: entrega y datos -->
                        <div v-if="step === 2" class="space-y-6 px-4 py-4">
                            <fieldset>
                                <legend class="mb-2 font-semibold">
                                    ¿Cómo recibes tu pedido?
                                </legend>
                                <div class="grid grid-cols-2 gap-2">
                                    <button
                                        type="button"
                                        :class="[
                                            choice,
                                            deliveryType === 'store'
                                                ? choiceOn
                                                : choiceOff,
                                        ]"
                                        :aria-pressed="deliveryType === 'store'"
                                        @click="
                                            emit('update:deliveryType', 'store')
                                        "
                                    >
                                        <Store
                                            class="size-5 shrink-0"
                                            aria-hidden="true"
                                        />
                                        <span class="leading-tight">
                                            <span class="block font-semibold"
                                                >Recojo</span
                                            >
                                            <span
                                                class="text-xs text-muted-foreground"
                                                >Sin costo</span
                                            >
                                        </span>
                                    </button>
                                    <button
                                        type="button"
                                        :class="[
                                            choice,
                                            deliveryType === 'delivery'
                                                ? choiceOn
                                                : choiceOff,
                                        ]"
                                        :aria-pressed="
                                            deliveryType === 'delivery'
                                        "
                                        @click="
                                            emit(
                                                'update:deliveryType',
                                                'delivery',
                                            )
                                        "
                                    >
                                        <Truck
                                            class="size-5 shrink-0"
                                            aria-hidden="true"
                                        />
                                        <span class="leading-tight">
                                            <span class="block font-semibold"
                                                >Delivery</span
                                            >
                                            <span
                                                class="text-xs text-muted-foreground"
                                                >Hasta
                                                {{ deliveryConfig.max_km }}
                                                km</span
                                            >
                                        </span>
                                    </button>
                                </div>

                                <div
                                    v-if="deliveryType === 'delivery'"
                                    class="mt-3 space-y-3 rounded-md bg-secondary p-3"
                                >
                                    <button
                                        v-if="canLocate"
                                        type="button"
                                        class="inline-flex h-11 w-full items-center justify-center gap-2 rounded-md border border-border bg-card text-sm font-semibold hover:bg-background disabled:opacity-60"
                                        :disabled="locatingCustomer"
                                        @click="emit('locate')"
                                    >
                                        <LoaderCircle
                                            v-if="locatingCustomer"
                                            class="size-4 animate-spin"
                                            aria-hidden="true"
                                        />
                                        <LocateFixed
                                            v-else
                                            class="size-4"
                                            aria-hidden="true"
                                        />
                                        {{
                                            locatingCustomer
                                                ? 'Buscando tu ubicación…'
                                                : customerLocated
                                                  ? 'Actualizar mi ubicación'
                                                  : 'Usar mi ubicación'
                                        }}
                                    </button>

                                    <div v-if="!customerLocated">
                                        <label
                                            for="delivery-distance"
                                            :class="label"
                                            >{{
                                                canLocate
                                                    ? 'O escribe la distancia en km'
                                                    : 'Distancia aproximada en km'
                                            }}</label
                                        >
                                        <input
                                            id="delivery-distance"
                                            :value="deliveryDistance"
                                            type="number"
                                            inputmode="decimal"
                                            step="0.1"
                                            :min="deliveryConfig.min_km"
                                            :max="deliveryConfig.max_km"
                                            placeholder="Ej.: 1.5"
                                            :class="field"
                                            :aria-invalid="
                                                !!errorFor('distance')
                                            "
                                            aria-describedby="distance-help"
                                            @input="
                                                emit(
                                                    'update:deliveryDistance',
                                                    value($event)
                                                        ? Number(value($event))
                                                        : '',
                                                )
                                            "
                                        />
                                    </div>

                                    <p
                                        v-if="locationError"
                                        role="alert"
                                        class="text-sm"
                                    >
                                        {{ locationError }}
                                    </p>
                                    <p
                                        v-if="outOfDeliveryZone"
                                        role="alert"
                                        class="text-sm font-medium text-destructive dark:text-[color-mix(in_oklch,var(--destructive)_55%,white)]"
                                    >
                                        Estás a unos {{ estimatedDistance }} km
                                        y esta tienda reparte hasta
                                        {{ deliveryConfig.max_km }} km. Puedes
                                        elegir recojo.
                                    </p>
                                    <p
                                        v-else-if="estimatedDistance !== null"
                                        id="distance-help"
                                        class="text-sm tabular-nums"
                                    >
                                        A unos {{ estimatedDistance }} km ·
                                        delivery
                                        <strong>{{
                                            soles(deliveryFee)
                                        }}</strong>
                                    </p>
                                    <p
                                        v-else
                                        id="distance-help"
                                        class="text-sm text-muted-foreground tabular-nums"
                                    >
                                        {{ soles(deliveryConfig.fee_per_km) }}
                                        por km, de
                                        {{ deliveryConfig.min_km }} a
                                        {{ deliveryConfig.max_km }} km.
                                    </p>
                                    <p
                                        v-if="errorFor('distance')"
                                        :class="errorText"
                                    >
                                        {{ errorFor('distance') }}
                                    </p>

                                    <div>
                                        <label
                                            for="customer-address"
                                            :class="label"
                                            >Dirección de entrega</label
                                        >
                                        <input
                                            id="customer-address"
                                            :value="customerAddress"
                                            type="text"
                                            autocomplete="street-address"
                                            placeholder="Calle, número y referencia"
                                            :class="field"
                                            :aria-invalid="
                                                !!errorFor('address')
                                            "
                                            @input="
                                                emit(
                                                    'update:customerAddress',
                                                    value($event),
                                                )
                                            "
                                        />
                                        <p
                                            v-if="errorFor('address')"
                                            :class="errorText"
                                        >
                                            {{ errorFor('address') }}
                                        </p>
                                    </div>
                                </div>
                            </fieldset>

                            <fieldset class="space-y-3">
                                <legend class="mb-2 font-semibold">
                                    Tus datos
                                </legend>
                                <div>
                                    <label for="customer-dni" :class="label"
                                        >DNI</label
                                    >
                                    <input
                                        id="customer-dni"
                                        :value="customerDni"
                                        type="text"
                                        inputmode="numeric"
                                        maxlength="8"
                                        placeholder="8 dígitos"
                                        :class="field"
                                        :aria-invalid="!!errorFor('dni')"
                                        @input="
                                            emit(
                                                'update:customerDni',
                                                digits($event, 8),
                                            )
                                        "
                                    />
                                    <p
                                        v-if="errorFor('dni')"
                                        :class="errorText"
                                    >
                                        {{ errorFor('dni') }}
                                    </p>
                                </div>
                                <div class="grid gap-3 sm:grid-cols-2">
                                    <div>
                                        <label
                                            for="customer-name"
                                            :class="label"
                                            >Nombres</label
                                        >
                                        <input
                                            id="customer-name"
                                            :value="customerName"
                                            type="text"
                                            autocomplete="given-name"
                                            :class="field"
                                            :aria-invalid="!!errorFor('name')"
                                            @input="
                                                emit(
                                                    'update:customerName',
                                                    value($event),
                                                )
                                            "
                                        />
                                        <p
                                            v-if="errorFor('name')"
                                            :class="errorText"
                                        >
                                            {{ errorFor('name') }}
                                        </p>
                                    </div>
                                    <div>
                                        <label
                                            for="customer-last-name"
                                            :class="label"
                                            >Apellidos</label
                                        >
                                        <input
                                            id="customer-last-name"
                                            :value="customerLastName"
                                            type="text"
                                            autocomplete="family-name"
                                            :class="field"
                                            :aria-invalid="
                                                !!errorFor('lastName')
                                            "
                                            @input="
                                                emit(
                                                    'update:customerLastName',
                                                    value($event),
                                                )
                                            "
                                        />
                                        <p
                                            v-if="errorFor('lastName')"
                                            :class="errorText"
                                        >
                                            {{ errorFor('lastName') }}
                                        </p>
                                    </div>
                                </div>
                                <div>
                                    <label for="customer-email" :class="label"
                                        >Correo</label
                                    >
                                    <input
                                        id="customer-email"
                                        :value="customerEmail"
                                        type="email"
                                        inputmode="email"
                                        autocomplete="email"
                                        placeholder="nombre@correo.com"
                                        :class="field"
                                        :aria-invalid="!!errorFor('email')"
                                        @input="
                                            emit(
                                                'update:customerEmail',
                                                value($event),
                                            )
                                        "
                                    />
                                    <p
                                        v-if="errorFor('email')"
                                        :class="errorText"
                                    >
                                        {{ errorFor('email') }}
                                    </p>
                                </div>
                                <div>
                                    <label for="customer-phone" :class="label"
                                        >Celular
                                        <span
                                            class="font-normal text-muted-foreground"
                                            >(opcional)</span
                                        ></label
                                    >
                                    <input
                                        id="customer-phone"
                                        :value="customerPhone"
                                        type="tel"
                                        inputmode="numeric"
                                        autocomplete="tel-national"
                                        maxlength="9"
                                        placeholder="9 dígitos"
                                        :class="field"
                                        @input="
                                            emit(
                                                'update:customerPhone',
                                                digits($event, 9),
                                            )
                                        "
                                    />
                                </div>
                            </fieldset>
                        </div>

                        <!-- Paso 3: pago -->
                        <div v-if="step === 3" class="space-y-6 px-4 py-4">
                            <fieldset>
                                <legend class="mb-2 font-semibold">
                                    ¿Cómo pagas?
                                </legend>
                                <div class="grid grid-cols-2 gap-2">
                                    <button
                                        v-for="option in paymentOptions"
                                        :key="option.id"
                                        type="button"
                                        :class="[
                                            choice,
                                            paymentMethod === option.id
                                                ? choiceOn
                                                : choiceOff,
                                        ]"
                                        :aria-pressed="
                                            paymentMethod === option.id
                                        "
                                        @click="
                                            emit(
                                                'update:paymentMethod',
                                                option.id,
                                            )
                                        "
                                    >
                                        <span class="leading-tight">
                                            <span class="block font-semibold">{{
                                                option.label
                                            }}</span>
                                            <span
                                                class="text-xs text-muted-foreground"
                                                >{{ option.hint }}</span
                                            >
                                        </span>
                                    </button>
                                </div>

                                <div
                                    v-if="requiresPaymentDetails"
                                    class="mt-3 space-y-3 rounded-md bg-secondary p-3"
                                >
                                    <p class="text-sm">
                                        Paga
                                        <strong class="tabular-nums">{{
                                            soles(cartTotal)
                                        }}</strong>
                                        con
                                        {{
                                            paymentMethod === 'yape'
                                                ? 'Yape'
                                                : 'Plin'
                                        }}
                                        y luego completa estos datos.
                                    </p>
                                    <div>
                                        <label
                                            for="operation-number"
                                            :class="label"
                                            >Número de operación</label
                                        >
                                        <input
                                            id="operation-number"
                                            :value="operationNumber"
                                            type="text"
                                            inputmode="numeric"
                                            :class="field"
                                            :aria-invalid="
                                                !!errorFor('operation')
                                            "
                                            @input="
                                                emit(
                                                    'update:operationNumber',
                                                    value($event),
                                                )
                                            "
                                        />
                                        <p
                                            v-if="errorFor('operation')"
                                            :class="errorText"
                                        >
                                            {{ errorFor('operation') }}
                                        </p>
                                    </div>
                                    <div>
                                        <span :class="label"
                                            >Captura del pago</span
                                        >
                                        <label
                                            class="flex min-h-12 cursor-pointer items-center gap-2 rounded-md border border-dashed border-input bg-card px-3 text-sm focus-within:outline-2 focus-within:outline-ring"
                                        >
                                            <Upload
                                                class="size-4 shrink-0"
                                                aria-hidden="true"
                                            />
                                            <span
                                                class="min-w-0 flex-1 truncate"
                                            >
                                                {{
                                                    captureName ||
                                                    'Elegir imagen'
                                                }}
                                            </span>
                                            <span
                                                v-if="captureName"
                                                class="text-xs font-semibold underline"
                                                >Cambiar</span
                                            >
                                            <input
                                                type="file"
                                                accept="image/*"
                                                class="sr-only"
                                                :aria-invalid="
                                                    !!errorFor('capture')
                                                "
                                                @change="
                                                    emit(
                                                        'update:paymentCapture',
                                                        (
                                                            $event.target as HTMLInputElement
                                                        ).files?.[0] ?? null,
                                                    )
                                                "
                                            />
                                        </label>
                                        <p
                                            v-if="errorFor('capture')"
                                            :class="errorText"
                                        >
                                            {{ errorFor('capture') }}
                                        </p>
                                    </div>
                                </div>
                            </fieldset>

                            <fieldset>
                                <legend class="mb-2 font-semibold">
                                    Comprobante
                                </legend>
                                <div class="grid grid-cols-2 gap-2">
                                    <button
                                        v-for="option in [
                                            { id: 'ticket', label: 'Boleta' },
                                            {
                                                id: 'invoice',
                                                label: 'Factura',
                                            },
                                        ] as const"
                                        :key="option.id"
                                        type="button"
                                        :class="[
                                            choice,
                                            'font-semibold',
                                            voucher === option.id
                                                ? choiceOn
                                                : choiceOff,
                                        ]"
                                        :aria-pressed="voucher === option.id"
                                        @click="
                                            emit('update:voucher', option.id)
                                        "
                                    >
                                        {{ option.label }}
                                    </button>
                                </div>
                                <label
                                    for="voucher-document"
                                    :class="[label, 'mt-3']"
                                    >{{
                                        voucher === 'invoice'
                                            ? 'RUC de la empresa'
                                            : 'DNI o RUC'
                                    }}
                                    <span
                                        v-if="voucher === 'ticket'"
                                        class="font-normal text-muted-foreground"
                                        >(opcional)</span
                                    ></label
                                >
                                <input
                                    id="voucher-document"
                                    :value="document"
                                    type="text"
                                    inputmode="numeric"
                                    maxlength="11"
                                    :class="field"
                                    @input="
                                        emit(
                                            'update:document',
                                            digits($event, 11),
                                        )
                                    "
                                />
                            </fieldset>

                            <TurnstileWidget
                                v-if="turnstileSiteKey"
                                :key="captchaResetKey"
                                :site-key="turnstileSiteKey"
                                @token="emit('update:captchaToken', $event)"
                            />
                            <p
                                v-if="
                                    showErrors &&
                                    turnstileSiteKey &&
                                    !captchaReady
                                "
                                :class="errorText"
                            >
                                Completa la verificación para confirmar.
                            </p>
                        </div>
                    </div>

                    <footer
                        class="border-t border-border bg-card px-4 pt-3 pb-[calc(0.75rem+env(safe-area-inset-bottom))]"
                    >
                        <dl class="mb-3 space-y-1 text-sm tabular-nums">
                            <div class="flex justify-between">
                                <dt class="text-muted-foreground">
                                    Productos ({{ cartCount }})
                                </dt>
                                <dd>{{ soles(subtotal) }}</dd>
                            </div>
                            <div
                                v-if="savings > 0"
                                class="flex justify-between font-medium"
                            >
                                <dt>Ahorras</dt>
                                <dd>−{{ soles(savings) }}</dd>
                            </div>
                            <div
                                v-if="deliveryType === 'delivery' && step > 1"
                                class="flex justify-between"
                            >
                                <dt class="text-muted-foreground">Delivery</dt>
                                <dd>
                                    {{
                                        estimatedDistance === null
                                            ? 'Por calcular'
                                            : soles(deliveryFee)
                                    }}
                                </dd>
                            </div>
                            <div
                                class="flex items-baseline justify-between pt-1"
                            >
                                <dt class="font-semibold">Total</dt>
                                <dd class="figure-poster text-3xl">
                                    {{ soles(cartTotal) }}
                                </dd>
                            </div>
                        </dl>

                        <p
                            v-if="checkoutError"
                            role="alert"
                            class="mb-3 rounded-md border border-destructive/40 bg-destructive/10 px-3 py-2 text-sm text-foreground"
                        >
                            {{ checkoutError }}
                        </p>

                        <div class="flex gap-2">
                            <button
                                v-if="step > 1"
                                type="button"
                                class="inline-flex h-12 items-center gap-1 rounded-md border border-border px-4 font-semibold hover:bg-secondary"
                                @click="goTo((step - 1) as Step)"
                            >
                                <ChevronLeft
                                    class="size-4"
                                    aria-hidden="true"
                                />
                                Atrás
                            </button>
                            <button
                                v-if="step < 3"
                                type="button"
                                :class="primaryButton"
                                @click="goTo((step + 1) as Step)"
                            >
                                {{
                                    step === 1
                                        ? 'Continuar'
                                        : 'Continuar al pago'
                                }}
                                <ArrowRight class="size-4" aria-hidden="true" />
                            </button>
                            <button
                                v-else
                                type="button"
                                :class="primaryButton"
                                :disabled="checkoutLoading"
                                @click="confirm"
                            >
                                <LoaderCircle
                                    v-if="checkoutLoading"
                                    class="size-4 animate-spin"
                                    aria-hidden="true"
                                />
                                {{
                                    checkoutLoading
                                        ? 'Enviando pedido…'
                                        : 'Confirmar pedido'
                                }}
                            </button>
                        </div>
                    </footer>
                </template>
            </DialogContent>
        </DialogPortal>
    </DialogRoot>
</template>
