<script setup lang="ts">
/** Sello circular de descuento ("-15% DSCTO"), en rojo de oferta con la cifra condensada. */
withDefaults(defineProps<{ percent: number; size?: 'md' | 'lg' }>(), {
    size: 'md',
});
</script>

<template>
    <span
        class="seal flex shrink-0 -rotate-6 flex-col items-center justify-center rounded-full bg-destructive text-destructive-foreground"
        :class="size === 'lg' ? 'size-[4.5rem]' : 'size-14'"
    >
        <span class="sr-only">{{ percent }} % de descuento</span>
        <span
            class="figure-poster leading-none"
            :class="size === 'lg' ? 'text-[1.65rem]' : 'text-xl'"
            aria-hidden="true"
            >-{{ percent }}<span class="text-[0.6em]">%</span></span
        >
        <span
            class="plate-title text-[0.6rem] tracking-[0.08em]"
            aria-hidden="true"
            >Dscto.</span
        >
    </span>
</template>

<style scoped>
.seal {
    box-shadow: 0 4px 10px -4px
        color-mix(in oklch, var(--destructive) 60%, transparent);
}
</style>
