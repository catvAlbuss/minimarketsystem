<script setup lang="ts">
import { ImageOff } from 'lucide-vue-next';
import { ref, watch } from 'vue';

/** Miniatura de producto o combo: carga diferida y un marcador si no hay imagen o falla. */
const props = withDefaults(
    defineProps<{ src?: string | null; alt?: string; size?: 'sm' | 'md' }>(),
    { src: null, alt: '', size: 'md' },
);

const failed = ref(false);
watch(
    () => props.src,
    () => (failed.value = false),
);
</script>

<template>
    <span
        class="grid shrink-0 place-items-center overflow-hidden rounded-md border bg-muted"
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
        <ImageOff
            v-else
            aria-hidden="true"
            class="size-5 text-muted-foreground"
        />
    </span>
</template>
