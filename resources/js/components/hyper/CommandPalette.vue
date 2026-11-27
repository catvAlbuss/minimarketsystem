<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import { CornerDownLeft, Search } from 'lucide-vue-next';
import {
    computed,
    nextTick,
    onBeforeUnmount,
    onMounted,
    ref,
    watch,
} from 'vue';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogTitle,
} from '@/components/ui/dialog';
import { useNavigation } from '@/lib/navigation';

/**
 * Ir a cualquier parte escribiendo (Ctrl+K) y atajos Alt + letra en todo el panel. La tecla / queda
 * para el buscador de cada pantalla.
 * Usa el mismo mapa que el menú lateral: solo aparece lo que el rol puede abrir.
 */
const open = defineModel<boolean>('open', { default: false });
const { destinations } = useNavigation();

const query = ref('');
const cursor = ref(0);
const input = ref<HTMLInputElement | null>(null);

const normalize = (text: string) =>
    text.toLowerCase().normalize('NFD').replace(/[̀-ͯ]/g, '');

const results = computed(() => {
    const terms = normalize(query.value).split(/\s+/).filter(Boolean);

    return destinations.value.filter((item) => {
        const haystack = normalize(
            `${item.title} ${item.section} ${item.keywords ?? ''}`,
        );

        return terms.every((term) => haystack.includes(term));
    });
});

watch(query, () => (cursor.value = 0));
watch(open, async (isOpen) => {
    if (isOpen) {
        query.value = '';
        cursor.value = 0;
        await nextTick();
        input.value?.focus();
    }
});

const go = (href: string) => {
    open.value = false;
    router.visit(href);
};

const onListKey = (event: KeyboardEvent) => {
    if (event.key === 'ArrowDown') {
        event.preventDefault();
        cursor.value = Math.min(cursor.value + 1, results.value.length - 1);
    } else if (event.key === 'ArrowUp') {
        event.preventDefault();
        cursor.value = Math.max(cursor.value - 1, 0);
    } else if (event.key === 'Enter' && results.value[cursor.value]) {
        event.preventDefault();
        go(results.value[cursor.value].href);
    }
};

/** Atajos globales: Ctrl+K abre la paleta; Alt + letra va directo. */
const onKeydown = (event: KeyboardEvent) => {
    if ((event.ctrlKey || event.metaKey) && event.key.toLowerCase() === 'k') {
        event.preventDefault();
        open.value = !open.value;
        return;
    }
    if (event.altKey && !event.ctrlKey && !event.metaKey) {
        const letter = event.code.startsWith('Key') ? event.code.slice(3) : '';
        const target = destinations.value.find(
            (item) => item.shortcut === letter,
        );
        if (target) {
            event.preventDefault();
            go(target.href);
        }
    }
};

onMounted(() => window.addEventListener('keydown', onKeydown));
onBeforeUnmount(() => window.removeEventListener('keydown', onKeydown));
</script>

<template>
    <Dialog v-model:open="open">
        <DialogContent
            class="top-[12%] max-w-xl translate-y-0 gap-0 overflow-hidden p-0 sm:max-w-xl"
        >
            <DialogTitle class="sr-only">Ir a</DialogTitle>
            <DialogDescription class="sr-only"
                >Escribe a dónde quieres ir y presiona Enter.</DialogDescription
            >
            <div class="flex items-center gap-3 border-b pr-12 pl-4">
                <Search class="size-5 shrink-0 text-muted-foreground" />
                <input
                    ref="input"
                    v-model="query"
                    type="search"
                    role="combobox"
                    aria-label="¿A dónde vas?"
                    :aria-expanded="true"
                    aria-controls="palette-results"
                    :aria-activedescendant="
                        results[cursor] ? `palette-${cursor}` : undefined
                    "
                    placeholder="¿A dónde vas? Ej.: caja, productos, gasto…"
                    class="h-14 w-full bg-transparent text-base outline-none placeholder:text-muted-foreground"
                    @keydown="onListKey"
                />
            </div>
            <ul
                id="palette-results"
                role="listbox"
                class="max-h-[min(60vh,28rem)] overflow-y-auto p-2"
            >
                <li
                    v-if="results.length === 0"
                    class="px-3 py-8 text-center text-sm text-muted-foreground"
                >
                    No encontramos «{{ query }}». Prueba con otra palabra.
                </li>
                <li
                    v-for="(item, index) in results"
                    :id="`palette-${index}`"
                    :key="item.href"
                    role="option"
                    :aria-selected="index === cursor"
                >
                    <button
                        type="button"
                        class="flex min-h-12 w-full items-center gap-3 rounded-md px-3 text-left"
                        :class="
                            index === cursor
                                ? 'bg-accent text-accent-foreground'
                                : 'hover:bg-accent/60'
                        "
                        @mouseenter="cursor = index"
                        @click="go(item.href)"
                    >
                        <component
                            :is="item.icon"
                            class="size-5 shrink-0 text-brand"
                        />
                        <span class="min-w-0 flex-1">
                            <span class="block truncate font-semibold">{{
                                item.title
                            }}</span>
                            <span class="text-xs text-muted-foreground">{{
                                item.section
                            }}</span>
                        </span>
                        <kbd
                            v-if="item.shortcut"
                            class="rounded border px-1.5 text-xs text-muted-foreground"
                            >Alt {{ item.shortcut }}</kbd
                        >
                        <CornerDownLeft
                            v-if="index === cursor"
                            class="size-4 text-muted-foreground"
                        />
                    </button>
                </li>
            </ul>
            <p
                class="flex flex-wrap gap-x-4 gap-y-1 border-t bg-muted/50 px-4 py-2.5 text-xs text-muted-foreground"
            >
                <span><kbd class="font-semibold">↑ ↓</kbd> elegir</span>
                <span><kbd class="font-semibold">Enter</kbd> abrir</span>
                <span
                    ><kbd class="font-semibold">Ctrl K</kbd> abrir esta
                    búsqueda</span
                >
                <span
                    ><kbd class="font-semibold">Alt + letra</kbd> ir
                    directo</span
                >
            </p>
        </DialogContent>
    </Dialog>
</template>
