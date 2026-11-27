<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { ChevronLeft, ChevronRight } from 'lucide-vue-next';
import { computed } from 'vue';

/**
 * Paginación anterior/siguiente para listas largas (cursorPaginate o simplePaginate del servidor):
 * no cuenta el total, así que cuesta lo mismo con 100 registros que con 2 millones. Si la página
 * trae `from`/`to` (y `total` con paginate), dice qué rango se ve.
 */
const props = withDefaults(
    defineProps<{
        prevUrl: string | null;
        nextUrl: string | null;
        from?: number | null;
        to?: number | null;
        total?: number | null;
        noun?: string;
    }>(),
    { from: null, to: null, total: null, noun: 'registros' },
);

const range = computed(() => {
    if (!props.from || !props.to) {
        return '';
    }
    const shown = `${props.from}–${props.to}`;

    return props.total
        ? `${shown} de ${props.total} ${props.noun}`
        : `${shown} ${props.noun}`;
});

const linkClass =
    'inline-flex h-11 items-center gap-1.5 rounded-md border border-input bg-card px-3 text-sm font-semibold text-foreground transition-colors';
</script>

<template>
    <nav
        v-if="prevUrl || nextUrl || range"
        aria-label="Paginación"
        class="flex flex-wrap items-center justify-between gap-3 px-4 py-3"
    >
        <p class="text-sm text-muted-foreground tabular-nums">
            <template v-if="range">Mostrando {{ range }}</template>
        </p>
        <div v-if="prevUrl || nextUrl" class="flex items-center gap-2">
            <component
                :is="prevUrl ? Link : 'span'"
                :href="prevUrl ?? undefined"
                preserve-scroll
                preserve-state
                :aria-disabled="!prevUrl || undefined"
                :class="[
                    linkClass,
                    prevUrl
                        ? 'hover:bg-accent'
                        : 'cursor-not-allowed text-muted-foreground opacity-60',
                ]"
            >
                <ChevronLeft aria-hidden="true" class="size-4" />
                Anterior
            </component>
            <component
                :is="nextUrl ? Link : 'span'"
                :href="nextUrl ?? undefined"
                preserve-scroll
                preserve-state
                :aria-disabled="!nextUrl || undefined"
                :class="[
                    linkClass,
                    nextUrl
                        ? 'hover:bg-accent'
                        : 'cursor-not-allowed text-muted-foreground opacity-60',
                ]"
            >
                Siguiente
                <ChevronRight aria-hidden="true" class="size-4" />
            </component>
        </div>
    </nav>
</template>
