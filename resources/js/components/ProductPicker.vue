<script setup lang="ts">
import { onMounted, ref, watch } from 'vue';
import {
    type LookupProduct,
    useProductLookup,
} from '@/composables/useProductLookup';

/**
 * Selector de un producto con búsqueda en el servidor (reemplaza a un <select> con todo el catálogo).
 * v-model: id del producto; emite `pick` con el producto elegido (para autocompletar otros campos).
 */
const model = defineModel<number | ''>({ required: true });
const emit = defineEmits<{ pick: [product: LookupProduct] }>();
defineProps<{ invalid?: boolean }>();

const { query, results, loading, search, findByIds } = useProductLookup();
const selected = ref<LookupProduct | null>(null);
const open = ref(false);

const resolveSelected = async (id: number | '') => {
    if (id === '') {
        selected.value = null;
        return;
    }
    if (selected.value?.id !== id) {
        selected.value = (await findByIds([id]))[0] ?? null;
    }
};

watch(model, resolveSelected);
onMounted(() => resolveSelected(model.value));

const openList = () => {
    open.value = true;
    if (results.value.length === 0) {
        search();
    }
};

const choose = (product: LookupProduct) => {
    selected.value = product;
    model.value = product.id;
    emit('pick', product);
    open.value = false;
    query.value = '';
};
</script>

<template>
    <div class="relative">
        <input
            v-model="query"
            type="search"
            role="combobox"
            aria-label="Buscar producto"
            :aria-expanded="open"
            :aria-invalid="invalid || undefined"
            :placeholder="
                selected
                    ? `${selected.name} (${selected.code})`
                    : 'Buscar producto por nombre o código…'
            "
            class="w-full rounded-lg border border-gray-300 bg-white px-3 py-2.5 text-sm text-gray-900 placeholder:text-gray-700 focus:border-blue-500 focus:ring-2 focus:ring-blue-500/20 focus:outline-none dark:border-gray-600 dark:bg-gray-900 dark:text-white dark:placeholder:text-gray-300"
            @focus="openList"
            @input="open = true"
            @keydown.escape="open = false"
        />
        <ul
            v-if="open"
            role="listbox"
            class="absolute z-20 mt-1 max-h-64 w-full overflow-y-auto rounded-lg border border-gray-200 bg-white shadow-lg dark:border-gray-700 dark:bg-gray-800"
        >
            <li
                v-if="loading && results.length === 0"
                class="px-3 py-2 text-sm text-gray-500"
            >
                Buscando…
            </li>
            <li
                v-else-if="results.length === 0"
                class="px-3 py-2 text-sm text-gray-500"
            >
                Ningún producto coincide
            </li>
            <li v-for="product in results" :key="product.id" role="option">
                <button
                    type="button"
                    class="flex w-full justify-between gap-3 px-3 py-2 text-left text-sm hover:bg-blue-50 dark:hover:bg-gray-700"
                    @mousedown.prevent="choose(product)"
                >
                    <span class="truncate text-gray-900 dark:text-white">{{
                        product.name
                    }}</span>
                    <span class="shrink-0 text-xs text-gray-500">{{
                        product.code
                    }}</span>
                </button>
            </li>
        </ul>
    </div>
</template>
