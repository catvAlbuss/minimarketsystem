<script setup lang="ts">
import { Head, router } from '@inertiajs/vue3';
import { ref } from 'vue';
import AppLayout from '@/layouts/AppLayout.vue';
import { type BreadcrumbItem } from '@/types';

const props = defineProps<{
    title: string;
    description: string;
    href: string;
    // Rango del reporte (el servidor lo acota a un año como máximo).
    period?: { from: string; to: string };
}>();

const from = ref(props.period?.from ?? '');
const to = ref(props.period?.to ?? '');

const applyPeriod = () => {
    router.get(
        props.href,
        { from: from.value || undefined, to: to.value || undefined },
        { preserveScroll: true },
    );
};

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

            <form
                v-if="period"
                class="flex flex-wrap items-end gap-3"
                @submit.prevent="applyPeriod"
            >
                <label
                    class="grid gap-1 text-sm text-slate-600 dark:text-slate-300"
                >
                    Desde
                    <input
                        v-model="from"
                        type="date"
                        required
                        class="rounded-lg border border-slate-300 bg-white px-3 py-2 text-slate-900 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-100"
                    />
                </label>
                <label
                    class="grid gap-1 text-sm text-slate-600 dark:text-slate-300"
                >
                    Hasta
                    <input
                        v-model="to"
                        type="date"
                        required
                        :min="from"
                        class="rounded-lg border border-slate-300 bg-white px-3 py-2 text-slate-900 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-100"
                    />
                </label>
                <button
                    type="submit"
                    class="rounded-lg bg-blue-600 px-4 py-2 text-sm font-semibold text-white hover:bg-blue-700"
                >
                    Ver período
                </button>
            </form>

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
