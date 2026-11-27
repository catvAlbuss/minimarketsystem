<script setup lang="ts">
import { ChevronLeft, ChevronRight } from 'lucide-vue-next';
import { nextTick, watch } from 'vue';
import { Skeleton } from '@/components/ui/skeleton';
import { useScrollTrack } from './useScrollTrack';

/**
 * Góndola horizontal (Ofertas, Combos): desliza con el dedo en el celular y con flechas en la PC.
 * El contenido llega por el slot como <li>; si no hay nada que mostrar, la sección no se dibuja.
 */
const props = defineProps<{
    id: string;
    title: string;
    description?: string;
    loading: boolean;
    /** Ancho de cada tarjeta de esqueleto mientras carga. */
    itemClass?: string;
    /** Cantidad de elementos: al cambiar se recalculan las flechas. */
    count: number;
}>();

const { track, canPrev, canNext, scrollPage, update } = useScrollTrack();
watch(
    () => props.count,
    () => nextTick(update),
);

const arrow =
    'hidden size-11 items-center justify-center rounded-full border border-border bg-card text-foreground transition-colors hover:bg-secondary disabled:pointer-events-none disabled:opacity-40 md:flex';
</script>

<template>
    <section :aria-labelledby="`${id}-title`" :aria-busy="loading">
        <div class="mb-3 flex items-end justify-between gap-4">
            <div class="min-w-0">
                <h2
                    :id="`${id}-title`"
                    class="plate-title text-3xl text-balance sm:text-4xl"
                >
                    {{ title }}
                </h2>
                <p
                    v-if="description"
                    class="mt-1 text-sm text-muted-foreground"
                >
                    {{ description }}
                </p>
            </div>
            <div class="flex shrink-0 gap-2">
                <button
                    type="button"
                    :class="arrow"
                    :disabled="!canPrev"
                    :aria-label="`Ver anteriores en ${title}`"
                    :aria-controls="`${id}-track`"
                    @click="scrollPage(-1)"
                >
                    <ChevronLeft class="size-5" aria-hidden="true" />
                </button>
                <button
                    type="button"
                    :class="arrow"
                    :disabled="!canNext"
                    :aria-label="`Ver más en ${title}`"
                    :aria-controls="`${id}-track`"
                    @click="scrollPage(1)"
                >
                    <ChevronRight class="size-5" aria-hidden="true" />
                </button>
            </div>
        </div>

        <ul
            :id="`${id}-track`"
            ref="track"
            class="shelf -mx-4 flex snap-x snap-mandatory scroll-px-4 gap-4 overflow-x-auto px-4 pb-2 sm:-mx-6 sm:scroll-px-6 sm:px-6"
        >
            <template v-if="loading">
                <li
                    v-for="n in 6"
                    :key="n"
                    :class="itemClass"
                    class="shrink-0 snap-start"
                    aria-hidden="true"
                >
                    <div
                        class="overflow-hidden rounded-lg border border-border bg-card"
                    >
                        <Skeleton class="aspect-square rounded-none" />
                        <div class="space-y-2 p-3">
                            <Skeleton class="h-4 w-full" />
                            <Skeleton class="h-7 w-1/2" />
                            <Skeleton class="h-11 w-full" />
                        </div>
                    </div>
                </li>
            </template>
            <slot v-else />
        </ul>
    </section>
</template>

<style scoped>
.shelf {
    scrollbar-width: none;
    overscroll-behavior-x: contain;
}
.shelf::-webkit-scrollbar {
    display: none;
}
</style>
