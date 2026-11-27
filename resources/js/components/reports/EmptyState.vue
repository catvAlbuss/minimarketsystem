<script setup lang="ts">
defineProps<{ message: string }>();
</script>

<template>
    <p
        class="px-6 py-12 text-center text-sm text-slate-500 dark:text-slate-400"
    >
        {{ message }}
    </p>
</template>
