<script setup lang="ts">
import { ChevronUp } from 'lucide-vue-next';
import {
    DialogContent,
    DialogDescription,
    DialogOverlay,
    DialogPortal,
    DialogRoot,
    DialogTitle,
} from 'reka-ui';
import PosKey from './PosKey.vue';
import { amount } from './types';

/**
 * Ticket en celular y tablet: una barra pegada abajo (dentro del área de trabajo, sin tapar el riel) con el total y Cobrar; al tocarla, el ticket sube
 * como panel. En escritorio no se muestra (el ticket vive en la columna derecha).
 */
defineProps<{ count: number; total: number; disabled?: boolean }>();
const open = defineModel<boolean>('open', { required: true });
defineEmits<{ checkout: [] }>();
</script>

<template>
    <div
        class="sticky bottom-0 z-30 col-span-full -mx-3 -mb-5 sm:-mx-6 lg:hidden"
    >
        <div
            class="border-t border-border bg-card/95 px-3 pt-2 pb-[max(0.5rem,env(safe-area-inset-bottom))] shadow-[0_-8px_24px_-12px_color-mix(in_oklch,var(--rail)_40%,transparent)] backdrop-blur-sm"
        >
            <div class="flex items-center gap-2">
                <button
                    type="button"
                    class="flex min-h-14 min-w-0 flex-1 items-center gap-3 rounded-lg px-2 text-left hover:bg-accent"
                    :aria-label="`Ver ticket: ${count} productos, total S/ ${amount(total)}`"
                    @click="open = true"
                >
                    <span
                        class="grid size-10 shrink-0 place-items-center rounded-full bg-secondary text-lg font-bold text-secondary-foreground tabular-nums"
                        >{{ count }}</span
                    >
                    <span class="min-w-0">
                        <span
                            class="flex items-center gap-1 text-sm text-muted-foreground"
                            >Ver ticket
                            <ChevronUp aria-hidden="true" class="size-4"
                        /></span>
                        <span
                            class="figure-poster block text-3xl text-foreground"
                            ><span class="mr-0.5 text-base">S/</span
                            >{{ amount(total) }}</span
                        >
                    </span>
                </button>
                <button
                    type="button"
                    class="flex min-h-14 items-center gap-2 rounded-lg bg-brand px-6 text-brand-foreground disabled:opacity-40"
                    :disabled="disabled || count === 0"
                    @click="$emit('checkout')"
                >
                    <span class="plate-title text-2xl">Cobrar</span>
                    <PosKey tone="onBrand" class="hidden sm:inline-flex"
                        >F9</PosKey
                    >
                </button>
            </div>
        </div>

        <DialogRoot v-model:open="open">
            <DialogPortal>
                <DialogOverlay
                    class="fixed inset-0 z-50 bg-[color-mix(in_oklch,var(--rail)_60%,transparent)] data-[state=closed]:animate-out data-[state=closed]:fade-out-0 data-[state=open]:animate-in data-[state=open]:fade-in-0"
                />
                <DialogContent
                    class="fixed inset-x-0 bottom-0 z-50 flex h-[85svh] flex-col overflow-hidden rounded-t-2xl border-t border-border bg-card pb-[env(safe-area-inset-bottom)] data-[state=closed]:animate-out data-[state=closed]:slide-out-to-bottom data-[state=open]:animate-in data-[state=open]:duration-300 data-[state=open]:slide-in-from-bottom"
                >
                    <DialogTitle class="sr-only"
                        >Ticket de la venta</DialogTitle
                    >
                    <DialogDescription class="sr-only"
                        >Revisa cantidades y cobra.</DialogDescription
                    >
                    <button
                        type="button"
                        class="mx-auto grid h-11 w-full shrink-0 place-items-center"
                        aria-label="Bajar el ticket"
                        @click="open = false"
                    >
                        <span
                            aria-hidden="true"
                            class="h-1.5 w-12 rounded-full bg-border"
                        />
                    </button>
                    <div class="min-h-0 flex-1">
                        <slot />
                    </div>
                </DialogContent>
            </DialogPortal>
        </DialogRoot>
    </div>
</template>
