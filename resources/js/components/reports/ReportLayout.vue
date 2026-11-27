<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import AppLayout from '@/layouts/AppLayout.vue';
import { type BreadcrumbItem } from '@/types';

const props = defineProps<{
    title: string;
    description: string;
    href: string;
}>();

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Reportes', href: props.href },
    { title: props.title, href: props.href },
];
</script>

<template>
    <Head :title="title" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <main class="space-y-6 p-6">
            <header class="space-y-1">
                <h1
                    class="text-2xl font-bold tracking-tight text-slate-900 dark:text-slate-100"
                >
                    {{ title }}
                </h1>
                <p class="text-sm text-slate-500 dark:text-slate-400">
                    {{ description }}
                </p>
            </header>

            <section
                v-if="$slots.stats"
                aria-label="Resumen"
                class="grid gap-4 sm:grid-cols-3"
            >
                <slot name="stats" />
            </section>

            <section
                class="overflow-hidden rounded-xl border border-slate-200 bg-white dark:border-slate-800 dark:bg-slate-950"
            >
                <slot />
            </section>
        </main>
    </AppLayout>
</template>
