<script setup lang="ts">
import { LoaderCircle, Search, X } from 'lucide-vue-next';
import { ref } from 'vue';
import { fieldClass } from './fields';

/** Buscador de lista: lupa, botón para limpiar y giro mientras busca. El debounce lo pone la página. */
const model = defineModel<string>({ required: true });
withDefaults(
    defineProps<{ label: string; placeholder?: string; loading?: boolean }>(),
    { placeholder: '', loading: false },
);

const input = ref<HTMLInputElement | null>(null);
defineExpose({ focus: () => input.value?.focus() });
</script>

<template>
    <div class="relative min-w-0">
        <Search
            aria-hidden="true"
            class="pointer-events-none absolute top-1/2 left-3 size-5 -translate-y-1/2 text-muted-foreground"
        />
        <input
            ref="input"
            v-model="model"
            type="search"
            :aria-label="label"
            :placeholder="placeholder || label"
            autocomplete="off"
            :class="[
                fieldClass,
                'pr-11 pl-10 [&::-webkit-search-cancel-button]:hidden',
            ]"
        />
        <LoaderCircle
            v-if="loading"
            aria-hidden="true"
            class="absolute top-1/2 right-3 size-5 -translate-y-1/2 animate-spin text-muted-foreground"
        />
        <button
            v-else-if="model"
            type="button"
            class="absolute top-1/2 right-0.5 grid size-10 -translate-y-1/2 place-items-center rounded-md text-muted-foreground hover:text-foreground"
            aria-label="Borrar búsqueda"
            @click="
                model = '';
                input?.focus();
            "
        >
            <X class="size-5" />
        </button>
    </div>
</template>
