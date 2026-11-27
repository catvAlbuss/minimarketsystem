<script setup lang="ts">
import { LoaderCircle } from 'lucide-vue-next';
import {
    primaryButtonClass,
    secondaryButtonClass,
} from '@/components/people/controls';
import {
    Sheet,
    SheetContent,
    SheetDescription,
    SheetHeader,
    SheetTitle,
} from '@/components/ui/sheet';

/**
 * Formulario en panel lateral: la lista sigue a la vista detrás y el formulario no tapa el contexto.
 * En el celular ocupa toda la pantalla. El pie (Cancelar / Guardar) queda siempre visible.
 */
const open = defineModel<boolean>('open', { required: true });

withDefaults(
    defineProps<{
        title: string;
        description?: string;
        submitLabel?: string;
        processing?: boolean;
        wide?: boolean;
    }>(),
    {
        description: '',
        submitLabel: 'Guardar',
        processing: false,
        wide: false,
    },
);

const emit = defineEmits<{ submit: [] }>();
</script>

<template>
    <Sheet v-model:open="open">
        <SheetContent
            side="right"
            class="w-full gap-0 bg-card p-0 sm:max-w-xl"
            :class="wide ? 'lg:max-w-2xl' : ''"
        >
            <form
                class="flex h-full min-h-0 flex-col"
                novalidate
                @submit.prevent="emit('submit')"
            >
                <SheetHeader
                    class="gap-1 border-b border-border px-5 pt-5 pr-14 pb-4"
                >
                    <SheetTitle class="plate-title text-2xl text-foreground">
                        {{ title }}
                    </SheetTitle>
                    <SheetDescription
                        v-if="description"
                        class="text-sm text-muted-foreground"
                    >
                        {{ description }}
                    </SheetDescription>
                </SheetHeader>

                <div class="min-h-0 flex-1 space-y-6 overflow-y-auto px-5 py-5">
                    <slot />
                </div>

                <div
                    class="flex flex-col-reverse gap-2 border-t border-border bg-card px-5 py-4 sm:flex-row sm:justify-end"
                >
                    <button
                        type="button"
                        :class="secondaryButtonClass"
                        :disabled="processing"
                        @click="open = false"
                    >
                        Cancelar
                    </button>
                    <button
                        type="submit"
                        :class="primaryButtonClass"
                        :disabled="processing"
                    >
                        <LoaderCircle
                            v-if="processing"
                            class="size-5 animate-spin"
                            aria-hidden="true"
                        />
                        {{ processing ? 'Guardando…' : submitLabel }}
                    </button>
                </div>
            </form>
        </SheetContent>
    </Sheet>
</template>
