<script setup lang="ts">
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';

defineProps<{ title: string }>();

const page = usePage();
const admin = computed(
    () => page.props.platformUser as { name: string; email: string } | null,
);
const flash = computed(
    () => page.props.flash as { success: string | null; error: string | null },
);

const logout = () => router.post('/logout');
</script>

<template>
    <Head :title="`${title} · Plataforma Hyper`" />
    <div
        class="min-h-screen bg-slate-50 text-slate-900 dark:bg-slate-950 dark:text-slate-100"
    >
        <header
            class="border-b border-slate-200 bg-white dark:border-slate-800 dark:bg-slate-900"
        >
            <div
                class="mx-auto flex max-w-6xl items-center justify-between px-6 py-3"
            >
                <Link href="/" class="font-bold tracking-tight">
                    Hyper
                    <span class="font-normal text-slate-500">· Plataforma</span>
                </Link>
                <div v-if="admin" class="flex items-center gap-3 text-sm">
                    <Link
                        href="/security"
                        class="text-slate-500 hover:underline"
                        >{{ admin.name }} · Seguridad</Link
                    >
                    <button
                        type="button"
                        class="rounded-md border border-slate-300 px-3 py-1 hover:bg-slate-100 dark:border-slate-700 dark:hover:bg-slate-800"
                        @click="logout"
                    >
                        Cerrar sesión
                    </button>
                </div>
            </div>
        </header>
        <main class="mx-auto max-w-6xl space-y-6 p-6">
            <p
                v-if="flash.success"
                role="status"
                class="rounded-lg border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800 dark:border-emerald-900 dark:bg-emerald-950 dark:text-emerald-200"
            >
                {{ flash.success }}
            </p>
            <p
                v-if="flash.error"
                role="alert"
                class="rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800 dark:border-red-900 dark:bg-red-950 dark:text-red-200"
            >
                {{ flash.error }}
            </p>
            <h1 class="text-2xl font-bold tracking-tight">{{ title }}</h1>
            <slot />
        </main>
    </div>
</template>
