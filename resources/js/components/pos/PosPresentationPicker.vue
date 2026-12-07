<script setup lang="ts">
import { computed } from 'vue';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogTitle,
} from '@/components/ui/dialog';
import { amount, type PosPresentation, type PosProduct } from './types';

/**
 * «¿Cómo lo lleva?» (docs/04 §11): un producto que también se vende por paquete (six pack, caja) se
 * elige con un toque o con el número del teclado (1 = unidad, 2 = el primer paquete…).
 */
const props = defineProps<{ product: PosProduct | null }>();
const emit = defineEmits<{
    choose: [presentation: PosPresentation | null];
    close: [];
}>();

const open = computed({
    get: () => props.product !== null,
    set: (value: boolean) => {
        if (!value) {
            emit('close');
        }
    },
});

const options = computed(() =>
    props.product
        ? [
              {
                  key: 'unit',
                  name: 'Unidad',
                  detail: '1 u.',
                  price: Number(props.product.final_price),
                  presentation: null as PosPresentation | null,
                  enough: props.product.stock >= 1,
              },
              ...(props.product.sale_presentations ?? []).map((p) => ({
                  key: String(p.id),
                  name: p.name,
                  detail: `${p.units} u.`,
                  price: Number(p.price),
                  presentation: p,
                  enough: props.product!.stock >= p.units,
              })),
          ]
        : [],
);

const onKeydown = (event: KeyboardEvent) => {
    const index = Number(event.key) - 1;
    const option = options.value[index];
    if (option && option.enough) {
        event.preventDefault();
        emit('choose', option.presentation);
    }
};
</script>

<template>
    <Dialog v-model:open="open">
        <DialogContent class="max-w-md gap-5 p-6" @keydown="onKeydown">
            <div>
                <DialogTitle class="plate-title text-2xl"
                    >¿Cómo lo lleva?</DialogTitle
                >
                <DialogDescription class="text-base">
                    {{ product?.name }} · quedan {{ product?.stock }} u.
                </DialogDescription>
            </div>
            <div class="grid gap-3">
                <button
                    v-for="(option, index) in options"
                    :key="option.key"
                    type="button"
                    :disabled="!option.enough"
                    class="flex min-h-16 items-center justify-between gap-4 rounded-lg border-2 border-border px-4 py-3 text-left transition-colors hover:border-brand focus-visible:border-brand focus-visible:outline-none disabled:cursor-not-allowed disabled:opacity-50"
                    @click="emit('choose', option.presentation)"
                >
                    <span class="flex items-center gap-3">
                        <kbd
                            class="grid size-8 shrink-0 place-items-center rounded border border-border text-sm font-semibold text-muted-foreground"
                            >{{ index + 1 }}</kbd
                        >
                        <span>
                            <span class="block text-lg font-semibold">{{
                                option.name
                            }}</span>
                            <span class="block text-sm text-muted-foreground">
                                {{
                                    option.enough
                                        ? option.detail
                                        : 'No alcanza el stock'
                                }}
                            </span>
                        </span>
                    </span>
                    <span class="text-xl font-bold tabular-nums"
                        >S/ {{ amount(option.price) }}</span
                    >
                </button>
            </div>
        </DialogContent>
    </Dialog>
</template>
