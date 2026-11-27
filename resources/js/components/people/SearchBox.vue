<script setup lang="ts">
import { LoaderCircle, Search, X } from 'lucide-vue-next';
import { ref } from 'vue';

/** Buscador de una lista: lupa, botón para borrar y aviso de "buscando" mientras responde el servidor. */
const model = defineModel<string>({ required: true });

withDefaults(
    defineProps<{ label: string; placeholder?: string; loading?: boolean }>(),
    { placeholder: '', loading: false },
);

const input = ref<HTMLInputElement | null>(null);

const clear = () => {
    model.value = '';
    input.value?.focus();
};
</script>

<template>
    <div class="relative w-full sm:max-w-md">
        <label class="sr-only" for="list-search">{{ label }}</label>
        <Search
            class="pointer-events-none absolute top-1/2 left-3 size-5 -translate-y-1/2 text-muted-foreground"
            aria-hidden="true"
        />
        <input
            id="list-search"
            ref="input"
            v-model="model"
            type="search"
            autocomplete="off"
            :placeholder="placeholder"
            class="h-11 w-full rounded-md border border-input bg-card pr-12 pl-10 text-base text-foreground placeholder:text-muted-foreground focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/35 focus-visible:outline-none [&::-webkit-search-cancel-button]:hidden"
        />
        <span
            class="absolute top-1/2 right-0 flex size-11 -translate-y-1/2 items-center justify-center"
        >
            <LoaderCircle
                v-if="loading"
                class="size-5 animate-spin text-muted-foreground"
                aria-label="Buscando"
            />
            <button
                v-else-if="model"
                type="button"
                class="grid size-11 place-items-center rounded-md text-muted-foreground hover:text-foreground"
                aria-label="Borrar búsqueda"
                @click="clear"
            >
                <X class="size-5" aria-hidden="true" />
            </button>
        </span>
    </div>
</template>
