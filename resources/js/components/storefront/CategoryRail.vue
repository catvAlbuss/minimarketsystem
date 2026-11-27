<script setup lang="ts">
import { ChevronLeft, ChevronRight, LayoutGrid } from 'lucide-vue-next';
import { nextTick, watch } from 'vue';
import type { Category } from '@/composables/useStorefront';
import { categoryIcon } from '@/lib/categoryIcon';
import { tintStyle } from './categoryTint';
import { useScrollTrack } from './useScrollTrack';

/**
 * Accesos a categorías: círculo con el icono del pasillo y su nombre debajo. Se desliza con el
 * dedo; en la PC, flechas si no caben todas. La elegida queda con anillo de la marca.
 */
const props = defineProps<{
    categories: Category[];
    selectedCategoryId: number | null;
    loading: boolean;
}>();

const emit = defineEmits<{
    'update:category': [id: number | null];
}>();

const { track, canPrev, canNext, scrollPage, update } = useScrollTrack();
watch(
    () => props.categories.length,
    () => nextTick(update),
);

const arrow =
    'absolute top-8 z-10 hidden size-10 -translate-y-1/2 items-center justify-center rounded-full border border-border bg-card shadow-[0_4px_12px_-6px_color-mix(in_oklch,var(--foreground)_40%,transparent)] hover:bg-secondary md:flex';
</script>

<template>
    <section aria-labelledby="categories-title" class="relative">
        <h2 id="categories-title" class="sr-only" tabindex="-1">Categorías</h2>
        <div
            v-if="loading && categories.length === 0"
            class="flex gap-4 overflow-hidden sm:gap-6"
            aria-hidden="true"
        >
            <div
                v-for="n in 7"
                :key="n"
                class="flex w-20 shrink-0 flex-col items-center gap-2 sm:w-24"
            >
                <span class="size-16 animate-pulse rounded-full bg-muted" />
                <span class="h-3 w-16 animate-pulse rounded-sm bg-muted" />
            </div>
        </div>
        <template v-else>
            <button
                v-if="canPrev"
                type="button"
                :class="arrow"
                class="-left-3"
                aria-label="Ver categorías anteriores"
                @click="scrollPage(-1)"
            >
                <ChevronLeft class="size-5" aria-hidden="true" />
            </button>
            <ul
                ref="track"
                class="rail -mx-4 flex snap-x gap-1 overflow-x-auto px-4 sm:-mx-6 sm:gap-3 sm:px-6"
            >
                <li class="snap-start lg:min-w-24 lg:flex-1">
                    <button
                        type="button"
                        class="tile group flex w-20 flex-col items-center gap-2 rounded-xl py-1 sm:w-24 lg:w-full"
                        :aria-pressed="selectedCategoryId === null"
                        @click="emit('update:category', null)"
                    >
                        <span
                            class="flex size-16 items-center justify-center rounded-full bg-brand text-brand-foreground transition-transform duration-200 group-hover:-translate-y-0.5"
                            :class="{
                                'ring-2 ring-brand ring-offset-2 ring-offset-background':
                                    selectedCategoryId === null,
                            }"
                        >
                            <LayoutGrid class="size-7" aria-hidden="true" />
                        </span>
                        <span
                            class="text-center text-xs leading-tight font-semibold sm:text-sm"
                            >Todo</span
                        >
                    </button>
                </li>
                <li
                    v-for="category in categories"
                    :key="category.id"
                    class="snap-start lg:min-w-24 lg:flex-1"
                >
                    <button
                        type="button"
                        class="tile group flex w-20 flex-col items-center gap-2 rounded-xl py-1 sm:w-24 lg:w-full"
                        :aria-pressed="selectedCategoryId === category.id"
                        @click="emit('update:category', category.id)"
                    >
                        <span
                            class="icon flex size-16 items-center justify-center rounded-full transition-transform duration-200 group-hover:-translate-y-0.5"
                            :class="{
                                'ring-2 ring-brand ring-offset-2 ring-offset-background':
                                    selectedCategoryId === category.id,
                            }"
                            :style="tintStyle(category.id)"
                        >
                            <component
                                :is="categoryIcon(category.name)"
                                class="size-7"
                                :stroke-width="1.75"
                                aria-hidden="true"
                            />
                        </span>
                        <span
                            class="line-clamp-2 text-center text-xs leading-tight font-semibold text-balance sm:text-sm"
                            :class="{
                                'text-brand dark:text-foreground':
                                    selectedCategoryId === category.id,
                            }"
                            >{{ category.name }}</span
                        >
                    </button>
                </li>
            </ul>
            <button
                v-if="canNext"
                type="button"
                :class="arrow"
                class="-right-3"
                aria-label="Ver más categorías"
                @click="scrollPage(1)"
            >
                <ChevronRight class="size-5" aria-hidden="true" />
            </button>
        </template>
    </section>
</template>

<style scoped>
.rail {
    scrollbar-width: none;
}
.rail::-webkit-scrollbar {
    display: none;
}
.icon {
    background: color-mix(in oklab, var(--tint) 13%, var(--card));
    color: color-mix(in oklab, var(--tint) 75%, var(--foreground));
    border: 1px solid color-mix(in oklab, var(--tint) 18%, transparent);
}
</style>
