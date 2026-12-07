<script setup lang="ts">
import { ChevronLeft, ChevronRight, RotateCw, Search } from 'lucide-vue-next';
import { computed } from 'vue';
import { Skeleton } from '@/components/ui/skeleton';
import type {
    Product,
    ProductsMeta,
    StorePack,
} from '@/composables/useStorefront';
import ProductCard from './ProductCard.vue';

const props = defineProps<{
    title: string;
    products: Product[];
    meta: ProductsMeta;
    loading: boolean;
    error: boolean;
    quantityOf: (productId: number) => number;
    packQuantityOf?: (productId: number, presentationId: number) => number;
    /** Hay búsqueda o categoría activa: el vacío ofrece limpiar filtros. */
    filtered: boolean;
}>();

const emit = defineEmits<{
    add: [product: Product, presentation?: StorePack | null];
    decrease: [productId: number];
    'page-change': [page: number];
    retry: [];
    'clear-filters': [];
}>();

/** Paginación corta: 1 … 4 5 6 … 12 */
const pages = computed<(number | 'gap')[]>(() => {
    const { last_page: total, current_page: current } = props.meta;
    const out: (number | 'gap')[] = [];
    for (let i = 1; i <= total; i++) {
        if (i === 1 || i === total || Math.abs(i - current) <= 1) {
            out.push(i);
        } else if (out[out.length - 1] !== 'gap') {
            out.push('gap');
        }
    }
    return out;
});

const rangeLabel = computed(() => {
    const { current_page, per_page, total } = props.meta;
    if (total === 0) return '';
    const from = (current_page - 1) * per_page + 1;
    const to = Math.min(current_page * per_page, total);
    return `${from}–${to} de ${total.toLocaleString('es-PE')}`;
});

const pageButton =
    'flex size-11 items-center justify-center rounded-md border border-border text-sm font-semibold tabular-nums transition-colors hover:bg-secondary disabled:pointer-events-none disabled:opacity-40';
</script>

<template>
    <section aria-labelledby="catalog-title" :aria-busy="loading">
        <div
            class="mb-4 flex flex-wrap items-end justify-between gap-x-4 gap-y-1"
        >
            <h2
                id="catalog-title"
                class="plate-title text-3xl text-balance sm:text-4xl"
            >
                {{ title }}
            </h2>
            <p
                v-if="!loading && !error && rangeLabel"
                class="text-sm text-muted-foreground tabular-nums"
            >
                {{ rangeLabel }} productos
            </p>
        </div>

        <div
            v-if="loading"
            class="grid grid-cols-2 gap-3 sm:grid-cols-3 sm:gap-4 lg:grid-cols-4 xl:grid-cols-6 2xl:grid-cols-8"
            aria-hidden="true"
        >
            <div
                v-for="n in 12"
                :key="n"
                class="overflow-hidden rounded-xl border border-border bg-card"
            >
                <Skeleton class="aspect-square rounded-none" />
                <div class="space-y-2 p-3">
                    <Skeleton class="h-3 w-1/3" />
                    <Skeleton class="h-4 w-full" />
                    <Skeleton class="h-4 w-2/3" />
                    <Skeleton class="mt-3 h-7 w-1/2" />
                    <Skeleton class="h-11 w-full" />
                </div>
            </div>
        </div>

        <div
            v-else-if="error"
            role="alert"
            class="flex flex-col items-center gap-3 rounded-lg border border-dashed border-border px-6 py-12 text-center"
        >
            <p class="text-lg font-semibold">No pudimos cargar los productos</p>
            <p class="max-w-sm text-sm text-muted-foreground">
                Revisa tu conexión a internet e inténtalo otra vez.
            </p>
            <button
                type="button"
                class="inline-flex h-11 items-center gap-2 rounded-md bg-brand px-5 text-sm font-semibold text-brand-foreground hover:brightness-95"
                @click="emit('retry')"
            >
                <RotateCw class="size-4" aria-hidden="true" />
                Reintentar
            </button>
        </div>

        <div
            v-else-if="products.length === 0"
            class="flex flex-col items-center gap-3 rounded-lg border border-dashed border-border px-6 py-12 text-center"
        >
            <Search class="size-8 text-muted-foreground" aria-hidden="true" />
            <p class="text-lg font-semibold">
                {{
                    filtered
                        ? 'No encontramos ese producto'
                        : 'Todavía no hay productos en esta sede'
                }}
            </p>
            <p class="max-w-sm text-sm text-muted-foreground">
                {{
                    filtered
                        ? 'Prueba con otra palabra o mira todas las categorías.'
                        : 'Elige otra sede en “¿Dónde recibes tu pedido?”.'
                }}
            </p>
            <button
                v-if="filtered"
                type="button"
                class="inline-flex h-11 items-center rounded-md border border-border px-5 text-sm font-semibold hover:bg-secondary"
                @click="emit('clear-filters')"
            >
                Ver todos los productos
            </button>
        </div>

        <ul
            v-else
            class="grid grid-cols-2 gap-3 sm:grid-cols-3 sm:gap-4 lg:grid-cols-4 xl:grid-cols-6 2xl:grid-cols-8"
        >
            <li
                v-for="(product, index) in products"
                :key="product.id"
                class="animate-rise"
                :style="{ animationDelay: `${Math.min(index, 11) * 25}ms` }"
            >
                <ProductCard
                    :product="product"
                    :quantity="quantityOf(product.id)"
                    :eager="index < 4"
                    :pack-quantity-of="packQuantityOf"
                    @add="(product, pack) => emit('add', product, pack)"
                    @decrease="emit('decrease', $event)"
                />
            </li>
        </ul>

        <nav
            v-if="!loading && !error && meta.last_page > 1"
            class="mt-8 flex items-center justify-center gap-1.5"
            aria-label="Páginas del catálogo"
        >
            <button
                type="button"
                :class="pageButton"
                :disabled="meta.current_page <= 1"
                aria-label="Página anterior"
                @click="emit('page-change', meta.current_page - 1)"
            >
                <ChevronLeft class="size-4" aria-hidden="true" />
            </button>
            <template v-for="(page, i) in pages" :key="i">
                <span
                    v-if="page === 'gap'"
                    class="hidden w-6 text-center text-muted-foreground sm:block"
                    aria-hidden="true"
                    >…</span
                >
                <button
                    v-else
                    type="button"
                    :class="[
                        pageButton,
                        page === meta.current_page
                            ? 'border-brand bg-brand text-brand-foreground hover:bg-brand'
                            : page === 1 || page === meta.last_page
                              ? ''
                              : 'max-sm:hidden',
                    ]"
                    :aria-current="
                        page === meta.current_page ? 'page' : undefined
                    "
                    :aria-label="`Página ${page}`"
                    @click="emit('page-change', page)"
                >
                    {{ page }}
                </button>
            </template>
            <button
                type="button"
                :class="pageButton"
                :disabled="meta.current_page >= meta.last_page"
                aria-label="Página siguiente"
                @click="emit('page-change', meta.current_page + 1)"
            >
                <ChevronRight class="size-4" aria-hidden="true" />
            </button>
        </nav>
    </section>
</template>
