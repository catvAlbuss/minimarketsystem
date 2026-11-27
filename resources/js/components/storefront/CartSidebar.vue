<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import type {
    CartEntry,
    DeliveryConfig,
    Product,
} from '@/composables/useStorefront';
import TurnstileWidget from './TurnstileWidget.vue';

const props = defineProps<{
    cartItems: CartEntry[];
    cartTotal: number;
    cartCount: number;
    checkoutLoading: boolean;
    checkoutMessage: string;
    checkoutError: string;
    paymentMethod: 'cash' | 'card' | 'yape' | 'plin';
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
}>();

const emit = defineEmits<{
    add: [product: Product];
    decrease: [productId: number];
    remove: [productId: number];
    checkout: [];
    'update:paymentMethod': [v: 'cash' | 'card' | 'yape' | 'plin'];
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

const step = ref<1 | 2 | 3>(1);
const isEmpty = computed(() => props.cartItems.length === 0);
const requiresPaymentDetails = computed(() =>
    ['yape', 'plin'].includes(props.paymentMethod),
);

const hasCustomerInfo = computed(
    () =>
        props.customerDni.trim().length === 8 &&
        props.customerName.trim().length >= 2 &&
        props.customerLastName.trim().length >= 2 &&
        /^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(props.customerEmail.trim()),
);

const hasPaymentInfo = computed(
    () =>
        !requiresPaymentDetails.value ||
        (props.operationNumber.trim().length >= 4 && !!props.paymentCapture),
);

const hasDeliveryInfo = computed(
    () =>
        props.deliveryType === 'store' ||
        (props.estimatedDistance !== null &&
            props.estimatedDistance > 0 &&
            !props.outOfDeliveryZone),
);

const canGoStep2 = computed(() => !isEmpty.value);
const canGoStep3 = computed(
    () => canGoStep2.value && hasCustomerInfo.value && hasPaymentInfo.value,
);
const canCheckout = computed(
    () =>
        canGoStep3.value &&
        hasDeliveryInfo.value &&
        (!props.turnstileSiteKey || !!props.captchaToken) &&
        !props.checkoutLoading,
);

const toStep = (next: 1 | 2 | 3) => {
    if (next === 2 && !canGoStep2.value) return;
    if (next === 3 && !canGoStep3.value) return;
    step.value = next;
};

const goNext = () => {
    if (step.value === 1) toStep(2);
    else if (step.value === 2) toStep(3);
};

const goBack = () => {
    if (step.value === 3) step.value = 2;
    else if (step.value === 2) step.value = 1;
};

watch(
    () => props.open,
    (isOpen) => {
        if (isOpen) step.value = 1;
    },
);
</script>

<template>
    <Teleport to="body">
        <Transition name="fade">
            <div
                v-if="open"
                class="fixed inset-0 z-50 bg-slate-950/50 backdrop-blur-sm"
                @click="emit('close')"
            />
        </Transition>

        <Transition name="slide">
            <aside
                v-if="open"
                class="fixed top-0 right-0 z-50 flex h-full w-full max-w-xl flex-col border-l border-slate-200 bg-white shadow-2xl"
            >
                <header class="border-b border-slate-200 px-4 py-4 sm:px-5">
                    <div class="flex items-center justify-between">
                        <div>
                            <h2 class="text-base font-bold text-slate-900">
                                Checkout
                            </h2>
                            <p class="text-xs font-medium text-slate-700">
                                {{ cartCount }} productos en carrito
                            </p>
                        </div>
                        <button
                            type="button"
                            class="rounded-lg p-2 text-slate-700 transition hover:bg-slate-100 hover:text-slate-900"
                            @click="emit('close')"
                        >
                            Cerrar
                        </button>
                    </div>

                    <nav
                        class="mt-3 grid grid-cols-3 gap-2 text-xs font-semibold"
                    >
                        <button
                            type="button"
                            class="rounded-lg px-2 py-2 transition"
                            :class="
                                step === 1
                                    ? 'bg-blue-600 text-white'
                                    : 'bg-slate-100 text-slate-800'
                            "
                            @click="toStep(1)"
                        >
                            1. Productos
                        </button>
                        <button
                            type="button"
                            class="rounded-lg px-2 py-2 transition"
                            :class="
                                step === 2
                                    ? 'bg-blue-600 text-white'
                                    : 'bg-slate-100 text-slate-800'
                            "
                            @click="toStep(2)"
                        >
                            2. Cliente
                        </button>
                        <button
                            type="button"
                            class="rounded-lg px-2 py-2 transition"
                            :class="
                                step === 3
                                    ? 'bg-blue-600 text-white'
                                    : 'bg-slate-100 text-slate-800'
                            "
                            @click="toStep(3)"
                        >
                            3. Entrega
                        </button>
                    </nav>
                </header>

                <section
                    class="flex-1 space-y-4 overflow-y-auto px-4 py-4 sm:px-5"
                >
                    <div v-if="step === 1">
                        <p
                            v-if="isEmpty"
                            class="rounded-xl border border-slate-200 bg-slate-50 px-4 py-6 text-center text-sm text-slate-800"
                        >
                            Tu carrito esta vacio.
                        </p>

                        <div v-else class="space-y-3">
                            <article
                                v-for="row in cartItems"
                                :key="row.product.id"
                                class="rounded-xl border border-slate-200 bg-white p-3"
                            >
                                <div
                                    class="flex items-start justify-between gap-3"
                                >
                                    <div class="min-w-0">
                                        <p
                                            class="truncate text-sm font-semibold text-slate-900"
                                        >
                                            {{ row.product.name }}
                                        </p>
                                        <p
                                            class="text-xs font-medium text-slate-700"
                                        >
                                            S/
                                            {{
                                                Number(
                                                    row.product.final_price,
                                                ).toFixed(2)
                                            }}
                                            c/u
                                        </p>
                                    </div>
                                    <button
                                        type="button"
                                        class="text-xs font-semibold text-rose-700 hover:text-rose-800"
                                        @click="emit('remove', row.product.id)"
                                    >
                                        Eliminar
                                    </button>
                                </div>

                                <div
                                    class="mt-3 flex items-center justify-between"
                                >
                                    <div class="flex items-center gap-2">
                                        <button
                                            type="button"
                                            class="h-8 w-8 rounded-lg border border-slate-300 bg-white text-base font-bold text-slate-800 hover:bg-slate-50"
                                            @click="
                                                emit('decrease', row.product.id)
                                            "
                                        >
                                            -
                                        </button>
                                        <span
                                            class="min-w-6 text-center text-sm font-bold text-slate-900"
                                            >{{ row.quantity }}</span
                                        >
                                        <button
                                            type="button"
                                            class="h-8 w-8 rounded-lg border border-blue-600 bg-blue-600 text-base font-bold text-white hover:bg-blue-700"
                                            @click="emit('add', row.product)"
                                        >
                                            +
                                        </button>
                                    </div>
                                    <p class="text-sm font-bold text-slate-900">
                                        S/
                                        {{
                                            (
                                                row.quantity *
                                                Number(row.product.final_price)
                                            ).toFixed(2)
                                        }}
                                    </p>
                                </div>
                            </article>
                        </div>
                    </div>

                    <div v-if="step === 2" class="space-y-4">
                        <div>
                            <p
                                class="mb-2 text-xs font-bold tracking-wider text-slate-800 uppercase"
                            >
                                Metodo de pago
                            </p>
                            <div class="grid grid-cols-2 gap-2">
                                <button
                                    v-for="method in [
                                        'cash',
                                        'card',
                                        'yape',
                                        'plin',
                                    ] as const"
                                    :key="method"
                                    type="button"
                                    class="rounded-lg border px-3 py-2 text-xs font-semibold transition"
                                    :class="
                                        paymentMethod === method
                                            ? 'border-blue-600 bg-blue-50 text-blue-800'
                                            : 'border-slate-300 bg-white text-slate-800 hover:bg-slate-50'
                                    "
                                    @click="
                                        emit('update:paymentMethod', method)
                                    "
                                >
                                    {{
                                        method === 'cash'
                                            ? 'Efectivo'
                                            : method === 'card'
                                              ? 'Tarjeta'
                                              : method === 'yape'
                                                ? 'Yape'
                                                : 'Plin'
                                    }}
                                </button>
                            </div>
                        </div>

                        <div
                            v-if="requiresPaymentDetails"
                            class="space-y-2 rounded-xl border border-slate-200 bg-slate-50 p-3"
                        >
                            <p class="text-xs font-semibold text-slate-800">
                                Pago digital
                            </p>
                            <input
                                :value="operationNumber"
                                type="text"
                                placeholder="Numero de operacion"
                                class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm text-slate-900 placeholder:text-slate-500 focus:border-blue-500 focus:ring-2 focus:ring-blue-100 focus:outline-none"
                                @input="
                                    emit(
                                        'update:operationNumber',
                                        ($event.target as HTMLInputElement)
                                            .value,
                                    )
                                "
                            />
                            <input
                                type="file"
                                accept="image/*"
                                class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm text-slate-900 file:mr-3 file:rounded-md file:border-0 file:bg-slate-200 file:px-2 file:py-1 file:text-xs file:font-semibold file:text-slate-800"
                                @change="
                                    emit(
                                        'update:paymentCapture',
                                        ($event.target as HTMLInputElement)
                                            .files?.[0] || null,
                                    )
                                "
                            />
                        </div>

                        <div>
                            <p
                                class="mb-2 text-xs font-bold tracking-wider text-slate-800 uppercase"
                            >
                                Datos del cliente
                            </p>
                            <div class="space-y-2">
                                <div class="flex items-center gap-2">
                                    <input
                                        :value="customerDni"
                                        type="text"
                                        maxlength="8"
                                        placeholder="DNI (8 digitos)"
                                        class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm text-slate-900 placeholder:text-slate-500 focus:border-blue-500 focus:ring-2 focus:ring-blue-100 focus:outline-none"
                                        @input="
                                            emit(
                                                'update:customerDni',
                                                (
                                                    $event.target as HTMLInputElement
                                                ).value,
                                            )
                                        "
                                    />
                                </div>
                                <div
                                    class="grid grid-cols-1 gap-2 sm:grid-cols-2"
                                >
                                    <input
                                        :value="customerName"
                                        type="text"
                                        placeholder="Nombres"
                                        class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm text-slate-900 placeholder:text-slate-500 focus:border-blue-500 focus:ring-2 focus:ring-blue-100 focus:outline-none"
                                        @input="
                                            emit(
                                                'update:customerName',
                                                (
                                                    $event.target as HTMLInputElement
                                                ).value,
                                            )
                                        "
                                    />
                                    <input
                                        :value="customerLastName"
                                        type="text"
                                        placeholder="Apellidos"
                                        class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm text-slate-900 placeholder:text-slate-500 focus:border-blue-500 focus:ring-2 focus:ring-blue-100 focus:outline-none"
                                        @input="
                                            emit(
                                                'update:customerLastName',
                                                (
                                                    $event.target as HTMLInputElement
                                                ).value,
                                            )
                                        "
                                    />
                                </div>
                                <input
                                    :value="customerEmail"
                                    type="email"
                                    placeholder="Email"
                                    class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm text-slate-900 placeholder:text-slate-500 focus:border-blue-500 focus:ring-2 focus:ring-blue-100 focus:outline-none"
                                    @input="
                                        emit(
                                            'update:customerEmail',
                                            ($event.target as HTMLInputElement)
                                                .value,
                                        )
                                    "
                                />
                                <div
                                    class="grid grid-cols-1 gap-2 sm:grid-cols-2"
                                >
                                    <input
                                        :value="customerPhone"
                                        type="text"
                                        maxlength="9"
                                        placeholder="Celular"
                                        class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm text-slate-900 placeholder:text-slate-500 focus:border-blue-500 focus:ring-2 focus:ring-blue-100 focus:outline-none"
                                        @input="
                                            emit(
                                                'update:customerPhone',
                                                (
                                                    $event.target as HTMLInputElement
                                                ).value,
                                            )
                                        "
                                    />
                                    <input
                                        :value="customerAddress"
                                        type="text"
                                        placeholder="Direccion"
                                        class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm text-slate-900 placeholder:text-slate-500 focus:border-blue-500 focus:ring-2 focus:ring-blue-100 focus:outline-none"
                                        @input="
                                            emit(
                                                'update:customerAddress',
                                                (
                                                    $event.target as HTMLInputElement
                                                ).value,
                                            )
                                        "
                                    />
                                </div>
                            </div>
                        </div>

                        <div>
                            <p
                                class="mb-2 text-xs font-bold tracking-wider text-slate-800 uppercase"
                            >
                                Comprobante
                            </p>
                            <div class="grid grid-cols-2 gap-2">
                                <button
                                    v-for="v in ['ticket', 'invoice'] as const"
                                    :key="v"
                                    type="button"
                                    class="rounded-lg border px-3 py-2 text-xs font-semibold transition"
                                    :class="
                                        voucher === v
                                            ? 'border-blue-600 bg-blue-50 text-blue-800'
                                            : 'border-slate-300 bg-white text-slate-800 hover:bg-slate-50'
                                    "
                                    @click="emit('update:voucher', v)"
                                >
                                    {{ v === 'ticket' ? 'Ticket' : 'Factura' }}
                                </button>
                            </div>
                            <input
                                :value="document"
                                type="text"
                                placeholder="RUC o DNI (opcional)"
                                class="mt-2 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm text-slate-900 placeholder:text-slate-500 focus:border-blue-500 focus:ring-2 focus:ring-blue-100 focus:outline-none"
                                @input="
                                    emit(
                                        'update:document',
                                        ($event.target as HTMLInputElement)
                                            .value,
                                    )
                                "
                            />
                        </div>
                    </div>

                    <div v-if="step === 3" class="space-y-4">
                        <div>
                            <p
                                class="mb-2 text-xs font-bold tracking-wider text-slate-800 uppercase"
                            >
                                Tipo de entrega
                            </p>
                            <div class="grid grid-cols-2 gap-2">
                                <button
                                    v-for="type in [
                                        'store',
                                        'delivery',
                                    ] as const"
                                    :key="type"
                                    type="button"
                                    class="rounded-lg border px-3 py-2 text-xs font-semibold transition"
                                    :class="
                                        deliveryType === type
                                            ? 'border-blue-600 bg-blue-50 text-blue-800'
                                            : 'border-slate-300 bg-white text-slate-800 hover:bg-slate-50'
                                    "
                                    @click="emit('update:deliveryType', type)"
                                >
                                    {{
                                        type === 'store'
                                            ? 'Recojo en tienda'
                                            : 'Entrega a domicilio'
                                    }}
                                </button>
                            </div>
                        </div>

                        <div
                            v-if="deliveryType === 'delivery'"
                            class="space-y-2 rounded-xl border border-slate-200 bg-slate-50 p-3"
                        >
                            <button
                                v-if="canLocate"
                                type="button"
                                class="w-full rounded-lg border border-blue-600 bg-white px-3 py-2 text-xs font-semibold text-blue-700 transition hover:bg-blue-50 disabled:opacity-60"
                                :disabled="locatingCustomer"
                                @click="emit('locate')"
                            >
                                {{
                                    locatingCustomer
                                        ? 'Obteniendo tu ubicación…'
                                        : customerLocated
                                          ? 'Actualizar mi ubicación'
                                          : 'Usar mi ubicación'
                                }}
                            </button>

                            <template v-if="!customerLocated">
                                <label
                                    for="delivery-distance"
                                    class="block text-xs font-semibold text-slate-800"
                                    >{{
                                        canLocate
                                            ? 'O indica la distancia en km'
                                            : 'Distancia aproximada en km'
                                    }}</label
                                >
                                <input
                                    id="delivery-distance"
                                    :value="deliveryDistance"
                                    type="number"
                                    step="0.1"
                                    :min="deliveryConfig.min_km"
                                    :max="deliveryConfig.max_km"
                                    placeholder="Ejemplo: 1.5"
                                    class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm text-slate-900 placeholder:text-slate-500 focus:border-blue-500 focus:ring-2 focus:ring-blue-100 focus:outline-none"
                                    @input="
                                        emit(
                                            'update:deliveryDistance',
                                            ($event.target as HTMLInputElement)
                                                .value
                                                ? Number(
                                                      (
                                                          $event.target as HTMLInputElement
                                                      ).value,
                                                  )
                                                : '',
                                        )
                                    "
                                />
                            </template>

                            <p
                                v-if="locationError"
                                role="alert"
                                class="text-xs font-medium text-amber-700"
                            >
                                {{ locationError }}
                            </p>
                            <p
                                v-if="outOfDeliveryZone"
                                role="alert"
                                class="text-xs font-semibold text-red-700"
                            >
                                Estás a unos {{ estimatedDistance }} km: esta
                                tienda reparte hasta
                                {{ deliveryConfig.max_km }} km. Puedes elegir
                                recojo en tienda.
                            </p>
                            <p
                                v-else-if="estimatedDistance !== null"
                                class="text-xs font-medium text-slate-700 tabular-nums"
                            >
                                Distancia estimada: {{ estimatedDistance }} km ·
                                Delivery: S/ {{ deliveryFee.toFixed(2) }}
                            </p>
                            <p
                                v-else
                                class="text-xs font-medium text-slate-700"
                            >
                                Delivery: S/
                                {{ deliveryConfig.fee_per_km.toFixed(2) }} por
                                km (entre {{ deliveryConfig.min_km }} y
                                {{ deliveryConfig.max_km }} km).
                            </p>
                        </div>

                        <TurnstileWidget
                            v-if="turnstileSiteKey"
                            :key="captchaResetKey"
                            :site-key="turnstileSiteKey"
                            @token="emit('update:captchaToken', $event)"
                        />

                        <div class="rounded-xl bg-slate-900 px-4 py-3">
                            <p class="text-xs font-semibold text-slate-200">
                                Total a pagar
                            </p>
                            <p class="text-2xl font-bold text-white">
                                S/ {{ cartTotal.toFixed(2) }}
                            </p>
                        </div>
                    </div>
                </section>

                <footer class="border-t border-slate-200 px-4 py-4 sm:px-5">
                    <p
                        v-if="checkoutError"
                        class="mb-2 rounded-lg border border-rose-200 bg-rose-50 px-3 py-2 text-xs font-medium text-rose-800"
                    >
                        {{ checkoutError }}
                    </p>
                    <p
                        v-if="checkoutMessage"
                        class="mb-2 rounded-lg border border-blue-200 bg-blue-50 px-3 py-2 text-xs font-medium text-blue-800"
                    >
                        {{ checkoutMessage }}
                    </p>

                    <div class="flex gap-2">
                        <button
                            v-if="step > 1"
                            type="button"
                            class="rounded-lg border border-slate-300 px-4 py-2 text-sm font-semibold text-slate-800 hover:bg-slate-50"
                            @click="goBack"
                        >
                            Atras
                        </button>

                        <button
                            v-if="step < 3"
                            type="button"
                            class="ml-auto rounded-lg bg-blue-600 px-4 py-2 text-sm font-semibold text-white hover:bg-blue-700 disabled:cursor-not-allowed disabled:opacity-50"
                            :disabled="step === 1 ? !canGoStep2 : !canGoStep3"
                            @click="goNext"
                        >
                            Siguiente
                        </button>

                        <button
                            v-else
                            type="button"
                            class="ml-auto rounded-lg bg-emerald-600 px-4 py-2 text-sm font-semibold text-white hover:bg-emerald-700 disabled:cursor-not-allowed disabled:opacity-50"
                            :disabled="!canCheckout"
                            @click="emit('checkout')"
                        >
                            {{
                                checkoutLoading
                                    ? 'Procesando...'
                                    : 'Confirmar compra'
                            }}
                        </button>
                    </div>
                </footer>
            </aside>
        </Transition>
    </Teleport>
</template>

<style scoped>
.fade-enter-active,
.fade-leave-active {
    transition: opacity 0.2s ease;
}

.fade-enter-from,
.fade-leave-to {
    opacity: 0;
}

.slide-enter-active,
.slide-leave-active {
    transition: transform 0.25s ease;
}

.slide-enter-from,
.slide-leave-to {
    transform: translateX(100%);
}
</style>
