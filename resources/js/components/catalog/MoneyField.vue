<script setup lang="ts">
import { fieldClass } from './fields';

/** Monto en soles: prefijo S/ fijo, teclado numérico en el celular y cifras tabulares. */
const model = defineModel<number | string | null>({ required: true });
withDefaults(
    defineProps<{
        id: string;
        required?: boolean;
        invalid?: boolean;
        placeholder?: string;
        describedby?: string;
        label?: string;
    }>(),
    {
        required: false,
        invalid: false,
        placeholder: '0.00',
        describedby: undefined,
        label: undefined,
    },
);
</script>

<template>
    <div class="relative">
        <span
            aria-hidden="true"
            class="pointer-events-none absolute inset-y-0 left-3 grid place-items-center text-sm font-semibold text-muted-foreground"
            >S/</span
        >
        <input
            :id="id"
            v-model="model"
            type="number"
            inputmode="decimal"
            min="0"
            step="0.01"
            :required="required"
            :placeholder="placeholder"
            :aria-label="label"
            :aria-invalid="invalid || undefined"
            :aria-describedby="describedby"
            :class="[fieldClass, 'pl-9 text-right tabular-nums']"
        />
    </div>
</template>
