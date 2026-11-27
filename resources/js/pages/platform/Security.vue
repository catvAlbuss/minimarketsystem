<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import InputError from '@/components/InputError.vue';
import PlatformLayout from '@/layouts/platform/PlatformLayout.vue';

defineProps<{
    enabled: boolean;
    required: boolean;
    qrSvg: string | null;
    secret: string | null;
}>();

const form = useForm({ code: '' });
const submit = () =>
    form.post('/security/two-factor', { onFinish: () => form.reset('code') });
</script>

<template>
    <PlatformLayout title="Seguridad">
        <section
            class="max-w-lg space-y-4 rounded-xl border border-slate-200 bg-white p-6 dark:border-slate-800 dark:bg-slate-900"
        >
            <h2 class="font-semibold">Verificación en dos pasos</h2>
            <p
                v-if="enabled"
                class="text-sm text-emerald-700 dark:text-emerald-300"
            >
                Activada. Cada inicio de sesión pide el código de tu app
                autenticadora.
            </p>
            <template v-else>
                <p class="text-sm text-slate-600 dark:text-slate-300">
                    {{
                        required
                            ? 'Es obligatoria para usar el panel.'
                            : 'Recomendada para proteger el panel.'
                    }}
                    Escanea el código con Google Authenticator, Microsoft
                    Authenticator o similar, y confirma con el código que
                    muestre.
                </p>
                <!-- SVG generado por el servidor (BaconQrCode) a partir del secreto de este administrador -->
                <div
                    v-if="qrSvg"
                    class="inline-block rounded-lg bg-white p-2"
                    v-html="qrSvg"
                />
                <p v-if="secret" class="text-xs text-slate-500">
                    ¿No puedes escanear? Clave:
                    <code class="font-mono">{{ secret }}</code>
                </p>
                <form class="flex gap-2" @submit.prevent="submit">
                    <input
                        v-model="form.code"
                        inputmode="numeric"
                        autocomplete="one-time-code"
                        maxlength="6"
                        required
                        aria-label="Código de verificación"
                        class="rounded-lg border border-slate-300 px-3 py-2 tracking-widest dark:border-slate-700 dark:bg-slate-950"
                    />
                    <button
                        type="submit"
                        :disabled="form.processing"
                        class="rounded-lg bg-blue-600 px-4 py-2 text-sm font-semibold text-white hover:bg-blue-700 disabled:opacity-60"
                    >
                        Activar
                    </button>
                </form>
                <InputError :message="form.errors.code" />
            </template>
        </section>
    </PlatformLayout>
</template>
