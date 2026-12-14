<script setup lang="ts">
import { Minus, Plus, ScanBarcode, Trash2 } from 'lucide-vue-next';
import { computed, useId } from 'vue';
import PosKey from './PosKey.vue';
import { amount, type PosCartItem } from './types';

/**
 * Ticket de la venta en curso. La lista corre dentro de su propio alto (agregar un producto no mueve
 * el total ni el botón Cobrar); la línea recién agregada se marca en el amarillo "ahora".
 */
const props = defineProps<{
    items: PosCartItem[];
    total: number;
    taxableBase: number;
    igv: number;
    /** Desglose del IGV (config/tickets.php); el total no cambia. */
    showIgv?: boolean;
    lastAddedId: string | null;
    lastAddedTick: number;
    disabled?: boolean;
}>();

const emit = defineEmits<{
    quantity: [key: string, quantity: number];
    /** Cambia cómo se cobra la línea: null = unidad, o el id del paquete. */
    presentation: [key: string, presentationId: number | null];
    remove: [key: string];
    clear: [];
    checkout: [];
}>();

const titleId = useId();

const units = computed(() =>
    props.items.reduce((sum, item) => sum + item.cart_quantity, 0),
);

const onQuantityInput = (item: PosCartItem, event: Event) => {
    const value = parseInt((event.target as HTMLInputElement).value, 10);
    if (!Number.isNaN(value)) {
        emit('quantity', item.line_key, value);
    }
};

const onQuantityBlur = (item: PosCartItem, event: Event) => {
    // Un campo vacío o en cero vuelve a la cantidad que quedó en el ticket.
    (event.target as HTMLInputElement).value = String(item.cart_quantity);
};
</script>

<template>
    <section
        :aria-labelledby="titleId"
        class="flex h-full min-h-0 flex-col bg-card text-card-foreground"
    >
        <header
            class="flex min-h-16 items-center justify-between gap-3 border-b border-border px-4 py-2"
        >
            <div class="flex items-stretch gap-3">
                <span
                    aria-hidden="true"
                    class="w-1.5 shrink-0 rounded-full bg-brand"
                />
                <div>
                    <h2 :id="titleId" class="plate-title text-xl">Ticket</h2>
                    <p
                        class="text-sm text-muted-foreground tabular-nums"
                        aria-live="polite"
                    >
                        {{
                            items.length === 0
                                ? 'Sin productos'
                                : `${items.length} ${items.length === 1 ? 'producto' : 'productos'} · ${units} ${units === 1 ? 'unidad' : 'unidades'}`
                        }}
                    </p>
                </div>
            </div>
            <button
                v-if="items.length > 0"
                type="button"
                class="inline-flex min-h-11 items-center gap-1.5 rounded-md px-3 text-sm font-semibold text-muted-foreground hover:bg-accent hover:text-foreground"
                @click="emit('clear')"
            >
                <Trash2 aria-hidden="true" class="size-4" />
                Vaciar
            </button>
        </header>

        <div class="min-h-0 flex-1 overflow-y-auto overscroll-contain">
            <div
                v-if="items.length === 0"
                class="flex h-full min-h-48 flex-col items-center justify-center gap-3 px-6 py-10 text-center"
            >
                <span
                    class="grid size-16 place-items-center rounded-full bg-muted text-muted-foreground"
                >
                    <ScanBarcode aria-hidden="true" class="size-8" />
                </span>
                <p class="text-lg font-semibold text-foreground">
                    Escanea un producto
                </p>
                <p class="max-w-[28ch] text-sm text-muted-foreground">
                    O tócalo en la lista. Cada producto aparece aquí con su
                    precio.
                </p>
            </div>

            <ul v-else class="divide-y divide-border">
                <li
                    v-for="item in items"
                    :key="
                        item.line_key === lastAddedId
                            ? `${item.line_key}-${lastAddedTick}`
                            : item.line_key
                    "
                    class="grid grid-cols-[minmax(0,1fr)_auto] gap-x-3 gap-y-2 px-4 py-3"
                    :class="item.line_key === lastAddedId && 'pos-line-now'"
                >
                    <div class="min-w-0">
                        <p class="truncate font-semibold text-foreground">
                            {{ item.name }}
                        </p>
                        <div
                            v-if="item.sale_presentations?.length"
                            role="group"
                            :aria-label="`Cómo se cobra ${item.name}`"
                            class="my-1 flex flex-wrap gap-1"
                        >
                            <button
                                v-for="option in [
                                    { id: null, label: 'Unidad' },
                                    ...item.sale_presentations.map((p) => ({
                                        id: p.id,
                                        label: `${p.name} x${p.units}`,
                                    })),
                                ]"
                                :key="option.id ?? 0"
                                type="button"
                                class="min-h-9 rounded-full border px-3 text-sm font-semibold transition-colors disabled:opacity-40"
                                :class="
                                    (item.presentation?.id ?? null) ===
                                    option.id
                                        ? 'border-brand bg-brand text-brand-foreground'
                                        : 'border-border bg-background text-foreground hover:bg-accent'
                                "
                                :aria-pressed="
                                    (item.presentation?.id ?? null) ===
                                    option.id
                                "
                                :disabled="disabled"
                                @click="
                                    emit(
                                        'presentation',
                                        item.line_key,
                                        option.id,
                                    )
                                "
                            >
                                {{ option.label }}
                            </button>
                        </div>
                        <p class="text-sm text-muted-foreground tabular-nums">
                            S/ {{ amount(item.final_price) }}
                            {{ item.presentation ? 'c/paquete' : 'c/u' }}
                            <span
                                v-if="
                                    !item.presentation &&
                                    item.promotion_discount > 0
                                "
                                class="ml-1 rounded bg-secondary px-1 font-semibold text-secondary-foreground"
                                >−{{ item.promotion_discount }} %</span
                            >
                        </p>
                    </div>
                    <p
                        class="self-start text-right text-lg font-bold text-foreground tabular-nums"
                    >
                        S/ {{ amount(item.cart_total) }}
                    </p>

                    <div class="flex items-center gap-1">
                        <button
                            type="button"
                            class="grid size-11 place-items-center rounded-md border border-border bg-background text-foreground hover:bg-accent disabled:opacity-40"
                            :aria-label="`Quitar una unidad de ${item.name}`"
                            :disabled="disabled || item.cart_quantity <= 1"
                            @click="
                                emit(
                                    'quantity',
                                    item.line_key,
                                    item.cart_quantity - 1,
                                )
                            "
                        >
                            <Minus aria-hidden="true" class="size-4" />
                        </button>
                        <input
                            :value="item.cart_quantity"
                            type="number"
                            inputmode="numeric"
                            min="1"
                            :max="item.max_quantity"
                            :disabled="disabled"
                            :aria-label="`Cantidad de ${item.name}`"
                            class="h-11 w-14 [appearance:textfield] rounded-md border border-input bg-background text-center text-lg font-semibold text-foreground tabular-nums focus-visible:border-ring [&::-webkit-inner-spin-button]:appearance-none"
                            @input="onQuantityInput(item, $event)"
                            @blur="onQuantityBlur(item, $event)"
                        />
                        <button
                            type="button"
                            class="grid size-11 place-items-center rounded-md border border-border bg-background text-foreground hover:bg-accent disabled:opacity-40"
                            :aria-label="`Agregar una unidad de ${item.name}`"
                            :disabled="
                                disabled ||
                                item.cart_quantity >= item.max_quantity
                            "
                            @click="
                                emit(
                                    'quantity',
                                    item.line_key,
                                    item.cart_quantity + 1,
                                )
                            "
                        >
                            <Plus aria-hidden="true" class="size-4" />
                        </button>
                    </div>
                    <button
                        type="button"
                        class="grid size-11 place-items-center justify-self-end rounded-md text-muted-foreground hover:bg-destructive/10 hover:text-destructive"
                        :aria-label="`Sacar ${item.name} del ticket`"
                        :disabled="disabled"
                        @click="emit('remove', item.line_key)"
                    >
                        <Trash2 aria-hidden="true" class="size-5" />
                    </button>
                </li>
            </ul>
        </div>

        <footer class="border-t border-border px-4 pt-3 pb-4">
            <dl
                v-if="showIgv"
                class="grid grid-cols-[1fr_auto] gap-x-4 gap-y-0.5 text-sm text-muted-foreground tabular-nums"
            >
                <dt>Op. gravada</dt>
                <dd class="text-right">S/ {{ amount(taxableBase) }}</dd>
                <dt>IGV 18 % (incluido)</dt>
                <dd class="text-right">S/ {{ amount(igv) }}</dd>
            </dl>
            <div class="mt-2 flex items-end justify-between gap-3">
                <span class="plate-title pb-1 text-lg text-foreground"
                    >Total</span
                >
                <output
                    class="figure-poster text-5xl text-foreground xl:text-6xl"
                    aria-live="polite"
                >
                    <span class="mr-1 text-2xl">S/</span>{{ amount(total) }}
                </output>
            </div>
            <button
                type="button"
                class="mt-4 flex min-h-16 w-full items-center justify-center gap-3 rounded-lg bg-brand px-5 text-brand-foreground shadow-[0_8px_20px_-10px_var(--brand)] transition-[filter,transform] duration-150 hover:brightness-110 active:translate-y-px disabled:cursor-not-allowed disabled:opacity-40 disabled:shadow-none"
                :disabled="disabled || items.length === 0"
                @click="emit('checkout')"
            >
                <span class="plate-title text-3xl">Cobrar</span>
                <PosKey tone="onBrand">F9</PosKey>
            </button>
        </footer>
    </section>
</template>

<style scoped>
/* La línea recién agregada se enciende en "ahora" y se apaga sola: se ve qué entró sin mover nada. */
.pos-line-now {
    animation: pos-line-now 1400ms cubic-bezier(0.16, 1, 0.3, 1) both;
}

@keyframes pos-line-now {
    from {
        background-color: color-mix(in oklch, var(--now) 45%, transparent);
    }
    to {
        background-color: transparent;
    }
}
</style>
