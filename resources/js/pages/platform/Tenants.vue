<script setup lang="ts">
import { Link, useForm } from '@inertiajs/vue3';
import { ref } from 'vue';
import InputError from '@/components/InputError.vue';
import PlatformLayout from '@/layouts/platform/PlatformLayout.vue';
import { formatInteger, formatMoney } from '@/lib/format';
import { formatDate, subscriptionLabels } from './subscription';
import { useTenantActions } from './tenantActions';

type TenantRow = {
    id: number;
    slug: string;
    name: string;
    status: string;
    domain: string | null;
    subscription: {
        status: string;
        current_period_end: string;
        grace_ends_at: string | null;
        plan: string | null;
    } | null;
    metrics: {
        users: number;
        branches: number;
        products: number;
        sales_30d: number;
        revenue_30d: number;
    };
};

defineProps<{
    tenants: {
        data: TenantRow[];
        links: { url: string | null; label: string; active: boolean }[];
    };
    showDeleted: boolean;
    deletedCount: number;
    plans: { id: number; code: string; name: string; price_cents: number }[];
}>();

const { toggleStatus, remove, restore } = useTenantActions();

const showCreate = ref(false);
const form = useForm({
    name: '',
    slug: '',
    plan_id: '',
    owner_name: '',
    owner_email: '',
    owner_password: '',
});
const createTenant = () =>
    form.post('/tenants', { onSuccess: () => form.reset() });

const rowButton =
    'rounded-lg border border-slate-300 px-3 py-2 text-sm font-medium whitespace-nowrap hover:bg-slate-100 dark:border-slate-700 dark:hover:bg-slate-800';
const input =
    'w-full rounded-lg border border-slate-300 px-3 py-2 text-sm dark:border-slate-700 dark:bg-slate-950';
</script>

<template>
    <PlatformLayout title="Minimarkets">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <nav aria-label="Filtro de minimarkets" class="flex gap-2 text-sm">
                <Link
                    href="/"
                    class="rounded-lg px-3 py-2 font-medium"
                    :class="
                        showDeleted
                            ? 'text-slate-500 hover:underline'
                            : 'bg-slate-200 dark:bg-slate-800'
                    "
                    :aria-current="showDeleted ? undefined : 'page'"
                    >Minimarkets</Link
                >
                <Link
                    href="/?deleted=1"
                    class="rounded-lg px-3 py-2 font-medium"
                    :class="
                        showDeleted
                            ? 'bg-slate-200 dark:bg-slate-800'
                            : 'text-slate-500 hover:underline'
                    "
                    :aria-current="showDeleted ? 'page' : undefined"
                    >Eliminadas ({{ deletedCount }})</Link
                >
            </nav>
            <button
                type="button"
                class="rounded-lg bg-blue-600 px-4 py-2 text-sm font-semibold text-white hover:bg-blue-700"
                @click="showCreate = !showCreate"
            >
                {{ showCreate ? 'Cancelar' : 'Nuevo minimarket' }}
            </button>
        </div>

        <form
            v-if="showCreate"
            class="grid gap-3 rounded-xl border border-slate-200 bg-white p-4 sm:grid-cols-2 dark:border-slate-800 dark:bg-slate-900"
            @submit.prevent="createTenant"
        >
            <label class="space-y-1 text-sm"
                ><span class="font-medium">Nombre comercial</span
                ><input
                    v-model="form.name"
                    required
                    :class="input" /><InputError :message="form.errors.name"
            /></label>
            <label class="space-y-1 text-sm"
                ><span class="font-medium">Subdominio</span
                ><input
                    v-model="form.slug"
                    required
                    placeholder="bodega-rosita"
                    :class="input" /><InputError :message="form.errors.slug"
            /></label>
            <label class="space-y-1 text-sm"
                ><span class="font-medium">Plan (inicia en prueba)</span>
                <select v-model="form.plan_id" required :class="input">
                    <option value="" disabled>Elige un plan</option>
                    <option v-for="p in plans" :key="p.id" :value="p.id">
                        {{ p.name }} · {{ formatMoney(p.price_cents / 100) }}
                    </option>
                </select>
                <InputError :message="form.errors.plan_id" />
            </label>
            <label class="space-y-1 text-sm"
                ><span class="font-medium">Nombre del dueño</span
                ><input
                    v-model="form.owner_name"
                    required
                    :class="input" /><InputError
                    :message="form.errors.owner_name"
            /></label>
            <label class="space-y-1 text-sm"
                ><span class="font-medium">Correo del dueño</span
                ><input
                    v-model="form.owner_email"
                    type="email"
                    required
                    :class="input" /><InputError
                    :message="form.errors.owner_email"
            /></label>
            <label class="space-y-1 text-sm"
                ><span class="font-medium">Contraseña inicial</span
                ><input
                    v-model="form.owner_password"
                    type="password"
                    required
                    autocomplete="new-password"
                    :class="input" /><InputError
                    :message="form.errors.owner_password"
            /></label>
            <div class="sm:col-span-2">
                <button
                    type="submit"
                    :disabled="form.processing"
                    class="rounded-lg bg-blue-600 px-4 py-2 text-sm font-semibold text-white hover:bg-blue-700 disabled:opacity-60"
                >
                    Crear minimarket
                </button>
            </div>
        </form>

        <section
            class="overflow-x-auto rounded-xl border border-slate-200 bg-white dark:border-slate-800 dark:bg-slate-900"
        >
            <p
                v-if="tenants.data.length === 0"
                class="px-6 py-12 text-center text-sm text-slate-500"
            >
                {{
                    showDeleted
                        ? 'No hay tiendas eliminadas.'
                        : 'Aún no hay minimarkets.'
                }}
            </p>
            <table v-else class="w-full text-sm">
                <thead
                    class="bg-slate-50 text-left text-xs text-slate-500 uppercase dark:bg-slate-950"
                >
                    <tr>
                        <th scope="col" class="px-4 py-3">Minimarket</th>
                        <th scope="col" class="px-4 py-3">Plan</th>
                        <th scope="col" class="px-4 py-3">Suscripción</th>
                        <th scope="col" class="px-4 py-3 text-right">
                            Sucursales
                        </th>
                        <th scope="col" class="px-4 py-3 text-right">
                            Usuarios
                        </th>
                        <th scope="col" class="px-4 py-3 text-right">
                            Productos
                        </th>
                        <th scope="col" class="px-4 py-3 text-right">
                            Ventas 30 días
                        </th>
                        <th scope="col" class="px-4 py-3 text-right">
                            Acciones
                        </th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
                    <tr v-for="t in tenants.data" :key="t.id">
                        <td class="px-4 py-3">
                            <span v-if="showDeleted" class="font-semibold">{{
                                t.name
                            }}</span>
                            <Link
                                v-else
                                :href="`/tenants/${t.id}`"
                                class="font-semibold text-blue-700 hover:underline dark:text-sky-300"
                                >{{ t.name }}</Link
                            >
                            <span
                                v-if="t.status === 'suspended'"
                                class="ml-2 rounded bg-red-100 px-1.5 py-0.5 text-xs text-red-800"
                                >Suspendida</span
                            >
                            <span class="block text-xs text-slate-500">{{
                                t.domain
                            }}</span>
                        </td>
                        <td class="px-4 py-3">
                            {{ t.subscription?.plan ?? '—' }}
                        </td>
                        <td class="px-4 py-3">
                            <span
                                v-if="t.subscription"
                                class="rounded px-2 py-0.5 text-xs font-semibold"
                                :class="
                                    subscriptionLabels[t.subscription.status]
                                        ?.tone
                                "
                            >
                                {{
                                    subscriptionLabels[t.subscription.status]
                                        ?.label ?? t.subscription.status
                                }}
                            </span>
                            <span class="block text-xs text-slate-500"
                                >hasta
                                {{
                                    formatDate(
                                        t.subscription?.current_period_end,
                                    )
                                }}</span
                            >
                        </td>
                        <td class="px-4 py-3 text-right tabular-nums">
                            {{ formatInteger(t.metrics.branches) }}
                        </td>
                        <td class="px-4 py-3 text-right tabular-nums">
                            {{ formatInteger(t.metrics.users) }}
                        </td>
                        <td class="px-4 py-3 text-right tabular-nums">
                            {{ formatInteger(t.metrics.products) }}
                        </td>
                        <td class="px-4 py-3 text-right tabular-nums">
                            {{ formatMoney(t.metrics.revenue_30d) }}
                            <span class="block text-xs text-slate-500"
                                >{{
                                    formatInteger(t.metrics.sales_30d)
                                }}
                                ventas</span
                            >
                        </td>
                        <td class="px-4 py-3">
                            <div class="flex justify-end gap-2">
                                <button
                                    v-if="showDeleted"
                                    type="button"
                                    :class="rowButton"
                                    @click="restore(t)"
                                >
                                    Recuperar
                                </button>
                                <template v-else>
                                    <Link
                                        :href="`/tenants/${t.id}`"
                                        :class="rowButton"
                                        :aria-label="`Editar ${t.name}`"
                                        >Editar</Link
                                    >
                                    <button
                                        type="button"
                                        :class="rowButton"
                                        :aria-label="`${t.status === 'active' ? 'Suspender' : 'Reactivar'} ${t.name}`"
                                        @click="toggleStatus(t)"
                                    >
                                        {{
                                            t.status === 'active'
                                                ? 'Suspender'
                                                : 'Reactivar'
                                        }}
                                    </button>
                                    <button
                                        type="button"
                                        :class="[
                                            rowButton,
                                            'text-red-700 dark:text-red-300',
                                        ]"
                                        :aria-label="`Eliminar ${t.name}`"
                                        @click="remove(t)"
                                    >
                                        Eliminar
                                    </button>
                                </template>
                            </div>
                        </td>
                    </tr>
                </tbody>
            </table>
        </section>
    </PlatformLayout>
</template>
