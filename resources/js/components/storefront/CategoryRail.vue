<script setup lang="ts">
import { Skeleton } from '@/components/ui/skeleton';
import type { Category } from '@/composables/useStorefront';

/**
 * Accesos a categorías como rótulos de pasillo: se deslizan en el celular y se acomodan en filas
 * en la PC. Solo hay nombre (las categorías no traen imagen), así que el rótulo es tipográfico.
 */
defineProps<{
    categories: Category[];
    selectedCategoryId: number | null;
    loading: boolean;
}>();

const emit = defineEmits<{
    'update:category': [id: number | null];
}>();

const chip =
    'plate-title flex min-h-11 shrink-0 snap-start items-center rounded-md border px-4 text-base transition-colors';
</script>

<template>
    <section aria-labelledby="categories-title">
        <h2
            id="categories-title"
            class="plate-title mb-3 text-2xl sm:text-3xl"
            tabindex="-1"
        >
            Categorías
        </h2>
        <div
            v-if="loading && categories.length === 0"
            class="flex gap-2 overflow-hidden"
            aria-hidden="true"
        >
            <Skeleton v-for="n in 6" :key="n" class="h-11 w-28 shrink-0" />
        </div>
        <ul
            v-else
            class="rail -mx-4 flex snap-x gap-2 overflow-x-auto px-4 pb-1 sm:-mx-6 sm:px-6 lg:mx-0 lg:flex-wrap lg:overflow-visible lg:px-0"
        >
            <li>
                <button
                    type="button"
                    :class="[
                        chip,
                        selectedCategoryId === null
                            ? 'border-brand bg-brand text-brand-foreground'
                            : 'border-border bg-card hover:bg-secondary',
                    ]"
                    :aria-pressed="selectedCategoryId === null"
                    @click="emit('update:category', null)"
                >
                    Todo
                </button>
            </li>
            <li v-for="category in categories" :key="category.id">
                <button
                    type="button"
                    :class="[
                        chip,
                        selectedCategoryId === category.id
                            ? 'border-brand bg-brand text-brand-foreground'
                            : 'border-border bg-card hover:bg-secondary',
                    ]"
                    :aria-pressed="selectedCategoryId === category.id"
                    @click="emit('update:category', category.id)"
                >
                    {{ category.name }}
                </button>
            </li>
        </ul>
    </section>
</template>

<style scoped>
.rail {
    scrollbar-width: none;
}
.rail::-webkit-scrollbar {
    display: none;
}
</style>
