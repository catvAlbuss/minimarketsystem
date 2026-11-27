<script setup lang="ts">
import { computed, ref } from 'vue';
import type { Product } from '@/composables/useStorefront';
import { categoryIcon } from '@/lib/categoryIcon';
import { tintStyle } from './categoryTint';

/**
 * Foto cuadrada del producto. Sin foto (o si falla), el producto se ve como su categoría:
 * fondo suave en la tinta de la categoría, su icono grande y el nombre de la categoría.
 * Nunca un cuadro gris vacío.
 */
const props = defineProps<{
    product: Product;
    eager?: boolean;
    /** Agotado: la foto se apaga. */
    dimmed?: boolean;
    /** Tamaño del icono del sustituto (las ofertas lo usan más grande). */
    size?: 'md' | 'lg';
}>();

const failed = ref(false);
const icon = computed(() => categoryIcon(props.product.category?.name));
</script>

<template>
    <div
        class="tinted relative aspect-square overflow-hidden"
        :style="tintStyle(product.category?.id)"
    >
        <img
            v-if="product.image && !failed"
            :src="product.image"
            :alt="product.name"
            :loading="eager ? 'eager' : 'lazy'"
            decoding="async"
            width="300"
            height="300"
            class="photo h-full w-full object-contain p-3 mix-blend-multiply transition-transform duration-300 ease-out group-hover:scale-[1.04] dark:mix-blend-normal"
            :class="{ 'opacity-50 grayscale': dimmed }"
            @error="failed = true"
        />
        <div
            v-else
            class="stand-in flex h-full w-full flex-col items-center justify-center gap-2 px-3 text-center transition-transform duration-300 ease-out group-hover:scale-[1.04]"
            :class="{ 'opacity-50 grayscale': dimmed }"
            aria-hidden="true"
        >
            <component
                :is="icon"
                :class="
                    size === 'lg' ? 'size-20 sm:size-24' : 'size-14 sm:size-16'
                "
                :stroke-width="1.5"
            />
            <span
                v-if="product.category"
                class="plate-title line-clamp-1 text-xs tracking-wide opacity-80"
                >{{ product.category.name }}</span
            >
        </div>
    </div>
</template>

<style scoped>
.tinted {
    background: color-mix(in oklab, var(--tint) 11%, var(--card));
}
.tinted:has(.photo) {
    background: color-mix(in oklab, var(--tint) 4%, var(--card));
}
.stand-in {
    color: color-mix(in oklab, var(--tint) 72%, var(--foreground));
}
</style>
