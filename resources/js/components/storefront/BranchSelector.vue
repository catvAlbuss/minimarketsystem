<script setup lang="ts">
import { Check, Clock, MapPin, X } from 'lucide-vue-next';
import {
    DialogClose,
    DialogContent,
    DialogDescription,
    DialogOverlay,
    DialogPortal,
    DialogRoot,
    DialogTitle,
} from 'reka-ui';
import type { Branch } from '@/composables/useStorefront';

/**
 * "¿Dónde recibes tu pedido?": la sede define el stock y desde dónde sale el delivery o dónde
 * se recoge. En el celular se abre como hoja inferior; en la PC como panel centrado.
 * Se abre desde BranchButton (cabecera o franja móvil) o desde la banda de ofertas.
 */
defineProps<{
    branches: Branch[];
    selectedBranchId: number | null;
}>();

const emit = defineEmits<{
    'update:branch': [id: number | null];
}>();

const open = defineModel<boolean>('open', { default: false });
const hours = (branch: Branch) =>
    `${branch.opening_time?.slice(0, 5)} a ${branch.closing_time?.slice(0, 5)}`;

const choose = (id: number | null) => {
    emit('update:branch', id);
    open.value = false;
};

const option =
    'flex min-h-14 w-full items-start gap-3 rounded-md border px-3 py-3 text-left transition-colors';
</script>

<template>
    <DialogRoot v-model:open="open">
        <DialogPortal>
            <DialogOverlay
                class="fixed inset-0 z-50 bg-foreground/40 data-[state=closed]:animate-out data-[state=closed]:fade-out-0 data-[state=open]:animate-in data-[state=open]:fade-in-0 dark:bg-black/60"
            />
            <DialogContent
                class="fixed inset-x-0 bottom-0 z-50 flex max-h-[85dvh] flex-col rounded-t-xl border border-border bg-background shadow-xl data-[state=closed]:animate-out data-[state=closed]:fade-out-0 data-[state=open]:animate-in data-[state=open]:fade-in-0 max-sm:data-[state=closed]:slide-out-to-bottom max-sm:data-[state=open]:slide-in-from-bottom sm:inset-x-auto sm:top-1/2 sm:bottom-auto sm:left-1/2 sm:w-full sm:max-w-lg sm:-translate-x-1/2 sm:-translate-y-1/2 sm:rounded-xl sm:data-[state=closed]:zoom-out-95 sm:data-[state=open]:zoom-in-95"
            >
                <div
                    class="flex items-start justify-between gap-3 border-b border-border px-4 py-4"
                >
                    <div>
                        <DialogTitle class="text-lg font-semibold"
                            >¿Dónde recibes tu pedido?</DialogTitle
                        >
                        <DialogDescription
                            class="mt-0.5 text-sm text-muted-foreground"
                        >
                            Verás los precios y el stock de la sede que elijas.
                            Desde ahí sale tu delivery o recoges tu pedido.
                        </DialogDescription>
                    </div>
                    <DialogClose
                        class="-mt-1 -mr-1 flex size-11 shrink-0 items-center justify-center rounded-md hover:bg-secondary"
                        aria-label="Cerrar"
                    >
                        <X class="size-5" aria-hidden="true" />
                    </DialogClose>
                </div>

                <ul class="space-y-2 overflow-y-auto p-4">
                    <li>
                        <button
                            type="button"
                            :class="[
                                option,
                                selectedBranchId === null
                                    ? 'border-brand ring-1 ring-brand'
                                    : 'border-border hover:bg-secondary',
                            ]"
                            :aria-pressed="selectedBranchId === null"
                            @click="choose(null)"
                        >
                            <span class="flex-1">
                                <span class="block font-semibold"
                                    >Todas las sedes</span
                                >
                                <span
                                    class="block text-sm text-muted-foreground"
                                    >Mira todo el catálogo y elige al
                                    pagar.</span
                                >
                            </span>
                            <Check
                                v-if="selectedBranchId === null"
                                class="size-5 shrink-0"
                                aria-hidden="true"
                            />
                        </button>
                    </li>
                    <li v-for="branch in branches" :key="branch.id">
                        <button
                            type="button"
                            :class="[
                                option,
                                selectedBranchId === branch.id
                                    ? 'border-brand ring-1 ring-brand'
                                    : 'border-border hover:bg-secondary',
                            ]"
                            :aria-pressed="selectedBranchId === branch.id"
                            @click="choose(branch.id)"
                        >
                            <span class="min-w-0 flex-1">
                                <span class="block font-semibold">{{
                                    branch.name
                                }}</span>
                                <span
                                    v-if="branch.address"
                                    class="mt-0.5 flex items-start gap-1.5 text-sm text-muted-foreground"
                                >
                                    <MapPin
                                        class="mt-0.5 size-3.5 shrink-0"
                                        aria-hidden="true"
                                    />
                                    {{ branch.address }}
                                </span>
                                <span
                                    v-if="branch.opening_time"
                                    class="mt-0.5 flex items-center gap-1.5 text-sm text-muted-foreground tabular-nums"
                                >
                                    <Clock
                                        class="size-3.5 shrink-0"
                                        aria-hidden="true"
                                    />
                                    {{ hours(branch) }}
                                </span>
                            </span>
                            <Check
                                v-if="selectedBranchId === branch.id"
                                class="size-5 shrink-0"
                                aria-hidden="true"
                            />
                        </button>
                    </li>
                    <li
                        v-if="branches.length === 0"
                        class="rounded-md border border-dashed border-border px-4 py-6 text-center text-sm text-muted-foreground"
                    >
                        Esta tienda aún no publicó sus sedes.
                    </li>
                </ul>
            </DialogContent>
        </DialogPortal>
    </DialogRoot>
</template>
