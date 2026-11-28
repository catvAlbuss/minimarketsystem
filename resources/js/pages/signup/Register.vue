<script setup lang="ts">
import { Head, useForm } from '@inertiajs/vue3';
import { useDebounceFn } from '@vueuse/core';
import { ref, watch } from 'vue';
import InputError from '@/components/InputError.vue';
import TurnstileWidget from '@/components/storefront/TurnstileWidget.vue';
import { formatMoney } from '@/lib/format';

type Plan = {
    id: number;
    code: string;
    name: string;
    price_cents: number;
    limits: {
        branches: number | null;
        users: number | null;
        dni_lookups?: number | null;
    };
    features: Record<string, boolean>;
};

const props = defineProps<{
    plans: Plan[];
    baseDomain: string;
    trialDays: number;
    turnstileSiteKey: string | null;
}>();

const form = useForm({
    business_name: '',
    slug: '',
    plan_id: props.plans[1]?.id ?? props.plans[0]?.id ?? '',
    owner_name: '',
    owner_email: '',
    owner_password: '',
    owner_password_confirmation: '',
    terms: false,
    captcha_token: null as string | null,
});

const slugStatus = ref<'idle' | 'checking' | 'available' | 'taken'>('idle');
const slugTouched = ref(false);

/** Sugerencia de subdominio a partir del nombre (hasta que la persona lo edite). */
const slugify = (value: string) =>
    value
        .toLowerCase()
        .normalize('NFD')
        .replace(/[̀-ͯ]/g, '')
        .replace(/[^a-z0-9]+/g, '-')
        .replace(/^-+|-+$/g, '')
        .slice(0, 40);

watch(
    () => form.business_name,
    (name) => {
        if (!slugTouched.value) form.slug = slugify(name);
    },
);

const checkSlug = useDebounceFn(async (slug: string) => {
    if (slug.length < 3) return (slugStatus.value = 'idle');
    slugStatus.value = 'checking';
    const res = await fetch(
        `/slug-disponible?slug=${encodeURIComponent(slug)}`,
        { headers: { Accept: 'application/json' } },
    );
    const data = await res.json();
    slugStatus.value = data.available ? 'available' : 'taken';
}, 350);

watch(
    () => form.slug,
    (slug) => checkSlug(slug),
);

const features: Record<string, string> = {
    storefront: 'Tienda online',
    delivery: 'Delivery',
    custom_domain: 'Dominio propio',
    reports: 'Reportes',
};

const submit = () =>
    form.post('/', { onError: () => (form.captcha_token = null) });
const input =
    'w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm text-slate-900 focus:border-blue-600 focus:ring-2 focus:ring-blue-600/20 focus:outline-none';
</script>

<template>
    <Head title="Crea tu tienda en Hyper" />
    <main class="min-h-screen bg-slate-50 px-4 py-10 text-slate-900">
        <div class="mx-auto max-w-5xl space-y-8">
            <header class="space-y-2 text-center">
                <h1 class="text-3xl font-bold tracking-tight">
                    Tu minimarket, en línea en minutos
                </h1>
                <p class="text-slate-600">
                    Caja con lector de código de barras, inventario, tienda
                    online y delivery. {{ trialDays }} días gratis, sin tarjeta.
                </p>
            </header>

            <section aria-labelledby="planes" class="space-y-3">
                <h2 id="planes" class="text-lg font-semibold">
                    1. Elige tu plan
                </h2>
                <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
                    <label
                        v-for="plan in plans"
                        :key="plan.id"
                        class="cursor-pointer rounded-xl border bg-white p-4 transition"
                        :class="
                            form.plan_id === plan.id
                                ? 'border-blue-600 ring-2 ring-blue-600/20'
                                : 'border-slate-200 hover:border-slate-300'
                        "
                    >
                        <input
                            v-model="form.plan_id"
                            type="radio"
                            :value="plan.id"
                            class="sr-only"
                        />
                        <span class="block font-semibold">{{
                            plan.name.replace(' (mensual)', '')
                        }}</span>
                        <span class="block text-2xl font-bold tabular-nums"
                            >{{ formatMoney(plan.price_cents / 100)
                            }}<span class="text-sm font-normal text-slate-500"
                                >/mes</span
                            ></span
                        >
                        <ul class="mt-2 space-y-1 text-xs text-slate-600">
                            <li>
                                {{
                                    plan.limits.branches === null
                                        ? 'Sucursales ilimitadas'
                                        : `${plan.limits.branches} sucursal(es)`
                                }}
                            </li>
                            <li>
                                {{
                                    plan.limits.users === null
                                        ? 'Usuarios ilimitados'
                                        : `${plan.limits.users} usuarios`
                                }}
                            </li>
                            <li>
                                {{
                                    plan.limits.dni_lookups === null
                                        ? 'Consultas DNI sin tope'
                                        : `${plan.limits.dni_lookups ?? 0} consultas DNI al mes`
                                }}
                                · RUC gratis
                            </li>
                            <li
                                v-for="(label, key) in features"
                                :key="key"
                                :class="
                                    plan.features[key]
                                        ? ''
                                        : 'text-slate-400 line-through'
                                "
                            >
                                {{ label }}
                            </li>
                        </ul>
                    </label>
                </div>
                <InputError :message="form.errors.plan_id" />
            </section>

            <form
                class="grid gap-6 rounded-xl border border-slate-200 bg-white p-6 lg:grid-cols-2"
                @submit.prevent="submit"
            >
                <fieldset class="space-y-3">
                    <legend class="text-lg font-semibold">2. Tu negocio</legend>
                    <label class="block space-y-1 text-sm"
                        ><span class="font-medium">Nombre comercial</span>
                        <input
                            v-model="form.business_name"
                            required
                            maxlength="100"
                            :class="input"
                            placeholder="Bodega Rosita"
                        />
                        <InputError :message="form.errors.business_name" />
                    </label>
                    <label class="block space-y-1 text-sm"
                        ><span class="font-medium">Dirección de tu tienda</span>
                        <span class="flex items-center gap-1">
                            <input
                                v-model="form.slug"
                                required
                                maxlength="40"
                                :class="input"
                                @input="slugTouched = true"
                            />
                            <span
                                class="text-sm whitespace-nowrap text-slate-500"
                                >.{{ baseDomain }}</span
                            >
                        </span>
                        <span
                            v-if="slugStatus === 'available'"
                            class="text-xs text-emerald-700"
                            >Disponible</span
                        >
                        <span
                            v-else-if="slugStatus === 'taken'"
                            class="text-xs text-red-700"
                            >No disponible: prueba con otro</span
                        >
                        <InputError :message="form.errors.slug" />
                    </label>
                </fieldset>

                <fieldset class="space-y-3">
                    <legend class="text-lg font-semibold">3. Tu cuenta</legend>
                    <label class="block space-y-1 text-sm"
                        ><span class="font-medium">Tu nombre</span>
                        <input
                            v-model="form.owner_name"
                            required
                            maxlength="100"
                            autocomplete="name"
                            :class="input"
                        />
                        <InputError :message="form.errors.owner_name" />
                    </label>
                    <label class="block space-y-1 text-sm"
                        ><span class="font-medium">Correo</span>
                        <input
                            v-model="form.owner_email"
                            type="email"
                            required
                            autocomplete="email"
                            :class="input"
                        />
                        <InputError :message="form.errors.owner_email" />
                    </label>
                    <div class="grid gap-3 sm:grid-cols-2">
                        <label class="block space-y-1 text-sm"
                            ><span class="font-medium">Contraseña</span>
                            <input
                                v-model="form.owner_password"
                                type="password"
                                required
                                autocomplete="new-password"
                                :class="input"
                            />
                        </label>
                        <label class="block space-y-1 text-sm"
                            ><span class="font-medium"
                                >Repite la contraseña</span
                            >
                            <input
                                v-model="form.owner_password_confirmation"
                                type="password"
                                required
                                autocomplete="new-password"
                                :class="input"
                            />
                        </label>
                    </div>
                    <InputError :message="form.errors.owner_password" />
                </fieldset>

                <div class="space-y-3 lg:col-span-2">
                    <label class="flex items-start gap-2 text-sm">
                        <input
                            v-model="form.terms"
                            type="checkbox"
                            class="mt-0.5"
                        />
                        <span
                            >Acepto los términos del servicio y la política de
                            privacidad.</span
                        >
                    </label>
                    <InputError :message="form.errors.terms" />
                    <TurnstileWidget
                        v-if="turnstileSiteKey"
                        :site-key="turnstileSiteKey"
                        @token="form.captcha_token = $event"
                    />
                    <InputError :message="form.errors.captcha_token" />
                    <button
                        type="submit"
                        :disabled="
                            form.processing ||
                            slugStatus === 'taken' ||
                            (!!turnstileSiteKey && !form.captcha_token)
                        "
                        class="w-full rounded-lg bg-blue-600 px-4 py-3 font-semibold text-white hover:bg-blue-700 disabled:opacity-60 sm:w-auto"
                    >
                        {{
                            form.processing
                                ? 'Creando tu tienda…'
                                : `Crear mi tienda gratis por ${trialDays} días`
                        }}
                    </button>
                </div>
            </form>
        </div>
    </main>
</template>
