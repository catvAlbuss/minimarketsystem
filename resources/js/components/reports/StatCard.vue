<script setup lang="ts">
defineProps<{ label: string; value: string; hint?: string }>();
</script>

<template>
    <div
        class="rounded-xl border border-slate-200 bg-white p-4 dark:border-slate-800 dark:bg-slate-950"
    >
        <p
            class="text-xs font-medium tracking-wide text-slate-500 uppercase dark:text-slate-400"
        >
            {{ label }}
        </p>
        <p
            class="mt-1 text-2xl font-bold text-slate-900 tabular-nums dark:text-slate-100"
        >
            {{ value }}
        </p>
        <p v-if="hint" class="mt-1 text-xs text-slate-500 dark:text-slate-400">
            {{ hint }}
        </p>
    </div>
</template>
