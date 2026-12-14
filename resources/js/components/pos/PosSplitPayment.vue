<script setup lang="ts">
import { computed, onMounted, ref } from 'vue';
import { amount, toneText, type PaymentMethod } from './types';

/**
 * Pago dividido (docs/04 §16): el cajero escribe cuánto paga con el primer medio y el resto se calcula
 * solo en el segundo. Así cada parte entra en su medio y la caja cuadra.
 */
const props = defineProps<{
    methods: { value: PaymentMethod; label: string }[];
    first: PaymentMethod;
    /** Lo que falta pagar con el segundo medio; null si el monto escrito no sirve. */
    rest: number | null;
    total: number;
}>();

const emit = defineEmits<{ submit: [] }>();

const firstAmount = defineModel<number | ''>('firstAmount', { required: true });
const second = defineModel<PaymentMethod>('second', { required: true });

const input = ref<HTMLInputElement | null>(null);
const focus = () => input.value?.focus();
onMounted(focus);
defineExpose({ focus });

const firstLabel = computed(
    () => props.methods.find((m) => m.value === props.first)?.label,
);
const others = computed(() =>
    props.methods.filter((m) => m.value !== props.first),
);
const invalid = computed(() => firstAmount.value !== '' && props.rest === null);
</script>

<template>
    <div class="grid gap-4 rounded-lg bg-muted p-4 sm:grid-cols-2">
        <div class="space-y-2">
            <label for="pos-split-amount" class="block text-sm font-semibold"
                >Paga con {{ firstLabel }}</label
            >
            <div class="relative">
                <span
                    aria-hidden="true"
                    class="pointer-events-none absolute inset-y-0 left-3 grid place-items-center text-lg font-semibold text-muted-foreground"
                    >S/</span
                >
                <input
                    id="pos-split-amount"
                    ref="input"
                    v-model.number="firstAmount"
                    type="number"
                    inputmode="decimal"
                    min="0"
                    step="0.10"
                    placeholder="0.00"
                    class="h-14 w-full rounded-md border border-input bg-background pr-3 pl-10 text-2xl font-semibold text-foreground tabular-nums placeholder:text-muted-foreground/60 focus-visible:border-ring"
                    :aria-invalid="invalid || undefined"
                    aria-describedby="pos-split-help"
                    @keydown.enter.prevent="emit('submit')"
                />
            </div>
            <p
                id="pos-split-help"
                class="text-sm"
                :class="
                    invalid
                        ? ['font-medium', toneText.destructive]
                        : 'text-muted-foreground'
                "
            >
                {{
                    invalid
                        ? `Escribe un monto menor que S/ ${amount(total)}.`
                        : 'Solo la parte que paga con este medio.'
                }}
            </p>
        </div>

        <div class="space-y-2">
            <p id="pos-split-rest" class="text-sm font-semibold">
                El resto con
            </p>
            <div
                role="radiogroup"
                aria-labelledby="pos-split-rest"
                class="grid grid-cols-3 gap-2"
            >
                <button
                    v-for="method in others"
                    :key="method.value"
                    type="button"
                    role="radio"
                    :aria-checked="second === method.value"
                    class="min-h-11 rounded-md border-2 px-1 text-sm font-semibold"
                    :class="
                        second === method.value
                            ? 'border-brand bg-brand text-brand-foreground'
                            : 'border-border bg-background hover:border-brand/60'
                    "
                    @click="second = method.value"
                >
                    {{ method.label }}
                </button>
            </div>
            <p
                class="figure-poster text-4xl"
                :class="
                    rest === null
                        ? 'text-muted-foreground/60'
                        : 'text-foreground'
                "
                aria-live="polite"
            >
                {{ rest === null ? '—' : `S/ ${amount(rest)}` }}
            </p>
        </div>
    </div>
</template>
