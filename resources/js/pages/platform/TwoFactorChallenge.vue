<script setup lang="ts">
import { Head, useForm } from '@inertiajs/vue3';
import InputError from '@/components/InputError.vue';

const form = useForm({ code: '' });
const submit = () =>
    form.post('/two-factor', { onFinish: () => form.reset('code') });
</script>

<template>
    <Head title="Verificación en dos pasos" />
    <main
        class="flex min-h-screen items-center justify-center bg-slate-50 p-6 dark:bg-slate-950"
    >
        <form
            class="w-full max-w-sm space-y-4 rounded-xl border border-slate-200 bg-white p-6 shadow-sm dark:border-slate-800 dark:bg-slate-900"
            @submit.prevent="submit"
        >
            <h1 class="text-xl font-bold">Verificación en dos pasos</h1>
            <p class="text-sm text-slate-500">
                Escribe el código de 6 dígitos de tu app autenticadora.
            </p>
            <input
                v-model="form.code"
                inputmode="numeric"
                autocomplete="one-time-code"
                maxlength="6"
                required
                autofocus
                aria-label="Código de verificación"
                class="w-full rounded-lg border border-slate-300 px-3 py-2 text-center text-lg tracking-widest dark:border-slate-700 dark:bg-slate-950"
            />
            <InputError :message="form.errors.code" />
            <button
                type="submit"
                :disabled="form.processing"
                class="w-full rounded-lg bg-blue-600 px-4 py-2 font-semibold text-white hover:bg-blue-700 disabled:opacity-60"
            >
                Verificar
            </button>
        </form>
    </main>
</template>
