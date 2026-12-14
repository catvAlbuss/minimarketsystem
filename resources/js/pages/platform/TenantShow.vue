<script setup lang="ts">
import { router, useForm } from '@inertiajs/vue3';
import { watch } from 'vue';
import InputError from '@/components/InputError.vue';
import PlatformLayout from '@/layouts/platform/PlatformLayout.vue';
import { formatInteger, formatMoney } from '@/lib/format';
import { formatDate, subscriptionLabels } from './subscription';
import { useTenantActions } from './tenantActions';

type Payment = {
    id: number;
    amount_cents: number;
    method: string;
    reference: string | null;
    paid_at: string;
    period_end: string;
    recorder: { name: string } | null;
};

const props = defineProps<{
    tenant: {
        id: number;
        slug: string;
        name: string;
        status: string;
        domains: { id: number; domain: string; is_primary: boolean }[];
        subscription: {
            status: string;
            plan_id: number;
            price_cents: number;
            limits: {
                branches: number | null;
                users: number | null;
                dni_lookups?: number | null;
            };
            current_period_end: string;
            grace_ends_at: string | null;
            plan: { name: string };
            payments: Payment[];
        } | null;
        metrics: {
            users: number;
            branches: number;
            products: number;
            sales_30d: number;
            revenue_30d: number;
            dni_lookups_month: number;
        };
    };
    plans: { id: number; name: string; price_cents: number }[];
    audit: {
        action: string;
        admin: string | null;
        ip: string | null;
        created_at: string;
    }[];
}>();

const actionLabels: Record<string, string> = {
    'impersonate.start': 'Entró como el dueño (soporte)',
    'tenant.update': 'Editó la tienda',
    'tenant.suspend': 'Suspendió la tienda',
    'tenant.activate': 'Reactivó la tienda',
    'tenant.delete': 'Eliminó la tienda',
    'tenant.restore': 'Recuperó la tienda',
};
const impersonate = () =>
    router.post(`/tenants/${props.tenant.id}/impersonate`);

const base = `/tenants/${props.tenant.id}`;
const planForm = useForm({ plan_id: props.tenant.subscription?.plan_id ?? '' });
const paymentForm = useForm({
    amount: props.tenant.subscription
        ? props.tenant.subscription.price_cents / 100
        : '',
    method: 'yape',
    reference: '',
});
const domainForm = useForm({ domain: '' });

const { toggleStatus, remove } = useTenantActions();

/** Fecha en hora de Perú (YYYY-MM-DD) para el campo de fecha. */
const limaDate = (value: string) =>
    new Date(value).toLocaleDateString('en-CA', { timeZone: 'America/Lima' });
const editForm = useForm({
    name: props.tenant.name,
    valid_until: props.tenant.subscription
        ? limaDate(props.tenant.subscription.current_period_end)
        : '',
});
// Un pago también mueve la vigencia: el formulario muestra siempre la fecha actual.
watch(
    () => props.tenant.subscription?.current_period_end,
    (end) => {
        if (end) editForm.valid_until = limaDate(end);
    },
);

const input =
    'w-full rounded-lg border border-slate-300 px-3 py-2 text-sm dark:border-slate-700 dark:bg-slate-950';
const card =
    'space-y-3 rounded-xl border border-slate-200 bg-white p-4 dark:border-slate-800 dark:bg-slate-900';
</script>

<template>
    <PlatformLayout :title="tenant.name">
        <section class="grid gap-4 sm:grid-cols-3 lg:grid-cols-5">
            <div
                v-for="(value, label) in {
                    Sucursales: tenant.metrics.branches,
                    Usuarios: tenant.metrics.users,
                    Productos: tenant.metrics.products,
                    'Ventas 30 días': tenant.metrics.sales_30d,
                    'DNI este mes': tenant.metrics.dni_lookups_month,
                }"
                :key="label"
                :class="card"
            >
                <p class="text-xs text-slate-500 uppercase">{{ label }}</p>
                <p class="text-2xl font-bold tabular-nums">
                    {{ formatInteger(value) }}
                </p>
            </div>
        </section>

        <div class="grid gap-4 lg:grid-cols-2">
            <section :class="card" aria-labelledby="edit">
                <h2 id="edit" class="font-semibold">Editar tienda</h2>
                <form
                    class="space-y-3"
                    @submit.prevent="
                        editForm.put(base, { preserveScroll: true })
                    "
                >
                    <div>
                        <label
                            for="tenant-name"
                            class="mb-1 block text-sm font-medium"
                            >Nombre</label
                        >
                        <input
                            id="tenant-name"
                            v-model="editForm.name"
                            type="text"
                            required
                            maxlength="100"
                            :class="input"
                        />
                        <InputError :message="editForm.errors.name" />
                    </div>
                    <div v-if="tenant.subscription">
                        <label
                            for="tenant-until"
                            class="mb-1 block text-sm font-medium"
                            >Puede operar hasta</label
                        >
                        <input
                            id="tenant-until"
                            v-model="editForm.valid_until"
                            type="date"
                            aria-describedby="tenant-until-help"
                            :class="input"
                        />
                        <p
                            id="tenant-until-help"
                            class="mt-1 text-sm text-slate-500"
                        >
                            Amplía la prueba o la vigencia sin registrar un
                            pago.
                        </p>
                        <InputError :message="editForm.errors.valid_until" />
                    </div>
                    <button
                        type="submit"
                        :disabled="editForm.processing"
                        class="rounded-lg bg-blue-600 px-4 py-2 text-sm font-semibold text-white hover:bg-blue-700 disabled:opacity-60"
                    >
                        Guardar cambios
                    </button>
                </form>
            </section>

            <section :class="card" aria-labelledby="sub">
                <h2 id="sub" class="font-semibold">Suscripción</h2>
                <template v-if="tenant.subscription">
                    <p class="text-sm">
                        <span
                            class="rounded px-2 py-0.5 text-xs font-semibold"
                            :class="
                                subscriptionLabels[tenant.subscription.status]
                                    ?.tone
                            "
                            >{{
                                subscriptionLabels[tenant.subscription.status]
                                    ?.label
                            }}</span
                        >
                        {{ tenant.subscription.plan.name }} ·
                        {{ formatMoney(tenant.subscription.price_cents / 100) }}
                    </p>
                    <p class="text-sm text-slate-500">
                        Vigente hasta
                        {{ formatDate(tenant.subscription.current_period_end) }}
                        <span v-if="tenant.subscription.grace_ends_at">
                            · gracia hasta
                            {{
                                formatDate(tenant.subscription.grace_ends_at)
                            }}</span
                        >
                    </p>
                    <form
                        class="flex gap-2"
                        @submit.prevent="
                            planForm.put(`${base}/plan`, {
                                preserveScroll: true,
                            })
                        "
                    >
                        <select
                            v-model="planForm.plan_id"
                            aria-label="Plan"
                            :class="input"
                        >
                            <option
                                v-for="p in plans"
                                :key="p.id"
                                :value="p.id"
                            >
                                {{ p.name }} ·
                                {{ formatMoney(p.price_cents / 100) }}
                            </option>
                        </select>
                        <button
                            type="submit"
                            class="rounded-lg border border-slate-300 px-3 py-2 text-sm whitespace-nowrap dark:border-slate-700"
                        >
                            Cambiar plan
                        </button>
                    </form>
                    <InputError :message="planForm.errors.plan_id" />
                </template>
                <p v-else class="text-sm text-red-700">
                    Sin suscripción: la tienda está en solo lectura.
                </p>
            </section>

            <section :class="card" aria-labelledby="pay">
                <h2 id="pay" class="font-semibold">Registrar pago</h2>
                <form
                    class="grid gap-2 sm:grid-cols-3"
                    @submit.prevent="
                        paymentForm.post(`${base}/payments`, {
                            preserveScroll: true,
                            onSuccess: () => paymentForm.reset('reference'),
                        })
                    "
                >
                    <input
                        v-model="paymentForm.amount"
                        type="number"
                        step="0.01"
                        min="0.01"
                        aria-label="Monto (S/)"
                        :class="input"
                    />
                    <select
                        v-model="paymentForm.method"
                        aria-label="Medio de pago"
                        :class="input"
                    >
                        <option value="yape">Yape</option>
                        <option value="plin">Plin</option>
                        <option value="transfer">Transferencia</option>
                        <option value="card">Tarjeta</option>
                        <option value="cash">Efectivo</option>
                    </select>
                    <input
                        v-model="paymentForm.reference"
                        placeholder="N.° de operación"
                        aria-label="Número de operación"
                        :class="input"
                    />
                    <button
                        type="submit"
                        :disabled="
                            paymentForm.processing || !tenant.subscription
                        "
                        class="rounded-lg bg-blue-600 px-4 py-2 text-sm font-semibold text-white hover:bg-blue-700 disabled:opacity-60 sm:col-span-3"
                    >
                        Registrar pago y extender
                    </button>
                </form>
                <InputError :message="paymentForm.errors.amount" />
                <ul
                    v-if="tenant.subscription?.payments.length"
                    class="divide-y divide-slate-100 text-sm dark:divide-slate-800"
                >
                    <li
                        v-for="p in tenant.subscription.payments"
                        :key="p.id"
                        class="flex justify-between py-2"
                    >
                        <span
                            >{{ formatDate(p.paid_at) }} · {{ p.method }}
                            <span class="text-slate-500">{{
                                p.reference
                            }}</span></span
                        >
                        <span class="tabular-nums"
                            >{{ formatMoney(p.amount_cents / 100) }} →
                            {{ formatDate(p.period_end) }}</span
                        >
                    </li>
                </ul>
            </section>

            <section :class="card" aria-labelledby="dom">
                <h2 id="dom" class="font-semibold">Dominios</h2>
                <ul class="text-sm">
                    <li v-for="d in tenant.domains" :key="d.id">
                        {{ d.domain }}
                        <span v-if="d.is_primary" class="text-xs text-slate-500"
                            >(principal)</span
                        >
                    </li>
                </ul>
                <form
                    class="flex gap-2"
                    @submit.prevent="
                        domainForm.post(`${base}/domains`, {
                            preserveScroll: true,
                            onSuccess: () => domainForm.reset(),
                        })
                    "
                >
                    <input
                        v-model="domainForm.domain"
                        placeholder="bodegarosita.pe"
                        aria-label="Dominio propio"
                        :class="input"
                    />
                    <button
                        type="submit"
                        class="rounded-lg border border-slate-300 px-3 py-2 text-sm whitespace-nowrap dark:border-slate-700"
                    >
                        Agregar
                    </button>
                </form>
                <InputError :message="domainForm.errors.domain" />
            </section>

            <section :class="card" aria-labelledby="sup">
                <h2 id="sup" class="font-semibold">Soporte</h2>
                <p class="text-sm text-slate-500">
                    Abre la tienda como su dueño, en solo lectura. Queda
                    registrado.
                </p>
                <button
                    type="button"
                    class="rounded-lg border border-violet-400 px-4 py-2 text-sm font-semibold text-violet-800 hover:bg-violet-50 dark:text-violet-200 dark:hover:bg-violet-950"
                    @click="impersonate"
                >
                    Entrar como el dueño
                </button>
                <ul
                    v-if="audit.length"
                    class="divide-y divide-slate-100 text-xs dark:divide-slate-800"
                >
                    <li v-for="(a, i) in audit" :key="i" class="py-1.5">
                        {{ formatDate(a.created_at) }} ·
                        {{ actionLabels[a.action] ?? a.action }} · {{ a.admin }}
                        <span class="text-slate-400">{{ a.ip }}</span>
                    </li>
                </ul>
            </section>

            <section :class="card" aria-labelledby="st">
                <h2 id="st" class="font-semibold">Estado de la tienda</h2>
                <p class="text-sm text-slate-500">
                    Suspender la tienda bloquea su dominio por completo
                    (distinto de la solo lectura por falta de pago).
                </p>
                <button
                    type="button"
                    class="rounded-lg px-4 py-2 text-sm font-semibold"
                    :class="
                        tenant.status === 'active'
                            ? 'bg-red-600 text-white hover:bg-red-700'
                            : 'bg-emerald-600 text-white hover:bg-emerald-700'
                    "
                    @click="toggleStatus(tenant)"
                >
                    {{
                        tenant.status === 'active'
                            ? 'Suspender tienda'
                            : 'Reactivar tienda'
                    }}
                </button>
                <div
                    class="border-t border-slate-200 pt-3 dark:border-slate-800"
                >
                    <p class="mb-3 text-sm text-slate-500">
                        Eliminar la quita de la lista y de internet. Sus datos
                        se conservan y se puede recuperar desde «Eliminadas».
                    </p>
                    <button
                        type="button"
                        class="rounded-lg border border-red-400 px-4 py-2 text-sm font-semibold text-red-700 hover:bg-red-50 dark:text-red-300 dark:hover:bg-red-950"
                        @click="remove(tenant)"
                    >
                        Eliminar tienda
                    </button>
                </div>
            </section>
        </div>
    </PlatformLayout>
</template>
