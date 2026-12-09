<script setup lang="ts">
import { Minus, Plus } from 'lucide-vue-next';
import { computed } from 'vue';
import type { Product } from '@/composables/useStorefront';

/**
 * "Agregar" que se vuelve − 1 + en el mismo lugar y a la misma altura (44 px): al agregar no se
 * mueve nada en la tarjeta. Agotado muestra "Sin stock" deshabilitado.
 */
const props = defineProps<{
    product: Product;
    quantity: number;
    /** Artículos del producto en el carrito con sus paquetes: el tope es por producto. */
    articles?: number;
}>();

const emit = defineEmits<{
    add: [product: Product];
    decrease: [productId: number];
}>();

const isOut = computed(() => props.product.availability === 'out');
const atMax = computed(
    () => (props.articles ?? props.quantity) >= props.product.max_quantity,
);
</script>

<template>
    <div class="h-11">
        <button
            v-if="isOut"
            type="button"
            disabled
            class="h-11 w-full rounded-full border border-border text-sm font-semibold text-muted-foreground"
        >
            Sin stock
        </button>
        <button
            v-else-if="quantity === 0"
            type="button"
            class="inline-flex h-11 w-full items-center justify-center gap-1.5 rounded-full bg-brand text-sm font-bold text-brand-foreground transition-[filter,transform] duration-150 hover:brightness-95 active:scale-[0.97]"
            :aria-label="`Agregar ${product.name}`"
            @click="emit('add', product)"
        >
            <Plus class="size-4" aria-hidden="true" />
            Agregar
        </button>
        <div
            v-else
            class="stepper flex h-11 items-stretch overflow-hidden rounded-full border-2 border-brand bg-card"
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
                class="flex flex-1 items-center justify-center text-base font-bold text-foreground tabular-nums"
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
</template>

<style scoped>
.stepper {
    animation: stepper-in 260ms cubic-bezier(0.16, 1, 0.3, 1) both;
}

@keyframes stepper-in {
    from {
        clip-path: inset(0 40% 0 40% round 999px);
        opacity: 0.4;
    }
    to {
        clip-path: inset(0 0 0 0 round 999px);
        opacity: 1;
    }
}
</style>
