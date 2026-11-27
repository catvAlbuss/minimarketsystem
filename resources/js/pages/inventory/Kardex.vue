<script setup lang="ts">
import { Head, router } from '@inertiajs/vue3';
import {
    ArrowDownRight,
    ArrowUpRight,
    History,
    SearchX,
    X,
} from 'lucide-vue-next';
import { computed, ref, watch } from 'vue';
import InventoryController from '@/actions/App/Http/Controllers/InventoryController';
import BusyBar from '@/components/catalog/BusyBar.vue';
import EmptyBlock from '@/components/catalog/EmptyBlock.vue';
import { fieldClass, touchButton } from '@/components/catalog/fields';
import LoadFailed from '@/components/catalog/LoadFailed.vue';
import SearchField from '@/components/catalog/SearchField.vue';
import { useVisitLoading } from '@/components/catalog/useVisitLoading';
import BranchChip from '@/components/hyper/BranchChip.vue';
import RoutePlate from '@/components/hyper/RoutePlate.vue';
import SimplePager from '@/components/SimplePager.vue';
import { Button } from '@/components/ui/button';
import AppLayout from '@/layouts/AppLayout.vue';
import { formatInteger } from '@/lib/format';
import { routeInk } from '@/lib/routeColors';
import { type BreadcrumbItem } from '@/types';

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

// simplePaginate: anterior/siguiente sin contar todo el kardex.
type Paginated<T> = {
    data: T[];
    prev_page_url: string | null;
    next_page_url: string | null;
    from?: number | null;
    to?: number | null;
};

const props = defineProps<{
    movements: Paginated<Movement>;
    types: Record<string, string>;
    branches: { id: number; name: string }[];
    filters: { search?: string; type?: string; branch_id?: number };
}>();

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Kardex', href: InventoryController.kardex.url() },
];

const { loading, failed, retry } = useVisitLoading();

const search = ref(props.filters.search ?? '');
const type = ref(props.filters.type ?? '');
// La consulta llega como texto ("2"): se pasa a número para que el select la reconozca.
const branchId = ref<number | ''>(
    props.filters.branch_id ? Number(props.filters.branch_id) : '',
);
const hasFilters = computed(
    () => search.value !== '' || type.value !== '' || branchId.value !== '',
);

const applyFilters = () => {
    router.get(
        InventoryController.kardex.url(),
        {
            search: search.value || undefined,
            type: type.value || undefined,
            branch_id: branchId.value || undefined,
        },
        { preserveState: true, preserveScroll: true, replace: true },
    );
};

let searchTimer: ReturnType<typeof setTimeout> | undefined;
watch(search, () => {
    clearTimeout(searchTimer);
    searchTimer = setTimeout(applyFilters, 300);
});
watch([type, branchId], applyFilters);

const clearFilters = () => {
    search.value = '';
    type.value = '';
    branchId.value = '';
};

const branchIds = computed(() => props.branches.map((b) => b.id));
const inkOf = (id: number) => routeInk(id, branchIds.value);

const formatDate = (value: string) =>
    new Date(value).toLocaleString('es-PE', {
        day: '2-digit',
        month: 'short',
        year: 'numeric',
        hour: '2-digit',
        minute: '2-digit',
    });

const userName = (m: Movement) =>
    m.user ? `${m.user.name} ${m.user.lastname ?? ''}`.trim() : 'Sistema';
</script>

<template>
    <Head title="Kardex" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <div class="space-y-5">
            <RoutePlate
                as="h1"
                title="Kardex"
                subtitle="Cada entrada y salida de stock, con su motivo y el saldo que quedó."
            />

            <form
                class="grid gap-3 sm:grid-cols-2 lg:grid-cols-[minmax(0,2fr)_repeat(2,minmax(0,1fr))]"
                role="search"
                @submit.prevent="applyFilters"
            >
                <div class="sm:col-span-2 lg:col-span-1">
                    <SearchField
                        v-model="search"
                        label="Buscar producto por nombre o código"
                        :loading="loading && search !== ''"
                    />
                </div>
                <select
                    v-model="type"
                    aria-label="Tipo de movimiento"
                    :class="fieldClass"
                >
                    <option value="">Todos los movimientos</option>
                    <option
                        v-for="(label, key) in types"
                        :key="key"
                        :value="key"
                    >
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
            </form>

            <LoadFailed v-if="failed" @retry="retry" />

            <section
                aria-label="Movimientos de stock"
                class="overflow-hidden rounded-lg border bg-card"
                :aria-busy="loading"
            >
                <BusyBar :active="loading" />

                <EmptyBlock
                    v-if="movements.data.length === 0 && hasFilters"
                    :icon="SearchX"
                    title="Sin movimientos con estos filtros"
                    text="Prueba con otro producto, otro tipo o todas las sucursales."
                >
                    <Button
                        type="button"
                        variant="outline"
                        :class="touchButton"
                        @click="clearFilters"
                    >
                        <X aria-hidden="true" /> Quitar filtros
                    </Button>
                </EmptyBlock>
                <EmptyBlock
                    v-else-if="movements.data.length === 0"
                    :icon="History"
                    title="Aún no hay movimientos"
                    text="Las ventas, compras recibidas, ajustes y transferencias aparecerán aquí."
                />

                <template v-else>
                    <table
                        class="hidden w-full text-sm transition-opacity md:table"
                        :class="loading ? 'opacity-60' : ''"
                    >
                        <thead
                            class="border-b bg-muted/60 text-left text-xs font-semibold text-muted-foreground"
                        >
                            <tr>
                                <th scope="col" class="px-4 py-3">Fecha</th>
                                <th scope="col" class="px-4 py-3">Producto</th>
                                <th scope="col" class="px-4 py-3">
                                    Movimiento
                                </th>
                                <th scope="col" class="px-4 py-3 text-right">
                                    Cantidad
                                </th>
                                <th scope="col" class="px-4 py-3 text-right">
                                    Saldo
                                </th>
                                <th
                                    v-if="branches.length > 1"
                                    scope="col"
                                    class="px-4 py-3"
                                >
                                    Sucursal
                                </th>
                                <th
                                    scope="col"
                                    class="hidden px-4 py-3 lg:table-cell"
                                >
                                    Usuario
                                </th>
                            </tr>
                        </thead>
                        <tbody class="divide-y">
                            <tr
                                v-for="m in movements.data"
                                :key="m.id"
                                class="transition-colors hover:bg-accent/50"
                            >
                                <td
                                    class="px-4 py-2.5 whitespace-nowrap text-muted-foreground tabular-nums"
                                >
                                    {{ formatDate(m.created_at) }}
                                </td>
                                <td class="px-4 py-2.5">
                                    <p class="font-medium">
                                        {{ m.product?.name ?? '—' }}
                                    </p>
                                    <p
                                        class="text-xs text-muted-foreground tabular-nums"
                                    >
                                        {{ m.product?.code }}
                                    </p>
                                </td>
                                <td class="px-4 py-2.5">
                                    {{ types[m.type] ?? m.type }}
                                    <span
                                        v-if="m.reason"
                                        class="block text-xs text-muted-foreground"
                                        >{{ m.reason }}</span
                                    >
                                </td>
                                <td class="px-4 py-2.5 text-right">
                                    <span
                                        class="inline-flex items-center gap-1 font-semibold tabular-nums"
                                        :class="
                                            m.quantity > 0
                                                ? 'text-success'
                                                : 'text-destructive'
                                        "
                                    >
                                        <ArrowUpRight
                                            v-if="m.quantity > 0"
                                            aria-hidden="true"
                                            class="size-4"
                                        />
                                        <ArrowDownRight
                                            v-else
                                            aria-hidden="true"
                                            class="size-4"
                                        />
                                        <span class="sr-only">{{
                                            m.quantity > 0
                                                ? 'Entrada'
                                                : 'Salida'
                                        }}</span>
                                        {{ m.quantity > 0 ? '+' : ''
                                        }}{{ formatInteger(m.quantity) }}
                                    </span>
                                </td>
                                <td
                                    class="px-4 py-2.5 text-right font-semibold tabular-nums"
                                >
                                    {{ formatInteger(m.balance_after) }}
                                </td>
                                <td
                                    v-if="branches.length > 1"
                                    class="px-4 py-2.5"
                                >
                                    <BranchChip
                                        v-if="m.branch"
                                        :name="m.branch.name"
                                        :ink="inkOf(m.branch.id)"
                                    />
                                </td>
                                <td
                                    class="hidden px-4 py-2.5 text-muted-foreground lg:table-cell"
                                >
                                    {{ userName(m) }}
                                </td>
                            </tr>
                        </tbody>
                    </table>

                    <ul
                        class="divide-y transition-opacity md:hidden"
                        :class="loading ? 'opacity-60' : ''"
                    >
                        <li
                            v-for="m in movements.data"
                            :key="m.id"
                            class="flex items-start gap-3 px-4 py-3"
                        >
                            <div class="min-w-0 flex-1">
                                <p class="truncate font-semibold">
                                    {{ m.product?.name ?? '—' }}
                                </p>
                                <p class="text-sm text-muted-foreground">
                                    {{ types[m.type] ?? m.type }} ·
                                    {{ formatDate(m.created_at) }}
                                </p>
                                <BranchChip
                                    v-if="m.branch && branches.length > 1"
                                    class="mt-1"
                                    :name="m.branch.name"
                                    :ink="inkOf(m.branch.id)"
                                />
                            </div>
                            <div class="text-right tabular-nums">
                                <p
                                    class="font-bold"
                                    :class="
                                        m.quantity > 0
                                            ? 'text-success'
                                            : 'text-destructive'
                                    "
                                >
                                    <span class="sr-only">{{
                                        m.quantity > 0 ? 'Entrada' : 'Salida'
                                    }}</span>
                                    {{ m.quantity > 0 ? '+' : ''
                                    }}{{ formatInteger(m.quantity) }}
                                </p>
                                <p class="text-xs text-muted-foreground">
                                    Saldo {{ formatInteger(m.balance_after) }}
                                </p>
                            </div>
                        </li>
                    </ul>
                </template>

                <SimplePager
                    class="border-t"
                    :prev-url="movements.prev_page_url"
                    :next-url="movements.next_page_url"
                    :from="movements.from"
                    :to="movements.to"
                    noun="movimientos"
                />
            </section>
        </div>
    </AppLayout>
</template>
