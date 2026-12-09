<script setup lang="ts">
import { Plus, TriangleAlert } from 'lucide-vue-next';
import { computed } from 'vue';
import type { Product, StorePack } from '@/composables/useStorefront';
import AddToCart from './AddToCart.vue';
import DiscountSeal from './DiscountSeal.vue';
import { soles } from './format';
import PriceTag from './PriceTag.vue';
import ProductImage from './ProductImage.vue';

/**
 * Tarjeta de retail: imagen cuadrada (o el sustituto de su categoría), sello circular de
 * descuento, nombre en 2 líneas, precio de cartel con el regular tachado y "Agregar".
 */
const props = defineProps<{
    product: Product;
    quantity: number;
    /** Carga la imagen sin esperar (primeras tarjetas visibles). */
    eager?: boolean;
    /** Paquetes de este producto en el carrito (six pack, paquete x20). */
    packQuantityOf?: (productId: number, presentationId: number) => number;
}>();

const emit = defineEmits<{
    add: [product: Product, presentation?: StorePack | null];
    decrease: [productId: number];
}>();

/** Six pack, paquete x20…: se agregan con su propio botón y su precio (docs/04 §11). */
/** Unidades sueltas y paquetes de este producto en el carrito (el tope por pedido es por producto). */
const articles = computed(
    () =>
        props.quantity +
        (props.product.presentations ?? []).reduce(
            (sum, pack) =>
                sum + (props.packQuantityOf?.(props.product.id, pack.id) ?? 0),
            0,
        ),
);

const packs = computed(() =>
    props.product.availability === 'out'
        ? []
        : (props.product.presentations ?? []),
);

const isOut = computed(() => props.product.availability === 'out');
const hasDiscount = computed(
    () => props.product.promotion_discount > 0 && !isOut.value,
);
const nameId = computed(() => `product-${props.product.id}-name`);
</script>

<template>
    <article
        class="group relative flex h-full flex-col overflow-hidden rounded-xl border border-border bg-card text-card-foreground transition-[box-shadow,border-color] duration-200 hover:border-transparent hover:shadow-[0_12px_28px_-14px_color-mix(in_oklch,var(--foreground)_40%,transparent)]"
        :aria-labelledby="nameId"
    >
        <div class="relative">
            <ProductImage :product="product" :eager="eager" :dimmed="isOut" />
            <DiscountSeal
                v-if="hasDiscount"
                :percent="product.promotion_discount"
                class="absolute top-2 right-2"
            />
            <span
                v-if="isOut"
                class="absolute inset-x-0 bottom-0 bg-foreground/85 py-1.5 text-center text-sm font-semibold text-background"
            >
                Agotado
            </span>
        </div>

        <div class="flex flex-1 flex-col gap-2.5 p-3 sm:p-3.5">
            <div>
                <p
                    v-if="product.category && product.image"
                    class="truncate text-xs font-medium text-muted-foreground"
                >
                    {{ product.category.name }}
                </p>
                <h3
                    :id="nameId"
                    class="mt-0.5 line-clamp-2 min-h-[2.5em] text-sm leading-tight font-semibold text-pretty"
                    :title="product.name"
                >
                    {{ product.name }}
                </h3>
            </div>

            <div class="mt-auto space-y-1.5">
                <PriceTag
                    :price="product.final_price"
                    :regular="hasDiscount ? product.unit_price : null"
                />
                <p
                    v-if="product.is_alcoholic"
                    class="text-xs font-semibold text-muted-foreground"
                >
                    +18 · Venta solo a mayores de edad
                </p>
                <p
                    v-if="product.availability === 'low'"
                    class="flex items-center gap-1 text-xs font-semibold"
                >
                    <TriangleAlert
                        class="size-3.5 shrink-0 text-warning"
                        aria-hidden="true"
                    />
                    Quedan pocas unidades
                </p>
            </div>

            <AddToCart
                :product="product"
                :quantity="quantity"
                :articles="articles"
                @add="emit('add', $event)"
                @decrease="emit('decrease', $event)"
            />
            <ul v-if="packs.length" class="space-y-1.5">
                <li v-for="pack in packs" :key="pack.id">
                    <button
                        type="button"
                        class="flex min-h-11 w-full items-center gap-2 rounded-full border border-border px-3 text-left text-sm hover:border-brand hover:bg-brand/5 disabled:opacity-40"
                        :aria-label="`Agregar ${pack.name} de ${product.name} (${pack.units} unidades) a ${soles(pack.price)}`"
                        :disabled="articles >= product.max_quantity"
                        @click="emit('add', product, pack)"
                    >
                        <Plus
                            class="size-4 shrink-0 text-brand"
                            aria-hidden="true"
                        />
                        <span class="min-w-0 flex-1 truncate font-semibold"
                            >{{ pack.name }} x{{ pack.units }}</span
                        >
                        <span class="font-bold tabular-nums">{{
                            soles(pack.price)
                        }}</span>
                        <span
                            v-if="packQuantityOf?.(product.id, pack.id)"
                            class="rounded-full bg-brand px-1.5 text-xs font-bold text-brand-foreground tabular-nums"
                            >{{ packQuantityOf(product.id, pack.id) }}</span
                        >
                    </button>
                </li>
            </ul>
        </div>
    </article>
</template>
