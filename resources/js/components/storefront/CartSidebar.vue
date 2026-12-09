<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import {
    ArrowRight,
    Check,
    ChevronLeft,
    CircleCheck,
    Clock,
    Copy,
    ImageOff,
    LoaderCircle,
    LocateFixed,
    Mail,
    MapPin,
    MessageCircle,
    Minus,
    Plus,
    ShoppingBag,
    Store,
    Trash2,
    TriangleAlert,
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
import { computed, nextTick, ref, watch } from 'vue';
import StorefrontController from '@/actions/App/Http/Controllers/StorefrontController';
import type {
    Branch,
    CartEntry,
    CheckoutErrors,
    DeliveryConfig,
    OnlinePayments,
    PlacedOrder,
    Product,
    StorePack,
} from '@/composables/useStorefront';
import {
    DNI_PATTERN,
    entryPrice,
    EMAIL_PATTERN,
    normalizePhone,
    PHONE_PATTERN,
    RUC_PATTERN,
} from '@/composables/useStorefront';
import { soles, whatsappLink } from './format';
import TurnstileWidget from './TurnstileWidget.vue';

type PaymentMethod = 'cash' | 'card' | 'yape' | 'plin' | 'online';

const props = defineProps<{
    cartItems: CartEntry[];
    cartTotal: number;
    cartCount: number;
    checkoutLoading: boolean;
    /** Error general, sin campo al que pegarlo (conexión, sesión vencida). */
    checkoutError: string;
    /** Errores del servidor por campo (claves de Laravel: customer.phone, branch_id, stock…). */
    checkoutErrors: CheckoutErrors;
    /** Pedido recién registrado: se muestra la pantalla con su código y enlace. */
    placedOrder: PlacedOrder | null;
    storeName: string;
    storeWhatsapp: string | null;
    branches: Branch[];
    checkoutBranchId: number | null;
    paymentMethod: PaymentMethod;
    voucher: 'ticket' | 'invoice';
    customerDni: string;
    customerName: string;
    customerLastName: string;
    customerEmail: string;
    customerAddress: string;
    customerPhone: string;
    rememberContact: boolean;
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
    /** Bebidas alcohólicas en el carrito: «Soy mayor de 18 años» (docs/04 §12). */
    adultConfirmed?: boolean;
}>();

const emit = defineEmits<{
    add: [product: Product, presentation: StorePack | null];
    decrease: [key: string];
    remove: [key: string];
    'update:adultConfirmed': [v: boolean];
    checkout: [];
    /** Sale de la pantalla de "pedido recibido". */
    finish: [];
    'update:checkoutBranchId': [v: number | null];
    'update:paymentMethod': [v: PaymentMethod];
    'update:voucher': [v: 'ticket' | 'invoice'];
    'update:customerDni': [v: string];
    'update:customerName': [v: string];
    'update:customerLastName': [v: string];
    'update:customerEmail': [v: string];
    'update:customerAddress': [v: string];
    'update:customerPhone': [v: string];
    'update:rememberContact': [v: boolean];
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
const body = ref<HTMLElement | null>(null);
const isEmpty = computed(() => props.cartItems.length === 0);
const isDone = computed(() => !!props.placedOrder && isEmpty.value);
const requiresPaymentDetails = computed(() =>
    ['yape', 'plin'].includes(props.paymentMethod),
);
const isInvoice = computed(() => props.voucher === 'invoice');

/**
 * Factura: al completar los 11 dígitos se muestra la razón social desde el padrón de SUNAT de la tienda
 * (sin costo). Así la persona confirma que escribió bien el RUC antes de pedir.
 */
type RucInfo =
    | { state: 'loading' }
    | {
          state: 'found';
          name: string;
          address: string | null;
          warning: string | null;
      }
    | { state: 'missing'; message: string };
const rucInfo = ref<RucInfo | null>(null);
let rucRequest = 0;

watch(
    () => [isInvoice.value, props.customerDni] as const,
    async ([invoice, ruc]) => {
        const request = ++rucRequest;
        if (!invoice || !RUC_PATTERN.test(ruc)) {
            rucInfo.value = null;

            return;
        }
        rucInfo.value = { state: 'loading' };
        try {
            const response = await fetch(StorefrontController.ruc.url(ruc), {
                headers: { Accept: 'application/json' },
            });
            const data = await response.json();
            if (request !== rucRequest) return;
            if (data.found === null) {
                rucInfo.value = null;

                return;
            }
            rucInfo.value = data.found
                ? {
                      state: 'found',
                      name: data.name,
                      address: data.address,
                      warning:
                          // De baja o suspendido: el servidor no acepta la factura (CheckoutRequest).
                          data.status !== 'ACTIVO'
                              ? `Este RUC figura en SUNAT como «${data.status}»: no se le puede emitir factura. Elige boleta.`
                              : data.warning,
                  }
                : { state: 'missing', message: data.message };
        } catch {
            // Sin respuesta no se bloquea nada: el servidor valida el RUC al confirmar.
            if (request === rucRequest) rucInfo.value = null;
        }
    },
);
/** Con varias sedes el cliente elige; con una sola ya está elegida. */
const choosesBranch = computed(() => props.branches.length > 1);
const chosenBranch = computed(
    () => props.branches.find((b) => b.id === props.checkoutBranchId) ?? null,
);

const subtotal = computed(() =>
    props.cartItems.reduce(
        (sum, row) => sum + row.quantity * entryPrice(row),
        0,
    ),
);
/** Ahorro frente al precio de lista: promoción, o el paquete más barato que sus unidades sueltas. */
const savings = computed(() =>
    props.cartItems.reduce(
        (sum, row) =>
            sum +
            row.quantity *
                Math.max(
                    0,
                    Number(row.product.unit_price) *
                        (row.presentation?.units ?? 1) -
                        entryPrice(row),
                ),
        0,
    ),
);
const hasAlcohol = computed(() =>
    props.cartItems.some((row) => Boolean(row.product.is_alcoholic)),
);
const needsAdult = computed(() => hasAlcohol.value && !props.adultConfirmed);
/** Artículos de un producto en el carrito (unidades sueltas y paquetes): el tope es por producto. */
const articlesOf = (productId: number): number =>
    props.cartItems
        .filter((row) => row.product.id === productId)
        .reduce((sum, row) => sum + row.quantity, 0);

/** Validación en el navegador con los mismos criterios que CheckoutRequest. */
const fieldErrors = computed(() => ({
    branch:
        choosesBranch.value && !chosenBranch.value
            ? props.deliveryType === 'store'
                ? 'Elige en qué tienda recoges tu pedido.'
                : 'Elige desde qué tienda te lo enviamos.'
            : '',
    name: props.customerName.trim() ? '' : 'Escribe tu nombre.',
    lastName: props.customerLastName.trim() ? '' : 'Escribe tu apellido.',
    phone: PHONE_PATTERN.test(props.customerPhone)
        ? ''
        : props.customerPhone
          ? 'El celular tiene 9 dígitos y empieza con 9.'
          : 'Escribe tu celular: ahí te avisamos de tu pedido.',
    email:
        props.customerEmail.trim() === '' ||
        EMAIL_PATTERN.test(props.customerEmail.trim())
            ? ''
            : 'Revisa tu correo, parece incompleto. Ej.: nombre@correo.com',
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
    dni: isInvoice.value
        ? RUC_PATTERN.test(props.customerDni)
            ? ''
            : props.customerDni
              ? 'El RUC tiene 11 dígitos (empieza con 10, 15, 17 o 20).'
              : 'Para factura escribe el RUC de la empresa.'
        : props.customerDni === '' || DNI_PATTERN.test(props.customerDni)
          ? ''
          : 'El DNI tiene 8 dígitos.',
    operation:
        requiresPaymentDetails.value && props.operationNumber.trim().length < 4
            ? 'Escribe el número de operación.'
            : '',
    capture:
        requiresPaymentDetails.value && !props.paymentCapture
            ? 'Sube la captura del pago.'
            : '',
}));
type ClientField = keyof typeof fieldErrors.value;

/** Qué errores del servidor se muestran junto a cada campo. */
const serverKeys: Record<
    ClientField | 'delivery' | 'captcha' | 'payment' | 'adult',
    string[]
> = {
    branch: ['branch_id', 'stock'],
    name: ['customer.name', 'customer'],
    lastName: ['customer.last_name'],
    phone: ['customer.phone'],
    email: ['customer.email', 'payer_email'],
    address: ['customer.address'],
    distance: ['delivery_distance', 'customer_lat', 'customer_lng'],
    delivery: ['delivery_type'],
    dni: ['customer.dni', 'document', 'voucher'],
    operation: ['operation_number'],
    capture: ['payment_capture'],
    captcha: ['captcha_token'],
    payment: ['payment', 'payment_method'],
    adult: ['adult_confirmed'],
};
const step1Keys = (key: string) => key === 'items' || key.startsWith('items.');
const step2Keys = new Set([
    ...serverKeys.branch,
    ...serverKeys.name,
    ...serverKeys.lastName,
    ...serverKeys.phone,
    ...serverKeys.email,
    ...serverKeys.address,
    ...serverKeys.distance,
    ...serverKeys.delivery,
]);
const fieldKeys = new Set(Object.values(serverKeys).flat());

const serverError = (field: keyof typeof serverKeys): string =>
    serverKeys[field]
        .map((key) => props.checkoutErrors[key])
        .find((message) => !!message) ?? '';

const itemsError = computed(
    () =>
        Object.entries(props.checkoutErrors).find(([key]) =>
            step1Keys(key),
        )?.[1] ?? '',
);

/** Lo que no tiene campo propio en pantalla va al aviso general del pie. */
const generalError = computed(() => {
    if (props.checkoutError) return props.checkoutError;
    const loose = Object.entries(props.checkoutErrors).find(
        ([key]) =>
            !step1Keys(key) &&
            (!fieldKeys.has(key) ||
                (serverKeys.branch.includes(key) &&
                    props.branches.length === 0)),
    );

    return loose?.[1] ?? '';
});

const errorFor = (field: keyof typeof serverKeys): string =>
    (showErrors.value && field in fieldErrors.value
        ? fieldErrors.value[field as ClientField]
        : '') || serverError(field);

const hasDeliveryAndCustomer = computed(() => {
    const e = fieldErrors.value;
    return (
        !e.branch &&
        !e.name &&
        !e.lastName &&
        !e.phone &&
        !e.email &&
        !e.address &&
        !e.distance &&
        !props.outOfDeliveryZone
    );
});
const hasPaymentInfo = computed(
    () =>
        !fieldErrors.value.operation &&
        !fieldErrors.value.capture &&
        !fieldErrors.value.dni,
);
const captchaReady = computed(
    () => !props.turnstileSiteKey || !!props.captchaToken,
);

const canReach = (target: Step): boolean => {
    if (target === 1) return true;
    if (target === 2) return !isEmpty.value;
    return !isEmpty.value && hasDeliveryAndCustomer.value;
};

/** Lleva el foco al primer campo con error para que se vea y se pueda corregir de inmediato. */
const focusFirstError = () =>
    nextTick(() => {
        const target = body.value?.querySelector<HTMLElement>(
            '[aria-invalid="true"], [data-error-anchor]',
        );
        target?.focus({ preventScroll: true });
        target?.scrollIntoView({ block: 'center', behavior: 'smooth' });
    });

const goTo = (target: Step) => {
    if (target > step.value) {
        showErrors.value = true;
        if (!canReach(target)) {
            focusFirstError();
            return;
        }
    }
    showErrors.value = false;
    step.value = target;
    body.value?.scrollTo({ top: 0 });
};

const confirm = () => {
    showErrors.value = true;
    if (!hasPaymentInfo.value || !captchaReady.value || needsAdult.value) {
        focusFirstError();
        return;
    }
    if (props.checkoutLoading) return;
    emit('checkout');
};

// El servidor rechazó algún dato: se vuelve al paso donde está ese campo y se señala.
watch(
    () => props.checkoutErrors,
    (errors) => {
        const keys = Object.keys(errors);
        if (keys.length === 0 || !props.open) return;
        const target: Step = keys.some(step1Keys)
            ? 1
            : keys.some((key) => step2Keys.has(key))
              ? 2
              : 3;
        step.value = target;
        focusFirstError();
    },
);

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
            copyState.value = 'idle';
        }
    },
);

const value = (event: Event) => (event.target as HTMLInputElement).value;
const digits = (event: Event, max: number) =>
    value(event).replace(/\D/g, '').slice(0, max);

const captureName = computed(() => props.paymentCapture?.name ?? '');
const hours = (branch: Branch) =>
    branch.opening_time
        ? `${branch.opening_time.slice(0, 5)} a ${branch.closing_time?.slice(0, 5)}`
        : '';
const formattedPhone = (phone: string) =>
    phone.replace(/^(\d{3})(\d{3})(\d{3})$/, '$1 $2 $3');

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

// ── Pedido recibido ──
const linkInput = ref<HTMLInputElement | null>(null);
const copyState = ref<'idle' | 'copied' | 'manual'>('idle');
let copyTimer: ReturnType<typeof setTimeout> | null = null;
const copyLink = async () => {
    const url = props.placedOrder?.trackingUrl;
    if (!url) return;
    try {
        await navigator.clipboard.writeText(url);
        copyState.value = 'copied';
    } catch {
        // Sin permiso para el portapapeles: se deja el enlace seleccionado para copiarlo a mano.
        linkInput.value?.select();
        copyState.value = 'manual';
    }
    if (copyTimer) clearTimeout(copyTimer);
    copyTimer = setTimeout(() => (copyState.value = 'idle'), 4000);
};
const orderWhatsapp = computed(() =>
    props.placedOrder
        ? whatsappLink(
              props.storeWhatsapp,
              `Hola, mi pedido es ${props.placedOrder.code}`,
          )
        : null,
);
const finish = () => {
    emit('finish');
    emit('close');
};

const field =
    'h-12 w-full rounded-md border border-input bg-background px-3 text-base text-foreground placeholder:text-muted-foreground focus-visible:border-ring focus-visible:outline-2 focus-visible:outline-offset-0 aria-invalid:border-destructive';
const label = 'mb-1.5 block text-sm font-medium';
const hint = 'mt-1 text-sm text-muted-foreground';
const errorText =
    'mt-1 text-sm font-medium text-destructive dark:text-[color-mix(in_oklch,var(--destructive)_55%,white)]';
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
                            {{ isDone ? 'Pedido recibido' : 'Tu carrito' }}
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
                    v-if="isDone && placedOrder"
                    class="flex-1 overflow-y-auto overscroll-contain px-4 py-6"
                    aria-labelledby="order-done-title"
                >
                    <div class="flex items-center gap-2 text-success">
                        <CircleCheck
                            class="size-6 shrink-0"
                            aria-hidden="true"
                        />
                        <h2
                            id="order-done-title"
                            class="text-lg font-semibold text-foreground"
                            role="status"
                        >
                            ¡Listo! Recibimos tu pedido
                        </h2>
                    </div>

                    <p class="mt-5 text-sm font-medium text-muted-foreground">
                        Tu código de pedido
                    </p>
                    <p
                        class="figure-poster mt-1 text-3xl text-foreground sm:text-4xl"
                    >
                        {{ placedOrder.code }}
                    </p>
                    <p class="mt-3 text-pretty text-muted-foreground">
                        {{
                            placedOrder.deliveryType === 'delivery'
                                ? 'La tienda lo prepara y te lo envía.'
                                : `Te avisamos cuando esté listo para recoger${placedOrder.branchName ? ` en ${placedOrder.branchName}` : ''}.`
                        }}
                        Si hace falta confirmar algo, te escribimos al
                        <span
                            class="font-semibold text-foreground tabular-nums"
                            >{{ formattedPhone(placedOrder.phone) }}</span
                        >.
                    </p>
                    <p
                        v-if="placedOrder.emailed"
                        class="mt-3 flex items-start gap-2 text-sm"
                    >
                        <Mail
                            class="mt-0.5 size-4 shrink-0 text-muted-foreground"
                            aria-hidden="true"
                        />
                        Te enviamos el detalle a tu correo.
                    </p>

                    <div
                        v-if="placedOrder.trackingUrl"
                        class="mt-6 rounded-lg border border-border bg-card p-4"
                    >
                        <h3 class="plate-title text-lg">Guarda este enlace</h3>
                        <p class="mt-1 text-sm text-muted-foreground">
                            Con él ves cómo va tu pedido, sin crear cuenta.
                        </p>
                        <div class="mt-3 flex gap-2">
                            <label for="tracking-url" class="sr-only"
                                >Enlace de tu pedido</label
                            >
                            <input
                                id="tracking-url"
                                ref="linkInput"
                                :value="placedOrder.trackingUrl"
                                readonly
                                class="h-11 min-w-0 flex-1 rounded-md border border-input bg-background px-3 text-sm text-foreground focus-visible:border-ring focus-visible:outline-2 focus-visible:outline-offset-0"
                                @focus="
                                    ($event.target as HTMLInputElement).select()
                                "
                            />
                            <button
                                type="button"
                                class="inline-flex h-11 shrink-0 items-center gap-1.5 rounded-md border border-border px-3 text-sm font-semibold hover:bg-secondary"
                                @click="copyLink"
                            >
                                <Check
                                    v-if="copyState === 'copied'"
                                    class="size-4 text-success"
                                    aria-hidden="true"
                                />
                                <Copy
                                    v-else
                                    class="size-4"
                                    aria-hidden="true"
                                />
                                {{
                                    copyState === 'copied'
                                        ? 'Copiado'
                                        : 'Copiar'
                                }}
                            </button>
                        </div>
                        <p class="sr-only" aria-live="polite">
                            {{
                                copyState === 'copied'
                                    ? 'Enlace copiado.'
                                    : copyState === 'manual'
                                      ? 'Enlace seleccionado. Cópialo con tu teclado.'
                                      : ''
                            }}
                        </p>
                        <p
                            v-if="copyState === 'manual'"
                            class="mt-2 text-sm text-muted-foreground"
                        >
                            No pudimos copiarlo solo. Ya está seleccionado:
                            cópialo y guárdalo.
                        </p>
                    </div>

                    <div class="mt-6 grid gap-2">
                        <Link
                            v-if="placedOrder.trackingUrl"
                            :href="placedOrder.trackingUrl"
                            :class="primaryButton"
                        >
                            Ver mi pedido
                            <ArrowRight class="size-4" aria-hidden="true" />
                        </Link>
                        <a
                            v-if="orderWhatsapp"
                            :href="orderWhatsapp"
                            target="_blank"
                            rel="noopener"
                            class="inline-flex h-12 items-center justify-center gap-2 rounded-md border border-border bg-card px-5 font-semibold hover:bg-secondary"
                        >
                            <MessageCircle
                                class="size-5 text-success"
                                aria-hidden="true"
                            />
                            Escribir a la tienda por WhatsApp
                        </a>
                        <button
                            type="button"
                            class="inline-flex h-12 items-center justify-center rounded-md border border-border px-5 font-semibold hover:bg-secondary"
                            @click="finish"
                        >
                            Seguir comprando
                        </button>
                    </div>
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
                    <div
                        ref="body"
                        class="flex-1 overflow-y-auto overscroll-contain"
                    >
                        <p
                            v-if="step === 1 && itemsError"
                            role="alert"
                            tabindex="-1"
                            data-error-anchor
                            :class="[
                                errorText,
                                'mx-4 mt-3 rounded-md border border-destructive/40 bg-destructive/10 px-3 py-2',
                            ]"
                        >
                            {{ itemsError }}
                        </p>
                        <!-- Paso 1: carrito -->
                        <ul
                            v-if="step === 1"
                            class="divide-y divide-border px-4"
                        >
                            <li
                                v-for="row in cartItems"
                                :key="row.key"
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
                                            <span
                                                v-if="row.presentation"
                                                class="mt-0.5 block text-xs font-semibold text-brand"
                                                >{{
                                                    row.presentation.name
                                                }}
                                                (x{{
                                                    row.presentation.units
                                                }})</span
                                            >
                                        </p>
                                        <button
                                            type="button"
                                            class="-mt-2 -mr-2 flex size-11 shrink-0 items-center justify-center rounded-md text-muted-foreground hover:bg-secondary hover:text-destructive"
                                            :aria-label="`Eliminar ${row.product.name}`"
                                            @click="emit('remove', row.key)"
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
                                                    emit('decrease', row.key)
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
                                                    articlesOf(
                                                        row.product.id,
                                                    ) >=
                                                    row.product.max_quantity
                                                "
                                                :aria-label="`Agregar una unidad de ${row.product.name}`"
                                                @click="
                                                    emit(
                                                        'add',
                                                        row.product,
                                                        row.presentation,
                                                    )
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
                                                        entryPrice(row),
                                                )
                                            }}
                                        </p>
                                    </div>
                                    <p
                                        v-if="
                                            articlesOf(row.product.id) >=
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
                                <p
                                    v-if="errorFor('delivery')"
                                    :class="errorText"
                                    role="alert"
                                >
                                    {{ errorFor('delivery') }}
                                </p>
                            </fieldset>

                            <!-- Sede: dónde recoge o desde dónde sale el delivery -->
                            <fieldset
                                v-if="choosesBranch"
                                aria-describedby="branch-error"
                            >
                                <legend class="mb-2 font-semibold">
                                    {{
                                        deliveryType === 'store'
                                            ? '¿En qué tienda recoges?'
                                            : '¿Desde qué tienda te lo enviamos?'
                                    }}
                                </legend>
                                <div class="space-y-2">
                                    <label
                                        v-for="branch in branches"
                                        :key="branch.id"
                                        class="flex min-h-14 cursor-pointer items-start gap-3 rounded-md border bg-card px-3 py-3 transition-colors has-focus-visible:outline-2 has-focus-visible:outline-ring"
                                        :class="
                                            checkoutBranchId === branch.id
                                                ? 'border-brand ring-1 ring-brand'
                                                : errorFor('branch') &&
                                                    checkoutBranchId === null
                                                  ? 'border-destructive'
                                                  : 'border-border hover:bg-secondary'
                                        "
                                    >
                                        <input
                                            type="radio"
                                            name="checkout-branch"
                                            class="sr-only"
                                            :value="branch.id"
                                            :checked="
                                                checkoutBranchId === branch.id
                                            "
                                            :aria-invalid="
                                                !!errorFor('branch') &&
                                                checkoutBranchId === null
                                            "
                                            @change="
                                                emit(
                                                    'update:checkoutBranchId',
                                                    branch.id,
                                                )
                                            "
                                        />
                                        <span
                                            class="mt-0.5 grid size-5 shrink-0 place-items-center rounded-full border-2"
                                            :class="
                                                checkoutBranchId === branch.id
                                                    ? 'border-brand bg-brand text-brand-foreground'
                                                    : 'border-input'
                                            "
                                            aria-hidden="true"
                                        >
                                            <Check
                                                v-if="
                                                    checkoutBranchId ===
                                                    branch.id
                                                "
                                                class="size-3"
                                                stroke-width="3"
                                            />
                                        </span>
                                        <span class="min-w-0 flex-1 text-sm">
                                            <span
                                                class="block text-base font-semibold"
                                                >{{ branch.name }}</span
                                            >
                                            <span
                                                v-if="branch.address"
                                                class="mt-0.5 block text-muted-foreground"
                                                >{{ branch.address }}</span
                                            >
                                            <span
                                                v-if="hours(branch)"
                                                class="mt-0.5 block text-muted-foreground tabular-nums"
                                                >Atiende de
                                                {{ hours(branch) }}</span
                                            >
                                        </span>
                                    </label>
                                </div>
                                <p
                                    v-if="errorFor('branch')"
                                    id="branch-error"
                                    :class="errorText"
                                    role="alert"
                                >
                                    {{ errorFor('branch') }}
                                    <template v-if="checkoutErrors.stock">
                                        Baja la cantidad en el paso 1 o elige
                                        otra tienda.
                                    </template>
                                </p>
                            </fieldset>

                            <div
                                v-else-if="chosenBranch"
                                class="rounded-md border border-border bg-card p-3 text-sm"
                            >
                                <p class="font-semibold">
                                    {{
                                        deliveryType === 'store'
                                            ? 'Recoges en'
                                            : 'Sale de'
                                    }}
                                    {{ chosenBranch.name }}
                                </p>
                                <p
                                    v-if="chosenBranch.address"
                                    class="mt-1 flex items-start gap-1.5 text-muted-foreground"
                                >
                                    <MapPin
                                        class="mt-0.5 size-4 shrink-0"
                                        aria-hidden="true"
                                    />
                                    {{ chosenBranch.address }}
                                </p>
                                <p
                                    v-if="hours(chosenBranch)"
                                    class="mt-1 flex items-center gap-1.5 text-muted-foreground tabular-nums"
                                >
                                    <Clock
                                        class="size-4 shrink-0"
                                        aria-hidden="true"
                                    />
                                    Atiende de {{ hours(chosenBranch) }}
                                </p>
                                <p
                                    v-if="errorFor('branch')"
                                    :class="errorText"
                                    role="alert"
                                    tabindex="-1"
                                    data-error-anchor
                                >
                                    {{ errorFor('branch') }}
                                    <template v-if="checkoutErrors.stock">
                                        Baja la cantidad en el paso 1.
                                    </template>
                                </p>
                            </div>

                            <div
                                v-if="deliveryType === 'delivery'"
                                class="space-y-3 rounded-md bg-secondary p-3"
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
                                        :aria-invalid="!!errorFor('distance')"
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
                                    Estás a unos {{ estimatedDistance }} km y
                                    esta tienda reparte hasta
                                    {{ deliveryConfig.max_km }} km. Puedes
                                    elegir recojo.
                                </p>
                                <p
                                    v-else-if="estimatedDistance !== null"
                                    id="distance-help"
                                    class="text-sm tabular-nums"
                                >
                                    A unos {{ estimatedDistance }} km · delivery
                                    <strong>{{ soles(deliveryFee) }}</strong>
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
                                    <label for="customer-address" :class="label"
                                        >Dirección de entrega</label
                                    >
                                    <input
                                        id="customer-address"
                                        :value="customerAddress"
                                        type="text"
                                        autocomplete="street-address"
                                        placeholder="Calle, número y referencia"
                                        :class="field"
                                        :aria-invalid="!!errorFor('address')"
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

                            <fieldset class="space-y-3">
                                <legend class="mb-2 font-semibold">
                                    ¿A quién avisamos?
                                </legend>
                                <div class="grid gap-3 sm:grid-cols-2">
                                    <div>
                                        <label
                                            for="customer-name"
                                            :class="label"
                                            >Nombre</label
                                        >
                                        <input
                                            id="customer-name"
                                            :value="customerName"
                                            type="text"
                                            autocomplete="given-name"
                                            maxlength="100"
                                            :class="field"
                                            :aria-invalid="!!errorFor('name')"
                                            :aria-describedby="
                                                errorFor('name')
                                                    ? 'customer-name-error'
                                                    : undefined
                                            "
                                            @input="
                                                emit(
                                                    'update:customerName',
                                                    value($event),
                                                )
                                            "
                                        />
                                        <p
                                            v-if="errorFor('name')"
                                            id="customer-name-error"
                                            :class="errorText"
                                        >
                                            {{ errorFor('name') }}
                                        </p>
                                    </div>
                                    <div>
                                        <label
                                            for="customer-last-name"
                                            :class="label"
                                            >Apellido</label
                                        >
                                        <input
                                            id="customer-last-name"
                                            :value="customerLastName"
                                            type="text"
                                            autocomplete="family-name"
                                            maxlength="100"
                                            :class="field"
                                            :aria-invalid="
                                                !!errorFor('lastName')
                                            "
                                            :aria-describedby="
                                                errorFor('lastName')
                                                    ? 'customer-last-name-error'
                                                    : undefined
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
                                            id="customer-last-name-error"
                                            :class="errorText"
                                        >
                                            {{ errorFor('lastName') }}
                                        </p>
                                    </div>
                                </div>
                                <div>
                                    <label for="customer-phone" :class="label"
                                        >Celular</label
                                    >
                                    <input
                                        id="customer-phone"
                                        :value="customerPhone"
                                        type="tel"
                                        inputmode="tel"
                                        autocomplete="tel-national"
                                        maxlength="15"
                                        placeholder="987 654 321"
                                        :class="[field, 'tabular-nums']"
                                        :aria-invalid="!!errorFor('phone')"
                                        :aria-describedby="
                                            errorFor('phone')
                                                ? 'customer-phone-error'
                                                : 'customer-phone-help'
                                        "
                                        @input="
                                            emit(
                                                'update:customerPhone',
                                                normalizePhone(value($event)),
                                            )
                                        "
                                    />
                                    <p
                                        v-if="errorFor('phone')"
                                        id="customer-phone-error"
                                        :class="errorText"
                                    >
                                        {{ errorFor('phone') }}
                                    </p>
                                    <p
                                        v-else
                                        id="customer-phone-help"
                                        :class="hint"
                                    >
                                        Te avisamos por aquí cómo va tu pedido.
                                    </p>
                                </div>
                                <div>
                                    <label for="customer-email" :class="label"
                                        >Correo
                                        <span
                                            class="font-normal text-muted-foreground"
                                            >(recomendado)</span
                                        ></label
                                    >
                                    <input
                                        id="customer-email"
                                        :value="customerEmail"
                                        type="email"
                                        inputmode="email"
                                        autocomplete="email"
                                        maxlength="255"
                                        placeholder="nombre@correo.com"
                                        :class="field"
                                        :aria-invalid="!!errorFor('email')"
                                        :aria-describedby="
                                            errorFor('email')
                                                ? 'customer-email-error'
                                                : 'customer-email-help'
                                        "
                                        @input="
                                            emit(
                                                'update:customerEmail',
                                                value($event),
                                            )
                                        "
                                    />
                                    <p
                                        v-if="errorFor('email')"
                                        id="customer-email-error"
                                        :class="errorText"
                                    >
                                        {{ errorFor('email') }}
                                    </p>
                                    <p
                                        v-else
                                        id="customer-email-help"
                                        :class="hint"
                                    >
                                        Te enviamos el detalle y el enlace de tu
                                        pedido.
                                    </p>
                                </div>
                                <label
                                    class="flex min-h-11 cursor-pointer items-center gap-3 text-sm"
                                >
                                    <input
                                        type="checkbox"
                                        class="size-5 shrink-0 accent-brand"
                                        :checked="rememberContact"
                                        @change="
                                            emit(
                                                'update:rememberContact',
                                                (
                                                    $event.target as HTMLInputElement
                                                ).checked,
                                            )
                                        "
                                    />
                                    Recordar mis datos en este equipo
                                </label>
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
                                <p
                                    v-if="errorFor('payment')"
                                    :class="errorText"
                                    role="alert"
                                    tabindex="-1"
                                    data-error-anchor
                                >
                                    {{ errorFor('payment') }}
                                </p>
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
                                    for="customer-dni"
                                    :class="[label, 'mt-3']"
                                    >{{
                                        isInvoice ? 'RUC de la empresa' : 'DNI'
                                    }}
                                    <span
                                        v-if="!isInvoice"
                                        class="font-normal text-muted-foreground"
                                        >(opcional)</span
                                    ></label
                                >
                                <input
                                    id="customer-dni"
                                    :key="voucher"
                                    :value="customerDni"
                                    type="text"
                                    inputmode="numeric"
                                    autocomplete="off"
                                    :maxlength="isInvoice ? 11 : 8"
                                    :placeholder="
                                        isInvoice ? '11 dígitos' : '8 dígitos'
                                    "
                                    :class="[field, 'tabular-nums']"
                                    :aria-invalid="!!errorFor('dni')"
                                    :aria-describedby="
                                        errorFor('dni')
                                            ? 'customer-dni-error'
                                            : 'customer-dni-help'
                                    "
                                    @input="
                                        emit(
                                            'update:customerDni',
                                            digits($event, isInvoice ? 11 : 8),
                                        )
                                    "
                                />
                                <p
                                    v-if="errorFor('dni')"
                                    id="customer-dni-error"
                                    :class="errorText"
                                >
                                    {{ errorFor('dni') }}
                                </p>
                                <p
                                    v-else-if="rucInfo?.state === 'loading'"
                                    id="customer-dni-help"
                                    :class="[hint, 'flex items-center gap-2']"
                                >
                                    <LoaderCircle
                                        class="size-4 animate-spin"
                                        aria-hidden="true"
                                    />
                                    Buscando en SUNAT…
                                </p>
                                <div
                                    v-else-if="rucInfo?.state === 'found'"
                                    id="customer-dni-help"
                                    role="status"
                                    class="mt-2 rounded-md border p-3 text-sm"
                                    :class="
                                        rucInfo.warning
                                            ? 'border-destructive/40 bg-destructive/5'
                                            : 'border-border bg-muted/50'
                                    "
                                >
                                    <p
                                        class="flex items-start gap-2 font-semibold"
                                    >
                                        <TriangleAlert
                                            v-if="rucInfo.warning"
                                            class="mt-0.5 size-4 shrink-0 text-destructive"
                                            aria-hidden="true"
                                        />
                                        <CircleCheck
                                            v-else
                                            class="mt-0.5 size-4 shrink-0 text-success"
                                            aria-hidden="true"
                                        />
                                        {{ rucInfo.name }}
                                    </p>
                                    <p
                                        v-if="rucInfo.address"
                                        class="mt-1 pl-6 text-muted-foreground"
                                    >
                                        {{ rucInfo.address }}
                                    </p>
                                    <p
                                        v-if="rucInfo.warning"
                                        class="mt-2 pl-6 font-medium text-destructive"
                                    >
                                        {{ rucInfo.warning }}
                                    </p>
                                </div>
                                <p
                                    v-else-if="rucInfo?.state === 'missing'"
                                    id="customer-dni-help"
                                    role="status"
                                    :class="errorText"
                                >
                                    {{ rucInfo.message }}
                                </p>
                                <p v-else id="customer-dni-help" :class="hint">
                                    {{
                                        isInvoice
                                            ? 'Empieza con 10, 15, 17 o 20.'
                                            : 'Si lo escribes, sale en tu boleta.'
                                    }}
                                </p>
                            </fieldset>

                            <div
                                v-if="hasAlcohol || errorFor('adult')"
                                class="rounded-lg border p-3"
                                :class="
                                    showErrors && needsAdult
                                        ? 'border-destructive'
                                        : ''
                                "
                            >
                                <label
                                    class="flex min-h-11 cursor-pointer items-start gap-3"
                                >
                                    <input
                                        type="checkbox"
                                        class="mt-0.5 size-5 shrink-0 accent-[var(--brand)]"
                                        :checked="adultConfirmed"
                                        :aria-invalid="
                                            showErrors && needsAdult
                                                ? 'true'
                                                : undefined
                                        "
                                        @change="
                                            emit(
                                                'update:adultConfirmed',
                                                (
                                                    $event.target as HTMLInputElement
                                                ).checked,
                                            )
                                        "
                                    />
                                    <span>
                                        <span class="block font-semibold"
                                            >Soy mayor de 18 años</span
                                        >
                                        <span
                                            class="block text-sm text-muted-foreground"
                                            >Tu pedido tiene bebidas
                                            alcohólicas. Al entregarlo se puede
                                            pedir tu DNI.</span
                                        >
                                    </span>
                                </label>
                                <p
                                    v-if="
                                        (showErrors && needsAdult) ||
                                        errorFor('adult')
                                    "
                                    :class="errorText"
                                >
                                    {{
                                        errorFor('adult') ||
                                        'Confirma que eres mayor de 18 años para pedir bebidas alcohólicas.'
                                    }}
                                </p>
                            </div>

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
                            <p
                                v-else-if="errorFor('captcha')"
                                :class="errorText"
                                role="alert"
                            >
                                {{ errorFor('captcha') }}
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
                            v-if="generalError"
                            role="alert"
                            class="mb-3 rounded-md border border-destructive/40 bg-destructive/10 px-3 py-2 text-sm text-foreground"
                        >
                            {{ generalError }}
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
