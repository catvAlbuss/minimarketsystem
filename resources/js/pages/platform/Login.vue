<script setup lang="ts">
import { Head, useForm } from '@inertiajs/vue3';
import InputError from '@/components/InputError.vue';

const form = useForm({ email: '', password: '', remember: false });
const submit = () =>
    form.post('/login', { onFinish: () => form.reset('password') });
</script>

<template>
    <Head title="Plataforma Hyper" />
    <main
        class="flex min-h-screen items-center justify-center bg-slate-50 p-6 dark:bg-slate-950"
    >
        <form
            class="w-full max-w-sm space-y-4 rounded-xl border border-slate-200 bg-white p-6 shadow-sm dark:border-slate-800 dark:bg-slate-900"
            @submit.prevent="submit"
        >
            <h1 class="text-xl font-bold">Plataforma Hyper</h1>
            <p class="text-sm text-slate-500">
                Acceso solo para el equipo de Hyper.
            </p>
            <label class="block space-y-1 text-sm">
                <span class="font-medium">Correo</span>
                <input
                    v-model="form.email"
                    type="email"
                    required
                    autocomplete="username"
                    class="w-full rounded-lg border border-slate-300 px-3 py-2 dark:border-slate-700 dark:bg-slate-950"
                />
                <InputError :message="form.errors.email" />
            </label>
            <label class="block space-y-1 text-sm">
                <span class="font-medium">Contraseña</span>
                <input
                    v-model="form.password"
                    type="password"
                    required
                    autocomplete="current-password"
                    class="w-full rounded-lg border border-slate-300 px-3 py-2 dark:border-slate-700 dark:bg-slate-950"
                />
            </label>
            <button
                type="submit"
                :disabled="form.processing"
                class="w-full rounded-lg bg-blue-600 px-4 py-2 font-semibold text-white hover:bg-blue-700 disabled:opacity-60"
            >
                Ingresar
            </button>
        </form>
    </main>
</template>
