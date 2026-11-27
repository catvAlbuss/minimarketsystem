<script setup lang="ts">
/**
 * Campo de formulario con etiqueta clara arriba, ayuda corta y error debajo. El control va en el slot
 * y debe usar el mismo `id` para que la etiqueta lo nombre.
 */
withDefaults(
    defineProps<{
        id: string;
        label: string;
        error?: string;
        hint?: string;
        optional?: boolean;
        locked?: boolean;
    }>(),
    { error: undefined, hint: undefined, optional: false, locked: false },
);
</script>

<template>
    <div class="grid content-start gap-1.5">
        <label
            :for="id"
            class="flex flex-wrap items-baseline gap-x-1.5 text-sm font-semibold text-foreground"
        >
            {{ label }}
            <span v-if="optional" class="font-normal text-muted-foreground"
                >(opcional)</span
            >
            <span v-if="locked" class="font-normal text-muted-foreground"
                >(no se puede cambiar)</span
            >
        </label>
        <slot />
        <p
            v-if="hint && !error"
            :id="`${id}-hint`"
            class="text-sm text-muted-foreground"
        >
            {{ hint }}
        </p>
        <p
            v-if="error"
            :id="`${id}-error`"
            role="alert"
            class="text-sm font-medium text-destructive"
        >
            {{ error }}
        </p>
    </div>
</template>
