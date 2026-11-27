<script setup lang="ts">
import { LoaderCircle, Search } from 'lucide-vue-next';
import { computed, onMounted, ref, useId, watch } from 'vue';
import { fieldClass } from '@/components/catalog/fields';
import {
    type LookupProduct,
    useProductLookup,
} from '@/composables/useProductLookup';

/**
 * Selector de un producto con búsqueda en el servidor (reemplaza a un <select> con todo el catálogo).
 * v-model: id del producto; emite `pick` con el producto elegido (para autocompletar otros campos).
 * Se maneja sin ratón: flechas para moverse, Enter elige (con el lector de códigos, el código exacto
 * llega y Enter lo agrega) y Escape cierra.
 */
const model = defineModel<number | ''>({ required: true });
const emit = defineEmits<{ pick: [product: LookupProduct] }>();
defineProps<{ invalid?: boolean }>();

const { query, results, loading, search, findByIds } = useProductLookup();
const selected = ref<LookupProduct | null>(null);
const open = ref(false);
const active = ref(0);
// true si la persona eligió con las flechas; si no, Enter busca ya (el lector escribe y da Enter).
const navigated = ref(false);
const listId = useId();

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
watch(results, () => (active.value = 0));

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

const move = (step: number) => {
    if (!open.value) {
        openList();
        return;
    }
    const count = results.value.length;
    if (count > 0) {
        navigated.value = true;
        active.value = (active.value + step + count) % count;
    }
};

const chooseActive = async () => {
    if (!navigated.value && query.value.trim() !== '') {
        await search();
        active.value = 0;
    }
    const product = results.value[active.value];
    if (product) {
        choose(product);
    }
};

const onInput = () => {
    open.value = true;
    navigated.value = false;
};

const activeId = computed(() =>
    open.value && results.value[active.value]
        ? `${listId}-${results.value[active.value].id}`
        : undefined,
);
</script>

<template>
    <div class="relative">
        <Search
            aria-hidden="true"
            class="pointer-events-none absolute top-1/2 left-3 size-5 -translate-y-1/2 text-muted-foreground"
        />
        <input
            v-model="query"
            type="search"
            role="combobox"
            aria-label="Buscar producto"
            aria-autocomplete="list"
            :aria-controls="listId"
            :aria-expanded="open"
            :aria-activedescendant="activeId"
            :aria-invalid="invalid || undefined"
            autocomplete="off"
            :placeholder="
                selected
                    ? `${selected.name} (${selected.code})`
                    : 'Escribe o escanea el producto'
            "
            :class="[
                fieldClass,
                'pr-10 pl-10',
                selected ? 'placeholder:text-foreground' : '',
            ]"
            @focus="openList"
            @input="onInput"
            @keydown.down.prevent="move(1)"
            @keydown.up.prevent="move(-1)"
            @keydown.enter.prevent="chooseActive"
            @keydown.escape="open = false"
            @blur="open = false"
        />
        <LoaderCircle
            v-if="loading"
            aria-hidden="true"
            class="absolute top-1/2 right-3 size-5 -translate-y-1/2 animate-spin text-muted-foreground"
        />
        <ul
            v-show="open"
            :id="listId"
            role="listbox"
            aria-label="Productos encontrados"
            class="absolute z-50 mt-1 max-h-72 w-full overflow-y-auto rounded-md border bg-popover py-1 text-popover-foreground shadow-lg"
        >
            <template v-if="loading && results.length === 0">
                <li
                    v-for="n in 3"
                    :key="`s${n}`"
                    aria-hidden="true"
                    class="flex items-center justify-between gap-3 px-3 py-3"
                >
                    <span class="h-4 w-2/3 animate-pulse rounded bg-muted" />
                    <span class="h-4 w-16 animate-pulse rounded bg-muted" />
                </li>
            </template>
            <li
                v-else-if="results.length === 0"
                class="px-3 py-3 text-sm text-muted-foreground"
            >
                Ningún producto coincide. Prueba con otra palabra o el código.
            </li>
            <li
                v-for="(product, index) in results"
                :id="`${listId}-${product.id}`"
                :key="product.id"
                role="option"
                :aria-selected="index === active"
                class="flex min-h-11 cursor-pointer items-center justify-between gap-3 px-3 py-2 text-sm"
                :class="index === active ? 'bg-accent' : 'hover:bg-accent/60'"
                @mousedown.prevent="choose(product)"
                @mouseenter="active = index"
            >
                <span class="min-w-0">
                    <span class="block truncate font-medium">{{
                        product.name
                    }}</span>
                    <span class="block text-xs text-muted-foreground">{{
                        product.code
                    }}</span>
                </span>
                <span
                    class="shrink-0 text-xs text-muted-foreground tabular-nums"
                >
                    Stock {{ product.stock ?? 0 }}
                </span>
            </li>
        </ul>
    </div>
</template>
