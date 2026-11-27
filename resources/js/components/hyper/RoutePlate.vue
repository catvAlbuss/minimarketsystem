<script setup lang="ts">
/**
 * Encabezado de un área de trabajo como letrero de ruta: franja de color (la sede o la marca), título
 * condensado en mayúsculas y, a la derecha, la acción del área.
 */
withDefaults(
    defineProps<{
        title: string;
        ink?: string;
        as?: 'h1' | 'h2' | 'h3';
        subtitle?: string;
    }>(),
    { ink: 'var(--brand)', as: 'h2', subtitle: '' },
);
</script>

<template>
    <header class="flex flex-wrap items-end justify-between gap-3">
        <div class="flex min-w-0 items-stretch gap-3">
            <span
                aria-hidden="true"
                class="w-1.5 shrink-0 rounded-full"
                :style="{ background: ink }"
            />
            <div class="min-w-0">
                <component
                    :is="as"
                    class="plate-title text-foreground"
                    :class="as === 'h1' ? 'text-3xl sm:text-4xl' : 'text-xl'"
                >
                    {{ title }}
                </component>
                <p
                    v-if="subtitle"
                    class="mt-1 text-sm text-muted-foreground"
                >
                    {{ subtitle }}
                </p>
            </div>
        </div>
        <div v-if="$slots.default" class="flex flex-wrap items-center gap-2">
            <slot />
        </div>
    </header>
</template>
