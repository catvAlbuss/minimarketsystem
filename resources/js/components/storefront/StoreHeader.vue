<script setup lang="ts">
import { Menu, Search, ShoppingCart, UserRound, X } from 'lucide-vue-next';
import { computed, ref, watch } from 'vue';
import type { Product } from '@/composables/useStorefront';
import { soles } from './format';
import ProductImage from './ProductImage.vue';

/**
 * Cabecera blanca de retail: logo o nombre, botón "Categorías" (megamenú), buscador píldora con
 * sugerencias (imagen y precio), sede ("¿Dónde recibes?" por slot), cuenta y carrito con contador.
 * Todo se maneja con teclado.
 */
const props = defineProps<{
    name: string;
    logoUrl: string | null;
    search: string;
    results: Product[];
    resultsTotal: number;
    loading: boolean;
    cartCount: number;
    /** Cambia cada vez que se agrega algo: hace rebotar el contador. */
    cartBump: number;
    account: { href: string; greeting: string; label: string };
    menuOpen: boolean;
}>();

const emit = defineEmits<{
    'update:search': [value: string];
    submit: [];
    pick: [product: Product];
    'open-cart': [];
    'open-menu': [];
}>();

const input = ref<HTMLInputElement | null>(null);
const focused = ref(false);
const activeIndex = ref(-1);
const logoFailed = ref(false);

const suggestions = computed(() =>
    props.search.trim().length >= 2 && !props.loading
        ? props.results.slice(0, 5)
        : [],
);
const showSuggestions = computed(
    () => focused.value && suggestions.value.length > 0,
);
const optionId = (i: number) => `search-option-${i}`;

watch(suggestions, () => {
    activeIndex.value = -1;
});

const close = () => {
    focused.value = false;
    activeIndex.value = -1;
};

const onBlur = () => {
    // Deja terminar el clic sobre una sugerencia antes de cerrar.
    window.setTimeout(close, 120);
};

const pick = (product: Product) => {
    emit('pick', product);
    close();
    input.value?.blur();
};

const submit = () => {
    emit('submit');
    close();
    input.value?.blur();
};

const onKeydown = (event: KeyboardEvent) => {
    const total = suggestions.value.length;
    if (event.key === 'ArrowDown' && total > 0) {
        event.preventDefault();
        focused.value = true;
        activeIndex.value = (activeIndex.value + 1) % total;
    } else if (event.key === 'ArrowUp' && total > 0) {
        event.preventDefault();
        activeIndex.value =
            activeIndex.value <= 0 ? total - 1 : activeIndex.value - 1;
    } else if (event.key === 'Enter') {
        event.preventDefault();
        const chosen = suggestions.value[activeIndex.value];
        if (chosen) pick(chosen);
        else submit();
    } else if (event.key === 'Escape') {
        if (showSuggestions.value) close();
        else emit('update:search', '');
    }
};

defineExpose({
    focusSearch: () => {
        input.value?.focus();
        input.value?.scrollIntoView({ block: 'nearest' });
    },
});
</script>

<template>
    <header
        id="store-header"
        class="sticky top-0 z-30 border-b border-border bg-card text-card-foreground"
    >
        <div
            class="grid w-full grid-cols-[auto_1fr_auto] items-center gap-x-2 gap-y-2 px-4 py-2 sm:px-6 md:grid-cols-[auto_auto_1fr_auto] md:gap-x-4 md:py-3 lg:gap-x-5 lg:px-8 2xl:px-12"
        >
            <button
                type="button"
                class="flex size-11 items-center justify-center rounded-full hover:bg-secondary md:col-start-2 md:row-start-1 md:h-12 md:w-auto md:gap-2 md:border md:border-border md:px-4 md:font-bold"
                aria-haspopup="dialog"
                :aria-expanded="menuOpen"
                @click="emit('open-menu')"
            >
                <Menu class="size-6 md:size-5" aria-hidden="true" />
                <span class="sr-only md:not-sr-only">Categorías</span>
            </button>

            <a
                href="/"
                class="flex min-h-11 min-w-0 items-center gap-2.5 rounded-md md:col-start-1 md:row-start-1"
            >
                <img
                    v-if="logoUrl && !logoFailed"
                    :src="logoUrl"
                    :alt="`Logo de ${name}`"
                    class="h-9 w-auto max-w-28 shrink-0 object-contain md:h-11 md:max-w-36"
                    @error="logoFailed = true"
                />
                <span
                    :title="name"
                    class="plate-title truncate text-[1.65rem] leading-none text-brand md:text-[2rem] dark:text-foreground"
                    :class="{ 'hidden xl:inline': logoUrl && !logoFailed }"
                    >{{ name }}</span
                >
            </a>

            <div
                class="relative col-span-3 row-start-2 md:col-span-1 md:col-start-3 md:row-start-1"
            >
                <label for="store-search" class="sr-only"
                    >Buscar productos en {{ name }}</label
                >
                <input
                    id="store-search"
                    ref="input"
                    :value="search"
                    type="search"
                    enterkeyhint="search"
                    autocomplete="off"
                    spellcheck="false"
                    placeholder="¿Qué estás buscando hoy?"
                    role="combobox"
                    aria-autocomplete="list"
                    aria-controls="search-suggestions"
                    :aria-expanded="showSuggestions"
                    :aria-activedescendant="
                        activeIndex >= 0 ? optionId(activeIndex) : undefined
                    "
                    class="search-input h-12 w-full rounded-full border-2 border-border bg-secondary/60 pr-24 pl-5 text-base text-card-foreground transition-[border-color,background-color] outline-none placeholder:text-muted-foreground hover:border-input focus:border-brand focus:bg-card focus-visible:outline-none"
                    @input="
                        emit(
                            'update:search',
                            ($event.target as HTMLInputElement).value,
                        )
                    "
                    @focus="focused = true"
                    @blur="onBlur"
                    @keydown="onKeydown"
                />
                <button
                    v-if="search"
                    type="button"
                    class="absolute top-0.5 right-12 flex size-11 items-center justify-center rounded-full text-muted-foreground hover:text-card-foreground"
                    aria-label="Borrar búsqueda"
                    @click="
                        emit('update:search', '');
                        input?.focus();
                    "
                >
                    <X class="size-5" aria-hidden="true" />
                </button>
                <button
                    type="button"
                    class="absolute top-1 right-1 flex size-10 items-center justify-center rounded-full bg-brand text-brand-foreground transition-[filter,transform] hover:brightness-95 active:scale-95"
                    aria-label="Buscar"
                    @click="submit"
                >
                    <Search class="size-5" aria-hidden="true" />
                </button>

                <Transition name="drop">
                    <div
                        v-if="showSuggestions"
                        class="absolute inset-x-0 top-full z-40 mt-2 overflow-hidden rounded-xl border border-border bg-popover text-popover-foreground shadow-[0_16px_32px_-12px_color-mix(in_oklch,var(--foreground)_35%,transparent)]"
                    >
                        <ul
                            id="search-suggestions"
                            role="listbox"
                            :aria-label="`Sugerencias para ${search}`"
                        >
                            <li
                                v-for="(product, i) in suggestions"
                                :id="optionId(i)"
                                :key="product.id"
                                role="option"
                                :aria-selected="i === activeIndex"
                                class="flex cursor-pointer items-center gap-3 px-3 py-2"
                                :class="
                                    i === activeIndex
                                        ? 'bg-secondary'
                                        : 'hover:bg-secondary'
                                "
                                @mousedown.prevent="pick(product)"
                            >
                                <span
                                    class="size-11 shrink-0 overflow-hidden rounded-md [&_.stand-in_span]:hidden [&_svg]:size-6!"
                                >
                                    <ProductImage :product="product" />
                                </span>
                                <span
                                    class="min-w-0 flex-1 truncate text-sm"
                                    :title="product.name"
                                    >{{ product.name }}</span
                                >
                                <span
                                    class="shrink-0 text-sm font-bold tabular-nums"
                                    >{{ soles(product.final_price) }}</span
                                >
                            </li>
                        </ul>
                        <button
                            type="button"
                            class="flex min-h-11 w-full items-center border-t border-border px-3 text-sm font-semibold underline-offset-4 hover:underline"
                            @mousedown.prevent="submit"
                        >
                            Ver los {{ resultsTotal.toLocaleString('es-PE') }}
                            resultados
                        </button>
                    </div>
                </Transition>
            </div>

            <div
                class="flex items-center gap-1 md:col-start-4 md:row-start-1 md:gap-2 lg:gap-3"
            >
                <div class="hidden lg:block">
                    <slot name="branch" />
                </div>
                <a
                    :href="account.href"
                    class="flex min-h-11 items-center gap-2 rounded-lg px-2 hover:bg-secondary"
                >
                    <UserRound class="size-6 shrink-0" aria-hidden="true" />
                    <span class="hidden leading-tight xl:block">
                        <span class="block text-xs text-muted-foreground">{{
                            account.greeting
                        }}</span>
                        <span class="block text-sm font-bold">{{
                            account.label
                        }}</span>
                    </span>
                    <span class="sr-only xl:hidden">{{ account.label }}</span>
                </a>
                <button
                    type="button"
                    class="relative flex min-h-11 items-center gap-2 rounded-lg px-2 hover:bg-secondary"
                    :aria-label="`Ver carrito, ${cartCount} ${cartCount === 1 ? 'producto' : 'productos'}`"
                    @click="emit('open-cart')"
                >
                    <span class="relative">
                        <ShoppingCart class="size-7" aria-hidden="true" />
                        <span
                            :key="cartBump"
                            class="absolute -top-2 -right-2.5 flex h-5 min-w-5 items-center justify-center rounded-full px-1 text-[0.6875rem] font-bold tabular-nums"
                            :class="
                                cartCount > 0
                                    ? 'badge-bump bg-brand text-brand-foreground'
                                    : 'bg-secondary text-muted-foreground'
                            "
                            aria-hidden="true"
                            >{{ cartCount > 99 ? '99+' : cartCount }}</span
                        >
                    </span>
                </button>
            </div>
        </div>
    </header>
</template>

<style scoped>
.search-input::-webkit-search-cancel-button {
    display: none;
}

.badge-bump {
    animation: bump 380ms cubic-bezier(0.16, 1, 0.3, 1);
}

@keyframes bump {
    0% {
        transform: scale(0.6);
    }
    50% {
        transform: scale(1.2);
    }
    100% {
        transform: scale(1);
    }
}

.drop-enter-active,
.drop-leave-active {
    transition:
        opacity 150ms ease-out,
        transform 150ms ease-out;
}
.drop-enter-from,
.drop-leave-to {
    opacity: 0;
    transform: translateY(-4px);
}
</style>
