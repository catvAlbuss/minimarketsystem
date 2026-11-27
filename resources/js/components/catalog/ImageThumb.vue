<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import { categoryIcon } from '@/lib/categoryIcon';

/** Miniatura de producto o combo: carga diferida y un marcador si no hay imagen o falla. */
const props = withDefaults(
    defineProps<{
        src?: string | null;
        alt?: string;
        size?: 'sm' | 'md';
        /** Sin foto se muestra el icono de su categoría. */
        category?: string | null;
    }>(),
    { src: null, alt: '', size: 'md', category: null },
);
const icon = computed(() => categoryIcon(props.category));

const failed = ref(false);
watch(
    () => props.src,
    () => (failed.value = false),
);
</script>

<template>
    <span
        class="grid shrink-0 place-items-center overflow-hidden rounded-md border bg-[color-mix(in_oklch,var(--brand)_8%,var(--card))]"
        :class="size === 'sm' ? 'size-10' : 'size-12'"
    >
        <img
            v-if="src && !failed"
            :src="src"
            :alt="alt"
            loading="lazy"
            decoding="async"
            class="size-full object-cover"
            @error="failed = true"
        />
        <component
            :is="icon"
            v-else
            aria-hidden="true"
            class="size-5 text-brand/70"
        />
    </span>
</template>
