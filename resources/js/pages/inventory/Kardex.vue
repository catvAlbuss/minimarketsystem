<script setup lang="ts">
import { Link, router } from '@inertiajs/vue3';
import { ref } from 'vue';
import EmptyState from '@/components/reports/EmptyState.vue';
import ReportLayout from '@/components/reports/ReportLayout.vue';

type Movement = {
    id: number;
    type: string;
    quantity: number;
    balance_after: number;
    reason: string | null;
    created_at: string;
    product: { id: number; name: string; code: string } | null;
    branch: { id: number; name: string } | null;
    user: { id: number; name: string; lastname: string } | null;
};

type Paginated<T> = {
    data: T[];
    links: { url: string | null; label: string; active: boolean }[];
    total: number;
};

const props = defineProps<{
    movements: Paginated<Movement>;
    types: Record<string, string>;
    branches: { id: number; name: string }[];
    filters: { search?: string; type?: string; branch_id?: number };
}>();

const search = ref(props.filters.search ?? '');
const type = ref(props.filters.type ?? '');
const branchId = ref(props.filters.branch_id ?? '');

const applyFilters = () => {
    router.get(
        '/inventory/kardex',
        {
            search: search.value || undefined,
            type: type.value || undefined,
            branch_id: branchId.value || undefined,
        },
        { preserveState: true, replace: true },
    );
};

const formatDate = (value: string) =>
    new Date(value).toLocaleString('es-PE', {
        day: '2-digit',
        month: 'short',
        year: 'numeric',
        hour: '2-digit',
        minute: '2-digit',
    });

const fieldClass =
    'rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm text-slate-900 focus:border-blue-600 focus:ring-2 focus:ring-blue-600/20 focus:outline-none dark:border-slate-700 dark:bg-slate-900 dark:text-slate-100';
</script>

<template>
    <ReportLayout
        title="Kardex"
        description="Cada entrada y salida de stock, con su motivo, su documento y el saldo resultante."
        href="/inventory/kardex"
    >
        <form
            class="flex flex-wrap items-end gap-2 border-b border-slate-200 p-4 dark:border-slate-800"
            @submit.prevent="applyFilters"
        >
            <input
                v-model="search"
                type="search"
                placeholder="Producto o código"
                aria-label="Buscar producto"
                :class="fieldClass"
            />
            <select
                v-model="type"
                aria-label="Tipo de movimiento"
                :class="fieldClass"
            >
                <option value="">Todos los movimientos</option>
                <option v-for="(label, key) in types" :key="key" :value="key">
                    {{ label }}
                </option>
            </select>
            <select
                v-if="branches.length > 1"
                v-model="branchId"
                aria-label="Sucursal"
                :class="fieldClass"
            >
                <option value="">Todas las sucursales</option>
                <option v-for="b in branches" :key="b.id" :value="b.id">
                    {{ b.name }}
                </option>
            </select>
            <button
                type="submit"
                class="rounded-lg bg-blue-600 px-4 py-2 text-sm font-semibold text-white hover:bg-blue-700"
            >
                Filtrar
            </button>
        </form>

        <EmptyState
            v-if="movements.data.length === 0"
            message="No hay movimientos con estos filtros."
        />
        <div v-else class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead
                    class="bg-slate-50 text-left text-xs text-slate-500 uppercase dark:bg-slate-900 dark:text-slate-400"
                >
                    <tr>
                        <th scope="col" class="px-4 py-3 font-semibold">
                            Fecha
                        </th>
                        <th scope="col" class="px-4 py-3 font-semibold">
                            Producto
                        </th>
                        <th scope="col" class="px-4 py-3 font-semibold">
                            Movimiento
                        </th>
                        <th
                            scope="col"
                            class="px-4 py-3 text-right font-semibold"
                        >
                            Cantidad
                        </th>
                        <th
                            scope="col"
                            class="px-4 py-3 text-right font-semibold"
                        >
                            Saldo
                        </th>
                        <th scope="col" class="px-4 py-3 font-semibold">
                            Sucursal
                        </th>
                        <th scope="col" class="px-4 py-3 font-semibold">
                            Usuario
                        </th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
                    <tr v-for="m in movements.data" :key="m.id">
                        <td
                            class="px-4 py-3 whitespace-nowrap text-slate-500 tabular-nums"
                        >
                            {{ formatDate(m.created_at) }}
                        </td>
                        <td class="px-4 py-3">
                            <span class="font-medium">{{
                                m.product?.name ?? '—'
                            }}</span>
                            <span class="ml-1 text-xs text-slate-500">{{
                                m.product?.code
                            }}</span>
                        </td>
                        <td class="px-4 py-3">
                            {{ types[m.type] ?? m.type }}
                            <span
                                v-if="m.reason"
                                class="block text-xs text-slate-500"
                                >{{ m.reason }}</span
                            >
                        </td>
                        <td
                            class="px-4 py-3 text-right font-semibold tabular-nums"
                            :class="
                                m.quantity > 0
                                    ? 'text-emerald-700 dark:text-emerald-400'
                                    : 'text-red-700 dark:text-red-400'
                            "
                        >
                            {{ m.quantity > 0 ? '+' : '' }}{{ m.quantity }}
                        </td>
                        <td class="px-4 py-3 text-right tabular-nums">
                            {{ m.balance_after }}
                        </td>
                        <td class="px-4 py-3 text-slate-500">
                            {{ m.branch?.name ?? '—' }}
                        </td>
                        <td class="px-4 py-3 text-slate-500">
                            {{
                                m.user
                                    ? `${m.user.name} ${m.user.lastname ?? ''}`
                                    : 'Sistema'
                            }}
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>

        <nav
            v-if="movements.links.length > 3"
            aria-label="Paginación"
            class="flex flex-wrap gap-1 border-t border-slate-200 p-4 dark:border-slate-800"
        >
            <Link
                v-for="(link, i) in movements.links"
                :key="i"
                :href="link.url ?? '#'"
                preserve-scroll
                class="rounded-md border px-3 py-1 text-sm"
                :class="
                    link.active
                        ? 'border-blue-600 bg-blue-600 text-white'
                        : 'border-slate-300 text-slate-700 dark:border-slate-700 dark:text-slate-300'
                "
            >
                <span v-html="link.label" />
            </Link>
        </nav>
    </ReportLayout>
</template>
