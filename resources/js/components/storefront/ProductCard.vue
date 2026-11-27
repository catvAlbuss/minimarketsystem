<script setup lang="ts">
import { ImageOff, Minus, Plus, TriangleAlert } from 'lucide-vue-next';
import { computed, ref } from 'vue';
import type { Product } from '@/composables/useStorefront';
import { amount, soles } from './format';

/**
 * Tarjeta de retail: foto cuadrada sobre fondo neutro, nombre en 2 líneas, precio de cartel y
 * "Agregar" que se vuelve − 1 + en el mismo lugar (misma altura: no salta nada al agregar).
 */
const props = defineProps<{
    product: Product;
    quantity: number;
    /** Carga la imagen sin esperar (primeras tarjetas visibles). */
    eager?: boolean;
}>();

const emit = defineEmits<{
    add: [product: Product];
    decrease: [productId: number];
}>();

const imageFailed = ref(false);
const hasDiscount = computed(() => props.product.promotion_discount > 0);
const isOut = computed(() => props.product.availability === 'out');
const atMax = computed(() => props.quantity >= props.product.max_quantity);
const nameId = computed(() => `product-${props.product.id}-name`);
</script>

<template>
    <article
        class="group relative flex h-full flex-col overflow-hidden rounded-lg border border-border bg-card text-card-foreground transition-shadow duration-200 hover:shadow-[0_8px_24px_-12px_color-mix(in_oklch,var(--foreground)_30%,transparent)]"
        :aria-labelledby="nameId"
    >
        <div
            class="relative aspect-square overflow-hidden bg-secondary dark:bg-foreground/90"
        >
            <img
                v-if="product.image && !imageFailed"
                :src="product.image"
                :alt="product.name"
                :loading="eager ? 'eager' : 'lazy'"
                decoding="async"
                width="300"
                height="300"
                class="h-full w-full object-contain p-3 mix-blend-multiply transition-transform duration-300 ease-out group-hover:scale-[1.03] dark:mix-blend-normal"
                :class="{ 'opacity-50 grayscale': isOut }"
                @error="imageFailed = true"
            />
            <div
                v-else
                class="flex h-full w-full flex-col items-center justify-center gap-1.5 text-muted-foreground dark:text-background/70"
            >
                <ImageOff class="size-7" aria-hidden="true" />
                <span class="text-xs font-medium">Sin foto</span>
            </div>

            <span
                v-if="hasDiscount && !isOut"
                class="figure-poster absolute top-2 left-2 rounded-sm bg-destructive px-1.5 py-1 text-base text-destructive-foreground"
            >
                -{{ product.promotion_discount }}%
            </span>
            <span
                v-if="isOut"
                class="absolute inset-x-0 bottom-0 bg-foreground/85 py-1.5 text-center text-sm font-semibold text-background"
            >
                Agotado
            </span>
        </div>

        <div class="flex flex-1 flex-col gap-2 p-3">
            <p
                v-if="product.category"
                class="truncate text-xs text-muted-foreground"
            >
                {{ product.category.name }}
            </p>
            <h3
                :id="nameId"
                class="line-clamp-2 min-h-[2.5em] text-sm leading-tight font-medium text-pretty"
                :title="product.name"
            >
                {{ product.name }}
            </h3>

            <div class="mt-auto">
                <p
                    v-if="hasDiscount"
                    class="text-xs text-muted-foreground tabular-nums"
                >
                    <span class="sr-only">Antes</span>
                    <s>{{ soles(product.unit_price) }}</s>
                </p>
                <p class="flex items-baseline gap-1 leading-none">
                    <span class="sr-only">{{
                        hasDiscount ? 'Ahora' : 'Precio'
                    }}</span>
                    <span class="text-sm font-semibold">S/</span>
                    <span class="figure-poster text-[1.75rem]">{{
                        amount(product.final_price)
                    }}</span>
                </p>
                <p
                    v-if="product.availability === 'low'"
                    class="mt-1.5 flex items-center gap-1 text-xs font-semibold"
                >
                    <TriangleAlert
                        class="size-3.5 shrink-0 text-warning"
                        aria-hidden="true"
                    />
                    Quedan pocas unidades
                </p>
            </div>

            <div class="h-11">
                <button
                    v-if="isOut"
                    type="button"
                    disabled
                    class="h-11 w-full rounded-md border border-border text-sm font-semibold text-muted-foreground"
                >
                    Sin stock
                </button>
                <button
                    v-else-if="quantity === 0"
                    type="button"
                    class="add-button inline-flex h-11 w-full items-center justify-center gap-1.5 rounded-md bg-brand text-sm font-semibold text-brand-foreground transition-[filter,transform] hover:brightness-95 active:scale-[0.98]"
                    :aria-label="`Agregar ${product.name}`"
                    @click="emit('add', product)"
                >
                    <Plus class="size-4" aria-hidden="true" />
                    Agregar
                </button>
                <div
                    v-else
                    class="stepper flex h-11 items-stretch overflow-hidden rounded-md border-2 border-brand"
                    role="group"
                    :aria-label="`Cantidad de ${product.name}`"
                >
                    <button
                        type="button"
                        class="flex w-11 shrink-0 items-center justify-center text-foreground transition-colors hover:bg-secondary"
                        :aria-label="
                            quantity === 1
                                ? `Quitar ${product.name}`
                                : `Quitar una unidad de ${product.name}`
                        "
                        @click="emit('decrease', product.id)"
                    >
                        <Minus class="size-4" aria-hidden="true" />
                    </button>
                    <output
                        class="flex flex-1 items-center justify-center text-base font-bold tabular-nums"
                        >{{ quantity }}</output
                    >
                    <button
                        type="button"
                        class="flex w-11 shrink-0 items-center justify-center bg-brand text-brand-foreground transition-[filter] hover:brightness-95 disabled:cursor-not-allowed disabled:opacity-40"
                        :disabled="atMax"
                        :aria-label="
                            atMax
                                ? `Llegaste al máximo por pedido de ${product.name}`
                                : `Agregar una unidad de ${product.name}`
                        "
                        @click="emit('add', product)"
                    >
                        <Plus class="size-4" aria-hidden="true" />
                    </button>
                </div>
            </div>
        </div>
    </article>
</template>

<style scoped>
.stepper {
    animation: stepper-in 260ms cubic-bezier(0.16, 1, 0.3, 1) both;
}

@keyframes stepper-in {
    from {
        clip-path: inset(0 50% 0 50% round 0.375rem);
        opacity: 0.4;
    }
    to {
        clip-path: inset(0 0 0 0 round 0.375rem);
        opacity: 1;
    }
}
</style>
