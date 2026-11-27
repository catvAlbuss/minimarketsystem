<script setup lang="ts">
import { Head, useForm } from '@inertiajs/vue3';
import { CreditCard, FlaskConical, ShieldCheck } from 'lucide-vue-next';
import PaymentSettingsController from '@/actions/App/Http/Controllers/PaymentSettingsController';
import RoutePlate from '@/components/hyper/RoutePlate.vue';
import InputError from '@/components/InputError.vue';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { useAlerts } from '@/composables/useAlerts';
import AppLayout from '@/layouts/AppLayout.vue';
import SettingsLayout from '@/layouts/settings/Layout.vue';

/**
 * Pagos en línea con Culqi (docs/14): la tienda pega sus propias llaves y recibe su dinero directo.
 * La llave secreta nunca vuelve a mostrarse completa.
 */
const props = defineProps<{
    settings: {
        public_key: string | null;
        secret_hint: string | null;
        enabled: boolean;
        test_mode: boolean;
    };
    simulated: boolean;
}>();

const alerts = useAlerts();
const form = useForm({
    public_key: props.settings.public_key ?? '',
    secret_key: '',
    enabled: props.settings.enabled,
});

const save = () =>
    form.put(PaymentSettingsController.update.url(), {
        preserveScroll: true,
        onSuccess: () => {
            form.reset('secret_key');
            void alerts.toast('Pagos en línea guardados');
        },
    });
</script>

<template>
    <AppLayout
        :breadcrumbs="[{ title: 'Pagos en línea', href: '/settings/payments' }]"
    >
        <Head title="Pagos en línea" />

        <SettingsLayout>
            <div class="space-y-6">
                <RoutePlate
                    title="Pagos en línea"
                    subtitle="Tus clientes pagan con tarjeta o Yape en tu tienda online y el dinero llega directo a tu cuenta de Culqi."
                />

                <p
                    v-if="simulated"
                    class="flex gap-3 rounded-lg bg-now p-4 text-sm text-now-foreground"
                    role="status"
                >
                    <FlaskConical class="size-5 shrink-0" />
                    Modo de prueba local: los pagos se simulan (cualquier token
                    aprueba; uno que contenga «declined» se rechaza). Nada se
                    cobra de verdad.
                </p>

                <form class="space-y-5" @submit.prevent="save">
                    <div class="grid gap-2">
                        <Label for="public_key">Llave pública</Label>
                        <Input
                            id="public_key"
                            v-model="form.public_key"
                            autocomplete="off"
                            placeholder="pk_test_…"
                        />
                        <InputError :message="form.errors.public_key" />
                    </div>

                    <div class="grid gap-2">
                        <Label for="secret_key">Llave secreta</Label>
                        <Input
                            id="secret_key"
                            v-model="form.secret_key"
                            type="password"
                            autocomplete="off"
                            :placeholder="
                                settings.secret_hint
                                    ? `Guardada: ${settings.secret_hint} (déjala vacía para no cambiarla)`
                                    : 'sk_test_…'
                            "
                        />
                        <p
                            class="flex items-center gap-1.5 text-sm text-muted-foreground"
                        >
                            <ShieldCheck class="size-4" /> Se guarda cifrada.
                            Nadie la vuelve a ver completa.
                        </p>
                        <InputError :message="form.errors.secret_key" />
                    </div>

                    <label
                        class="flex min-h-11 items-center gap-3 font-semibold"
                    >
                        <input
                            v-model="form.enabled"
                            type="checkbox"
                            class="size-5 accent-[var(--brand)]"
                        />
                        <CreditCard class="size-5 text-brand" />
                        Aceptar pagos en línea en mi tienda
                    </label>

                    <p
                        v-if="settings.public_key"
                        class="text-sm text-muted-foreground"
                    >
                        Modo actual:
                        <strong>{{
                            settings.test_mode
                                ? 'prueba (no se cobra dinero real)'
                                : 'producción (cobros reales)'
                        }}</strong>
                    </p>

                    <button
                        type="submit"
                        :disabled="form.processing"
                        class="inline-flex min-h-11 items-center rounded-lg bg-brand px-5 font-semibold text-brand-foreground disabled:opacity-60"
                    >
                        {{ form.processing ? 'Guardando…' : 'Guardar' }}
                    </button>
                </form>
            </div>
        </SettingsLayout>
    </AppLayout>
</template>
