<script setup lang="ts">
import { amount, soles } from './format';

/**
 * Precio de cartel: con descuento va en el sticker amarillo "ahora" (S/ pequeño, cifra grande)
 * y el precio regular tachado al lado; sin descuento, la cifra sola.
 */
withDefaults(
    defineProps<{
        price: number;
        regular?: number | null;
        size?: 'md' | 'lg';
    }>(),
    { regular: null, size: 'md' },
);
</script>

<template>
    <div class="flex flex-wrap items-end gap-x-2 gap-y-1">
        <p
            class="inline-flex items-baseline gap-0.5 leading-none"
            :class="
                regular
                    ? 'rounded-md bg-now px-2 pt-1.5 pb-1 text-now-foreground'
                    : ''
            "
        >
            <span class="sr-only">{{ regular ? 'Ahora' : 'Precio' }}</span>
            <span
                class="font-bold"
                :class="size === 'lg' ? 'text-base' : 'text-sm'"
                >S/</span
            >
            <span
                class="figure-poster"
                :class="size === 'lg' ? 'text-[2.25rem]' : 'text-[1.75rem]'"
                >{{ amount(price) }}</span
            >
        </p>
        <p
            v-if="regular"
            class="pb-1 text-xs leading-tight text-muted-foreground tabular-nums"
        >
            <span class="block">Precio regular</span>
            <s>{{ soles(regular) }}</s>
        </p>
    </div>
</template>
