<script setup lang="ts">
import axios from 'axios';
import { Copy, Search, Tags } from 'lucide-vue-next';
import { computed, nextTick, ref, watch } from 'vue';
import ProductsController from '@/actions/App/Http/Controllers/ProductsController';
import { fieldClass, labelClass } from '@/components/catalog/fields';
import { Button } from '@/components/ui/button';
import { formatMoney } from '@/lib/format';

/**
 * «¿Es otro sabor de algo que ya vendes?» (docs/04 §10). Va arriba del alta de un código nuevo, en
 * Productos y en el Conteo: con un toque el código se cobra como un producto que ya existe (mismo
 * precio, mismo stock), o se copian sus datos para otro tamaño. Si se ignora, el alta sigue normal.
 */
export type SimilarProduct = {
    id: number;
    code: string;
    name: string;
    unit_price: number | string;
    id_categories?: number | null;
    cost_price?: number | string | null;
    tax_affectation?: '10' | '20' | '30' | null;
    unit_code?: 'NIU' | 'KGM' | 'LTR' | 'ZZ' | null;
    extra_codes?: number;
};

const props = defineProps<{
    code: string;
    suggestedName?: string | null;
    similar: SimilarProduct[];
}>();

const emit = defineEmits<{
    attached: [product: SimilarProduct, label: string | null];
    copy: [product: SimilarProduct];
}>();

const chosen = ref<SimilarProduct | null>(null);
const label = ref('');
const saving = ref(false);
const error = ref('');
const searching = ref(false);
const search = ref('');
const results = ref<SimilarProduct[]>([]);
const labelInput = ref<HTMLInputElement | null>(null);

const shown = computed(() =>
    results.value.length > 0 ? results.value : props.similar,
);

watch(
    () => props.code,
    () => {
        chosen.value = null;
        error.value = '';
        searching.value = false;
        search.value = '';
        results.value = [];
    },
);

/** El sabor probable: lo que dice el nombre sugerido y no dice el producto elegido («Fresa»). */
const guessLabel = (product: SimilarProduct): string => {
    const plain = (text: string) =>
        text.normalize('NFD').replace(/[̀-ͯ]/g, '').toLowerCase();
    const known = plain(product.name);
    const words = (props.suggestedName ?? '')
        .split(/\s+/)
        .filter(
            (word) =>
                word.length >= 3 &&
                !/\d/.test(word) &&
                !known.includes(plain(word)),
        );

    return words.join(' ').slice(0, 40);
};

const choose = (product: SimilarProduct): void => {
    chosen.value = product;
    label.value = guessLabel(product);
    error.value = '';
    nextTick(() => labelInput.value?.focus());
};

let searchTimer: ReturnType<typeof setTimeout> | undefined;
watch(search, (term) => {
    clearTimeout(searchTimer);
    if (term.trim().length < 2) {
        results.value = [];

        return;
    }
    searchTimer = setTimeout(async () => {
        try {
            const { data } = await axios.get<{ data: SimilarProduct[] }>(
                ProductsController.lookup.url({ query: { search: term } }),
            );
            results.value = data.data.slice(0, 5);
        } catch {
            results.value = [];
        }
    }, 250);
});

const attach = async (): Promise<void> => {
    if (!chosen.value || saving.value) {
        return;
    }
    saving.value = true;
    error.value = '';
    try {
        await axios.post(
            ProductsController.attachBarcode.url(chosen.value.id),
            {
                code: props.code,
                label: label.value.trim() || null,
            },
        );
        emit('attached', chosen.value, label.value.trim() || null);
        chosen.value = null;
    } catch (failure) {
        error.value =
            (axios.isAxiosError(failure) &&
                (failure.response?.data?.errors?.code?.[0] ??
                    failure.response?.data?.message)) ||
            'No se pudo agregar. Revisa la conexión e intenta otra vez.';
    } finally {
        saving.value = false;
    }
};
</script>

<template>
    <section
        aria-labelledby="same-product-title"
        class="space-y-3 rounded-lg border bg-muted/40 p-4"
    >
        <template v-if="chosen">
            <h3 id="same-product-title" class="font-semibold">
                Se cobrará como «{{ chosen.name }}» a
                {{ formatMoney(Number(chosen.unit_price)) }}
            </h3>
            <p class="text-sm text-muted-foreground">
                Comparte el precio y el stock de ese producto.
            </p>
            <label class="grid gap-1.5">
                <span :class="labelClass"
                    >¿Qué sabor, empaque o lote es? (opcional)</span
                >
                <input
                    ref="labelInput"
                    v-model="label"
                    type="text"
                    maxlength="40"
                    autocomplete="off"
                    placeholder="Ej.: Fresa, Lote nuevo"
                    :class="fieldClass"
                    @keydown.enter.prevent="attach"
                />
            </label>
            <p
                v-if="error"
                role="alert"
                class="text-sm font-semibold text-destructive"
            >
                {{ error }}
            </p>
            <div class="flex flex-wrap gap-2">
                <Button
                    type="button"
                    class="h-11"
                    :disabled="saving"
                    @click="attach"
                >
                    {{ saving ? 'Agregando…' : 'Sí, agregar' }}
                </Button>
                <Button
                    type="button"
                    variant="ghost"
                    class="h-11"
                    @click="chosen = null"
                >
                    Volver
                </Button>
            </div>
        </template>

        <template v-else>
            <h3
                id="same-product-title"
                class="flex items-center gap-2 font-semibold"
            >
                <Tags aria-hidden="true" class="size-5" />
                ¿Es algo que ya vendes con otro código?
            </h3>

            <ul v-if="shown.length" class="space-y-2">
                <li
                    v-for="product in shown"
                    :key="product.id"
                    class="flex flex-wrap items-center gap-x-3 gap-y-2 rounded-md border bg-card p-3"
                >
                    <div class="min-w-0 flex-1">
                        <p class="truncate font-semibold">{{ product.name }}</p>
                        <p class="text-sm text-muted-foreground tabular-nums">
                            {{ formatMoney(Number(product.unit_price)) }}
                            <template v-if="product.extra_codes"
                                >· {{ product.extra_codes }}
                                {{
                                    product.extra_codes === 1
                                        ? 'sabor o empaque'
                                        : 'sabores o empaques'
                                }}</template
                            >
                        </p>
                    </div>
                    <div class="flex flex-wrap gap-2">
                        <Button
                            type="button"
                            class="h-10"
                            @click="choose(product)"
                        >
                            Sí, es este
                        </Button>
                        <Button
                            type="button"
                            variant="outline"
                            class="h-10"
                            title="Copia la categoría y el precio para que solo cambies el tamaño"
                            @click="emit('copy', product)"
                        >
                            <Copy aria-hidden="true" class="size-4" />
                            Otro tamaño
                        </Button>
                    </div>
                </li>
            </ul>

            <div v-if="searching" class="relative">
                <Search
                    aria-hidden="true"
                    class="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-muted-foreground"
                />
                <input
                    v-model="search"
                    type="search"
                    autocomplete="off"
                    aria-label="Buscar el producto que ya vendes"
                    placeholder="Escribe el nombre, p. ej. Casino"
                    :class="[fieldClass, 'pl-9']"
                />
            </div>
            <button
                v-else
                type="button"
                class="text-sm font-semibold underline underline-offset-2"
                @click="searching = true"
            >
                {{ shown.length ? 'Es otro, buscarlo' : 'Sí, buscarlo' }}
            </button>
            <p class="text-sm text-muted-foreground">
                Otro sabor, un lote que llegó con otro código o el mismo
                producto de otra planta: tócalo y se cobra igual, con el mismo
                stock. Si es un producto distinto (otra marca u otro tamaño),
                completa el formulario de abajo.
            </p>
        </template>
    </section>
</template>
