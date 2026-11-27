<script setup lang="ts">
import { Link } from '@inertiajs/vue3';

/**
 * Paginación anterior/siguiente para listas largas (cursorPaginate o simplePaginate del servidor):
 * no cuenta el total, así que cuesta lo mismo con 100 registros que con 2 millones.
 */
defineProps<{
    prevUrl: string | null;
    nextUrl: string | null;
}>();
</script>

<template>
    <nav
        v-if="prevUrl || nextUrl"
        aria-label="Paginación"
        class="flex items-center justify-end gap-2 px-4 py-3"
    >
        <component
            :is="prevUrl ? Link : 'span'"
            :href="prevUrl ?? undefined"
            preserve-scroll
            preserve-state
            :aria-disabled="!prevUrl || undefined"
            class="rounded-lg border border-gray-300 px-3 py-1.5 text-sm font-medium text-gray-700 dark:border-gray-600 dark:text-gray-300"
            :class="
                prevUrl
                    ? 'hover:bg-gray-50 dark:hover:bg-gray-700'
                    : 'cursor-not-allowed opacity-50'
            "
        >
            ← Anterior
        </component>
        <component
            :is="nextUrl ? Link : 'span'"
            :href="nextUrl ?? undefined"
            preserve-scroll
            preserve-state
            :aria-disabled="!nextUrl || undefined"
            class="rounded-lg border border-gray-300 px-3 py-1.5 text-sm font-medium text-gray-700 dark:border-gray-600 dark:text-gray-300"
            :class="
                nextUrl
                    ? 'hover:bg-gray-50 dark:hover:bg-gray-700'
                    : 'cursor-not-allowed opacity-50'
            "
        >
            Siguiente →
        </component>
    </nav>
</template>
