<script setup lang="ts">
import { computed } from 'vue';

/**
 * Ranking con barras horizontales hechas en HTML: cada fila dice su nombre y su cifra en texto, la
 * barra solo ayuda a comparar. Sirve igual en el celular (una columna) que en la PC.
 */
export type BarItem = {
    key: string | number;
    label: string;
    value: number;
    display: string;
    detail?: string;
    ink?: string;
};

const props = withDefaults(
    defineProps<{
        items: BarItem[];
        ranked?: boolean;
        /** Valor de referencia (por ejemplo, el promedio): se dibuja como una línea vertical. */
        reference?: number | null;
        referenceLabel?: string;
    }>(),
    { ranked: true, reference: null, referenceLabel: '' },
);

const max = computed(() =>
    Math.max(...props.items.map((item) => item.value), props.reference ?? 0, 0),
);
const width = (value: number) =>
    max.value > 0 ? `${Math.max((value / max.value) * 100, 1.5)}%` : '0%';
</script>

<template>
    <ol class="divide-y divide-border">
        <li
            v-for="(item, index) in items"
            :key="item.key"
            class="grid grid-cols-[auto_minmax(0,1fr)] items-start gap-x-3 px-4 py-3 sm:px-5"
        >
            <span
                v-if="ranked"
                class="figure-poster w-7 pt-0.5 text-right text-xl text-muted-foreground"
                >{{ index + 1 }}</span
            >
            <span v-else class="w-0" aria-hidden="true" />
            <div class="min-w-0">
                <div class="flex items-baseline justify-between gap-3">
                    <p
                        class="min-w-0 font-semibold break-words text-foreground"
                    >
                        {{ item.label }}
                        <slot name="badge" :item="item" />
                    </p>
                    <p
                        class="shrink-0 text-right text-base font-semibold text-foreground tabular-nums"
                    >
                        {{ item.display }}
                    </p>
                </div>
                <div
                    class="relative mt-1.5 h-3 rounded-sm bg-muted"
                    aria-hidden="true"
                >
                    <span
                        class="absolute inset-y-0 left-0 rounded-sm transition-[width] duration-500 ease-out"
                        :style="{
                            width: width(item.value),
                            background: item.ink ?? 'var(--brand)',
                        }"
                    />
                    <span
                        v-if="reference"
                        class="absolute -inset-y-1 w-0.5 bg-foreground"
                        :style="{ left: width(reference) }"
                    />
                </div>
                <p
                    v-if="item.detail || $slots.detail"
                    class="mt-1 text-sm text-muted-foreground tabular-nums"
                >
                    <slot name="detail" :item="item">{{ item.detail }}</slot>
                </p>
            </div>
        </li>
    </ol>
    <p
        v-if="reference && referenceLabel"
        class="flex items-center gap-2 border-t border-border px-4 py-3 text-sm text-muted-foreground sm:px-5"
    >
        <span aria-hidden="true" class="h-4 w-0.5 bg-foreground" />
        {{ referenceLabel }}
    </p>
</template>
