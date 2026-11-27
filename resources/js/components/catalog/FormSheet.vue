<script setup lang="ts">
import {
    Sheet,
    SheetContent,
    SheetDescription,
    SheetHeader,
    SheetTitle,
} from '@/components/ui/sheet';

/**
 * Panel lateral para los formularios de mercadería y compras: título de letrero, cuerpo con scroll y
 * la acción principal siempre visible abajo. En el celular ocupa todo el ancho.
 */
const open = defineModel<boolean>('open', { required: true });
withDefaults(
    defineProps<{ title: string; description?: string; wide?: boolean }>(),
    { description: '', wide: false },
);
</script>

<template>
    <Sheet v-model:open="open">
        <SheetContent
            side="right"
            class="w-full gap-0 p-0"
            :class="wide ? 'sm:max-w-2xl' : 'sm:max-w-lg'"
        >
            <SheetHeader class="border-b px-5 pt-5 pb-4 sm:px-6">
                <SheetTitle class="plate-title pr-10 text-2xl">{{
                    title
                }}</SheetTitle>
                <SheetDescription v-if="description" class="text-sm">
                    {{ description }}
                </SheetDescription>
            </SheetHeader>
            <div class="flex-1 overflow-y-auto px-5 py-5 sm:px-6">
                <slot />
            </div>
            <div
                v-if="$slots.footer"
                class="flex flex-wrap items-center justify-end gap-2 border-t bg-card px-5 py-3 sm:px-6"
            >
                <slot name="footer" />
            </div>
        </SheetContent>
    </Sheet>
</template>
