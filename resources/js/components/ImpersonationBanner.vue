<script setup lang="ts">
import { router, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';

const page = usePage();
const admin = computed(() => page.props.impersonatedBy as string | null);
const stop = () => router.post('/impersonate/stop');
</script>

<template>
    <div
        v-if="admin"
        role="status"
        class="flex flex-wrap items-center justify-center gap-3 border-b border-violet-200 bg-violet-50 px-4 py-2 text-sm text-violet-900 dark:border-violet-900 dark:bg-violet-950 dark:text-violet-200"
    >
        <span>Sesión de soporte de Hyper ({{ admin }}): solo lectura.</span>
        <button
            type="button"
            class="rounded-md border border-violet-300 px-2 py-0.5 font-semibold hover:bg-violet-100 dark:border-violet-700 dark:hover:bg-violet-900"
            @click="stop"
        >
            Salir del modo soporte
        </button>
    </div>
</template>
