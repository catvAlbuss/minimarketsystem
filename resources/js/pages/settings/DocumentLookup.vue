<script setup lang="ts">
import { Head, useForm } from '@inertiajs/vue3';
import {
    ExternalLink,
    FlaskConical,
    IdCard,
    PiggyBank,
    ShieldCheck,
} from 'lucide-vue-next';
import { computed } from 'vue';
import DocumentLookupSettingsController from '@/actions/App/Http/Controllers/DocumentLookupSettingsController';
import RoutePlate from '@/components/hyper/RoutePlate.vue';
import InputError from '@/components/InputError.vue';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { useAlerts } from '@/composables/useAlerts';
import AppLayout from '@/layouts/AppLayout.vue';
import SettingsLayout from '@/layouts/settings/Layout.vue';

/**
 * Consultas de DNI (docs/11 §3): la tienda conecta SU cuenta de APIsPERU o json.pe y paga su propio
 * consumo (para una bodega suele bastar el plan gratis). El RUC no gasta: sale del padrón de SUNAT.
 */
type Provider = {
    id: string;
    label: string;
    free_monthly: number;
    signup_url: string;
    plans: string;
};

const props = defineProps<{
    settings: {
        provider: string | null;
        token_hint: string | null;
        enabled: boolean;
    };
    providers: Provider[];
    usage: { period: string; queries: number; cache_hits: number };
    simulated: boolean;
}>();

const alerts = useAlerts();
const form = useForm({
    provider: props.settings.provider ?? props.providers[0]?.id ?? 'apisperu',
    token: '',
    enabled: props.settings.provider ? props.settings.enabled : true,
});

const chosen = computed(
    () => props.providers.find((p) => p.id === form.provider) ?? null,
);
const savedForChosen = computed(
    () =>
        props.settings.provider === form.provider &&
        !!props.settings.token_hint,
);
const freeLeft = computed(() =>
    chosen.value
        ? Math.max(chosen.value.free_monthly - props.usage.queries, 0)
        : 0,
);
const usedPercent = computed(() =>
    chosen.value
        ? Math.min(
              100,
              Math.round(
                  (props.usage.queries / chosen.value.free_monthly) * 100,
              ),
          )
        : 0,
);
const monthLabel = computed(() =>
    new Date(`${props.usage.period}-15T12:00:00`).toLocaleDateString('es-PE', {
        month: 'long',
        year: 'numeric',
    }),
);

const save = () =>
    form.put(DocumentLookupSettingsController.update.url(), {
        preserveScroll: true,
        onSuccess: () => {
            form.reset('token');
            void alerts.toast(
                form.enabled ? 'Consulta de DNI conectada' : 'Guardado',
            );
        },
    });
</script>

<template>
    <AppLayout
        :breadcrumbs="[
            { title: 'Consultas DNI', href: '/settings/document-lookup' },
        ]"
    >
        <Head title="Consultas DNI" />

        <SettingsLayout>
            <div class="space-y-6">
                <RoutePlate
                    title="Consultas DNI"
                    subtitle="Escribe el DNI en caja y el nombre del cliente aparece solo. Usas tu propia cuenta: para una bodega, el plan gratis suele alcanzar."
                />

                <p
                    v-if="simulated"
                    class="flex gap-3 rounded-lg bg-now p-4 text-sm text-now-foreground"
                    role="status"
                >
                    <FlaskConical class="size-5 shrink-0" />
                    Modo de prueba local: cualquier DNI devuelve «CLIENTE
                    PRUEBA». Nada se consulta de verdad.
                </p>

                <p
                    class="flex gap-3 rounded-lg border border-border bg-muted/50 p-4 text-sm"
                >
                    <PiggyBank class="size-5 shrink-0 text-success" />
                    <span>
                        <strong>El RUC no gasta consultas:</strong> sale gratis
                        del padrón de SUNAT que actualizamos cada noche. Solo el
                        DNI usa tu cuenta.
                    </span>
                </p>

                <section
                    v-if="settings.provider"
                    aria-labelledby="usage-title"
                    class="rounded-lg border border-border p-4"
                >
                    <h2 id="usage-title" class="plate-title text-lg">
                        Consumo de {{ monthLabel }}
                    </h2>
                    <p class="figure-poster mt-1 text-3xl tabular-nums">
                        {{ usage.queries }}
                        <span
                            class="text-base font-normal text-muted-foreground"
                            >consultas</span
                        >
                    </p>
                    <div
                        v-if="chosen"
                        class="mt-3 h-2.5 overflow-hidden rounded-full bg-muted"
                        role="progressbar"
                        :aria-valuenow="usage.queries"
                        aria-valuemin="0"
                        :aria-valuemax="chosen.free_monthly"
                        :aria-label="`Consultas usadas de ${chosen.free_monthly} gratis`"
                    >
                        <div
                            class="h-full rounded-full transition-[width]"
                            :class="
                                usedPercent >= 90
                                    ? 'bg-destructive'
                                    : 'bg-brand'
                            "
                            :style="{ width: `${usedPercent}%` }"
                        />
                    </div>
                    <p v-if="chosen" class="mt-2 text-sm text-muted-foreground">
                        Te quedan
                        <strong class="text-foreground">{{ freeLeft }}</strong>
                        de las {{ chosen.free_monthly }} gratis de
                        {{ chosen.label }}.
                        <template v-if="usage.cache_hits">
                            Además, {{ usage.cache_hits }} búsquedas salieron de
                            la memoria sin gastar.
                        </template>
                    </p>
                </section>

                <form class="space-y-5" @submit.prevent="save">
                    <fieldset class="grid gap-3">
                        <legend class="mb-2 font-semibold">
                            1. Elige el servicio
                        </legend>
                        <label
                            v-for="provider in providers"
                            :key="provider.id"
                            class="flex cursor-pointer gap-3 rounded-lg border p-4 transition-colors"
                            :class="
                                form.provider === provider.id
                                    ? 'border-brand bg-brand/5'
                                    : 'border-border hover:bg-accent'
                            "
                        >
                            <input
                                v-model="form.provider"
                                type="radio"
                                name="provider"
                                :value="provider.id"
                                class="mt-1 size-5 accent-[var(--brand)]"
                            />
                            <span class="grid gap-1">
                                <span class="font-semibold">{{
                                    provider.label
                                }}</span>
                                <span class="text-sm text-muted-foreground">{{
                                    provider.plans
                                }}</span>
                                <a
                                    :href="provider.signup_url"
                                    target="_blank"
                                    rel="noopener"
                                    class="inline-flex w-fit items-center gap-1 text-sm font-semibold text-brand underline-offset-4 hover:underline"
                                    @click.stop
                                >
                                    Crear mi cuenta gratis
                                    <ExternalLink class="size-3.5" />
                                </a>
                            </span>
                        </label>
                        <InputError :message="form.errors.provider" />
                    </fieldset>

                    <div class="grid gap-2">
                        <Label for="token" class="font-semibold"
                            >2. Pega tu token</Label
                        >
                        <Input
                            id="token"
                            v-model.trim="form.token"
                            type="password"
                            autocomplete="off"
                            :placeholder="
                                savedForChosen
                                    ? `Guardado: ${settings.token_hint} (déjalo vacío para no cambiarlo)`
                                    : `Cópialo de tu panel de ${chosen?.label ?? 'tu cuenta'}`
                            "
                        />
                        <p
                            class="flex items-center gap-1.5 text-sm text-muted-foreground"
                        >
                            <ShieldCheck class="size-4" /> Se guarda cifrado y
                            lo probamos con una consulta antes de guardarlo.
                        </p>
                        <InputError :message="form.errors.token" />
                    </div>

                    <label
                        class="flex min-h-11 items-center gap-3 font-semibold"
                    >
                        <input
                            v-model="form.enabled"
                            type="checkbox"
                            class="size-5 accent-[var(--brand)]"
                        />
                        <IdCard class="size-5 text-brand" />
                        Buscar el nombre por DNI en caja
                    </label>

                    <button
                        type="submit"
                        :disabled="form.processing"
                        class="inline-flex min-h-11 items-center rounded-lg bg-brand px-5 font-semibold text-brand-foreground disabled:opacity-60"
                    >
                        {{
                            form.processing
                                ? 'Probando y guardando…'
                                : 'Guardar'
                        }}
                    </button>
                </form>
            </div>
        </SettingsLayout>
    </AppLayout>
</template>
