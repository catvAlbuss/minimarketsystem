<script setup lang="ts">
import InputError from '@/components/InputError.vue';
import { hintClass, labelClass } from './fields';

/**
 * Campo de formulario: etiqueta visible, ayuda corta y error debajo. El control va en el slot y
 * debe llevar el mismo `id` que `for` (y `aria-describedby` con `${for}-hint` si hay ayuda).
 */
withDefaults(
    defineProps<{
        label: string;
        for?: string;
        hint?: string;
        error?: string;
        optional?: boolean;
    }>(),
    { for: undefined, hint: '', error: '', optional: false },
);
</script>

<template>
    <div class="grid content-start gap-1.5">
        <label :for="$props.for" :class="labelClass">
            {{ label }}
            <span v-if="optional" class="font-normal text-muted-foreground">
                (opcional)</span
            >
        </label>
        <slot />
        <p
            v-if="hint"
            :id="$props.for ? `${$props.for}-hint` : undefined"
            :class="hintClass"
        >
            {{ hint }}
        </p>
        <InputError :message="error" />
    </div>
</template>
