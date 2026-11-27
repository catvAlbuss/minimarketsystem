<script setup lang="ts">
/** Grupo de campos dentro de un formulario largo (Datos personales, Trabajo, Acceso). */
defineProps<{ title: string }>();
</script>

<template>
    <fieldset class="grid gap-4 sm:grid-cols-2">
        <legend
            class="plate-title mb-3 w-full border-b border-border pb-2 text-base text-foreground"
        >
            {{ title }}
        </legend>
        <slot />
    </fieldset>
</template>
