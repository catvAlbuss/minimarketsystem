<script setup lang="ts">
/** Tecla de atajo visible junto a la acción que dispara (F2, F9, Esc, 1…4). */
withDefaults(defineProps<{ tone?: 'muted' | 'onBrand' }>(), {
    tone: 'muted',
});
</script>

<template>
    <kbd
        class="inline-flex h-6 min-w-6 items-center justify-center rounded border px-1.5 font-sans text-xs font-semibold tabular-nums"
        :class="
            tone === 'onBrand'
                ? 'border-brand-foreground/40 text-brand-foreground'
                : 'border-border bg-muted text-muted-foreground'
        "
    >
        <slot />
    </kbd>
</template>
