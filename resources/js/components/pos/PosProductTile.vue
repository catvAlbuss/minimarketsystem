<script setup lang="ts">
import { TriangleAlert } from 'lucide-vue-next';
import { computed, ref } from 'vue';
import { categoryIcon } from '@/lib/categoryIcon';
import { amount, LOW_STOCK, toneText, type PosProduct } from './types';

/**
 * Producto en la grilla de la caja: se toca y entra al ticket. El precio se lee a distancia; el stock
 * se dice con texto (no solo con color) y lo agotado se estampa, no se esconde.
 */
const props = defineProps<{ product: PosProduct; inCart: number }>();
defineEmits<{ add: [product: PosProduct] }>();

const imageFailed = ref(false);
// Sin foto: el icono de su categoría sobre un tinte de la marca (no un cuadro gris).
const icon = computed(() => categoryIcon(props.product.category?.name));
const soldOut = computed(() => props.product.stock <= 0);
const remaining = computed(() => props.product.stock - props.inCart);
const lowStock = computed(
    () =>
        !soldOut.value &&
        props.product.stock <= (props.product.low_stock_at ?? LOW_STOCK),
);
</script>

<template>
    <button
        type="button"
        :disabled="soldOut"
        :aria-label="`${product.name}, S/ ${amount(product.final_price)}${soldOut ? ', agotado' : `, quedan ${product.stock}`}`"
        class="group relative flex min-h-44 flex-col overflow-hidden rounded-lg border border-border bg-card text-left text-card-foreground transition-[border-color,box-shadow,transform] duration-150 ease-out hover:border-brand hover:shadow-[0_6px_16px_-8px_color-mix(in_oklch,var(--rail)_35%,transparent)] active:translate-y-px disabled:cursor-not-allowed disabled:hover:border-border disabled:hover:shadow-none"
        @click="$emit('add', product)"
    >
        <span
            class="relative grid h-20 place-items-center bg-[color-mix(in_oklch,var(--brand)_8%,var(--card))]"
            :class="soldOut && 'opacity-50'"
        >
            <img
                v-if="product.image && !imageFailed"
                :src="product.image"
                alt=""
                loading="lazy"
                decoding="async"
                width="80"
                height="80"
                class="size-full object-contain p-1.5"
                @error="imageFailed = true"
            />
            <component
                :is="icon"
                v-else
                aria-hidden="true"
                class="size-9 text-brand/70"
                stroke-width="1.5"
            />
            <span
                v-if="inCart > 0"
                class="absolute top-1.5 right-1.5 grid h-7 min-w-7 place-items-center rounded-full bg-now px-1.5 text-sm font-bold text-now-foreground tabular-nums"
            >
                <span class="sr-only">En el ticket:</span>{{ inCart }}
            </span>
        </span>

        <span class="flex flex-1 flex-col gap-2 p-3">
            <span
                class="line-clamp-2 text-[0.95rem] leading-snug font-semibold"
                :class="soldOut ? 'text-muted-foreground' : 'text-foreground'"
            >
                {{ product.name }}
            </span>

            <span class="mt-auto flex items-end justify-between gap-2">
                <span class="min-w-0">
                    <span
                        v-if="product.promotion_discount > 0"
                        class="block text-xs text-muted-foreground tabular-nums line-through"
                    >
                        S/ {{ amount(product.unit_price) }}
                    </span>
                    <span
                        class="figure-poster block text-[1.75rem] whitespace-nowrap"
                        :class="
                            soldOut
                                ? 'text-muted-foreground'
                                : 'text-foreground'
                        "
                    >
                        <span class="mr-0.5 text-base font-bold">S/</span
                        >{{ amount(product.final_price) }}
                    </span>
                </span>
            </span>

            <span
                v-if="soldOut"
                class="plate-title pointer-events-none absolute top-6 left-1/2 -translate-x-1/2 -rotate-6 rounded border-2 border-destructive bg-card px-2 py-0.5 text-lg text-destructive"
            >
                Agotado
            </span>
            <span
                v-else
                class="flex items-center gap-1 text-sm font-medium tabular-nums"
                :class="lowStock ? toneText.warning : 'text-muted-foreground'"
            >
                <TriangleAlert
                    v-if="lowStock"
                    aria-hidden="true"
                    class="size-4 shrink-0"
                />
                {{
                    lowStock
                        ? `Quedan ${remaining > 0 ? remaining : 0}`
                        : `${remaining} en stock`
                }}
            </span>
        </span>
    </button>
</template>
