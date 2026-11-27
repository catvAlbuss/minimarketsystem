<script setup lang="ts">
import { ChevronRight, LayoutGrid, Percent, X } from 'lucide-vue-next';
import {
    DialogClose,
    DialogContent,
    DialogDescription,
    DialogOverlay,
    DialogPortal,
    DialogRoot,
    DialogTitle,
} from 'reka-ui';
import { ref, watch } from 'vue';
import type { Category } from '@/composables/useStorefront';
import { categoryIcon } from '@/lib/categoryIcon';
import { tintStyle } from './categoryTint';

/**
 * Megamenú de categorías: en la PC cae como panel justo bajo la cabecera; en el celular entra como
 * hoja lateral desde la izquierda. Cada categoría lleva su icono y su descripción.
 */
defineProps<{
    categories: Category[];
    selectedCategoryId: number | null;
    loading: boolean;
    hasOffers: boolean;
}>();

const emit = defineEmits<{
    pick: [id: number | null];
    offers: [];
}>();

const open = defineModel<boolean>('open', { default: false });
const top = ref(0);

watch(open, (isOpen) => {
    if (!isOpen) return;
    top.value =
        window.document.getElementById('store-header')?.getBoundingClientRect()
            .bottom ?? 0;
});

const choose = (id: number | null) => {
    emit('pick', id);
    open.value = false;
};

const goOffers = () => {
    emit('offers');
    open.value = false;
};

const row =
    'group flex min-h-14 w-full items-center gap-3 rounded-lg px-2.5 py-2 text-left transition-colors hover:bg-secondary';
</script>

<template>
    <DialogRoot v-model:open="open">
        <DialogPortal>
            <DialogOverlay
                class="fixed inset-0 z-40 bg-foreground/40 data-[state=closed]:animate-out data-[state=closed]:fade-out-0 data-[state=open]:animate-in data-[state=open]:fade-in-0 md:bg-foreground/25 dark:bg-black/60"
            />
            <DialogContent
                class="menu fixed inset-y-0 left-0 z-50 flex w-[88vw] max-w-sm flex-col bg-background text-foreground shadow-xl data-[state=closed]:animate-out data-[state=closed]:fade-out-0 data-[state=closed]:slide-out-to-left data-[state=open]:animate-in data-[state=open]:fade-in-0 data-[state=open]:slide-in-from-left md:inset-y-auto md:max-h-[calc(100dvh-var(--menu-top)-1.5rem)] md:w-[min(64rem,calc(100vw-3rem))] md:max-w-none md:rounded-b-2xl md:border md:border-t-0 md:border-border md:data-[state=closed]:slide-out-to-left-0 md:data-[state=closed]:slide-out-to-top-2 md:data-[state=open]:slide-in-from-left-0 md:data-[state=open]:slide-in-from-top-2"
                :style="{ '--menu-top': `${top}px` }"
            >
                <div
                    class="flex items-center justify-between gap-3 border-b border-border px-4 py-3 md:px-5"
                >
                    <div>
                        <DialogTitle class="plate-title text-2xl"
                            >Categorías</DialogTitle
                        >
                        <DialogDescription
                            class="text-sm text-muted-foreground"
                        >
                            Elige un pasillo y ve solo sus productos.
                        </DialogDescription>
                    </div>
                    <DialogClose
                        class="flex size-11 shrink-0 items-center justify-center rounded-full hover:bg-secondary"
                        aria-label="Cerrar categorías"
                    >
                        <X class="size-5" aria-hidden="true" />
                    </DialogClose>
                </div>

                <div class="overflow-y-auto p-2 md:p-4">
                    <ul
                        class="grid grid-cols-[minmax(0,1fr)] gap-1 md:grid-cols-2 lg:grid-cols-3"
                    >
                        <li>
                            <button
                                type="button"
                                :class="row"
                                :aria-pressed="selectedCategoryId === null"
                                @click="choose(null)"
                            >
                                <span
                                    class="flex size-11 shrink-0 items-center justify-center rounded-full bg-brand text-brand-foreground"
                                >
                                    <LayoutGrid
                                        class="size-5"
                                        aria-hidden="true"
                                    />
                                </span>
                                <span class="min-w-0 flex-1">
                                    <span class="block font-bold"
                                        >Todo el catálogo</span
                                    >
                                    <span
                                        class="block truncate text-sm text-muted-foreground"
                                        >Todos los productos de la tienda</span
                                    >
                                </span>
                                <ChevronRight
                                    class="size-4 shrink-0 text-muted-foreground transition-transform group-hover:translate-x-0.5"
                                    aria-hidden="true"
                                />
                            </button>
                        </li>
                        <li v-if="hasOffers">
                            <button
                                type="button"
                                :class="row"
                                @click="goOffers"
                            >
                                <span
                                    class="flex size-11 shrink-0 items-center justify-center rounded-full bg-now text-now-foreground"
                                >
                                    <Percent
                                        class="size-5"
                                        aria-hidden="true"
                                    />
                                </span>
                                <span class="min-w-0 flex-1">
                                    <span class="block font-bold"
                                        >Ofertas de hoy</span
                                    >
                                    <span
                                        class="block truncate text-sm text-muted-foreground"
                                        >Productos con precio rebajado</span
                                    >
                                </span>
                                <ChevronRight
                                    class="size-4 shrink-0 text-muted-foreground transition-transform group-hover:translate-x-0.5"
                                    aria-hidden="true"
                                />
                            </button>
                        </li>
                        <template v-if="loading && categories.length === 0">
                            <li
                                v-for="n in 4"
                                :key="`s${n}`"
                                class="flex min-h-14 items-center gap-3 px-2.5"
                                aria-hidden="true"
                            >
                                <span
                                    class="size-11 animate-pulse rounded-full bg-muted"
                                />
                                <span
                                    class="h-4 w-40 animate-pulse rounded-sm bg-muted"
                                />
                            </li>
                        </template>
                        <li v-for="category in categories" :key="category.id">
                            <button
                                type="button"
                                :class="[
                                    row,
                                    selectedCategoryId === category.id
                                        ? 'bg-secondary'
                                        : '',
                                ]"
                                :aria-pressed="
                                    selectedCategoryId === category.id
                                "
                                @click="choose(category.id)"
                            >
                                <span
                                    class="tile flex size-11 shrink-0 items-center justify-center rounded-full"
                                    :style="tintStyle(category.id)"
                                >
                                    <component
                                        :is="categoryIcon(category.name)"
                                        class="size-5"
                                        aria-hidden="true"
                                    />
                                </span>
                                <span class="min-w-0 flex-1">
                                    <span class="block font-bold">{{
                                        category.name
                                    }}</span>
                                    <span
                                        v-if="category.description"
                                        class="block truncate text-sm text-muted-foreground"
                                        :title="category.description"
                                        >{{ category.description }}</span
                                    >
                                </span>
                                <ChevronRight
                                    class="size-4 shrink-0 text-muted-foreground transition-transform group-hover:translate-x-0.5"
                                    aria-hidden="true"
                                />
                            </button>
                        </li>
                    </ul>
                    <p
                        v-if="!loading && categories.length === 0"
                        class="px-3 py-6 text-center text-sm text-muted-foreground"
                    >
                        Esta sede aún no tiene categorías con productos.
                    </p>
                </div>
            </DialogContent>
        </DialogPortal>
    </DialogRoot>
</template>

<style scoped>
.tile {
    background: color-mix(in oklab, var(--tint) 14%, var(--card));
    color: color-mix(in oklab, var(--tint) 75%, var(--foreground));
}

@media (min-width: 768px) {
    .menu {
        top: var(--menu-top);
        left: max(1.5rem, calc((100vw - 96rem) / 2 + 1.5rem));
    }
}
</style>
