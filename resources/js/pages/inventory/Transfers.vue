<script setup lang="ts">
import { router, useForm, usePage } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import StockTransferController from '@/actions/App/Http/Controllers/StockTransferController';
import InputError from '@/components/InputError.vue';
import ProductPicker from '@/components/ProductPicker.vue';
import EmptyState from '@/components/reports/EmptyState.vue';
import ReportLayout from '@/components/reports/ReportLayout.vue';
import SimplePager from '@/components/SimplePager.vue';
import type { LookupProduct } from '@/composables/useProductLookup';

type Transfer = {
    id: number;
    code: string;
    status: 'sent' | 'received' | 'cancelled';
    notes: string | null;
    sent_at: string;
    from_branch_id: number;
    to_branch_id: number;
    from_branch: { id: number; name: string } | null;
    to_branch: { id: number; name: string } | null;
    sender: { id: number; name: string; lastname: string } | null;
    items: {
        id: number;
        quantity: number;
        product: { id: number; code: string; name: string } | null;
    }[];
};

const props = defineProps<{
    transfers: {
        data: Transfer[];
        prev_page_url: string | null;
        next_page_url: string | null;
    };
    branches: { id: number; name: string }[];
    userBranchId: number | null;
    isGlobal: boolean;
    statuses: Record<string, string>;
}>();

const page = usePage();
const flash = computed(
    () => page.props.flash as { success: string | null; error: string | null },
);
const permissions = computed<string[]>(
    () => (page.props.auth.user?.permissions as string[] | undefined) ?? [],
);
const canManage = computed(() =>
    permissions.value.includes('manage inventory'),
);

// ── Nueva transferencia ──
type Line = { product: LookupProduct; quantity: number };
const lines = ref<Line[]>([]);
const pickedId = ref<number | ''>('');

const form = useForm({
    from_branch_id: props.isGlobal
        ? (props.branches[0]?.id ?? null)
        : props.userBranchId,
    to_branch_id: null as number | null,
    notes: '',
    items: [] as { product_id: number; quantity: number }[],
});

const destinations = computed(() =>
    props.branches.filter((branch) => branch.id !== form.from_branch_id),
);

const addLine = (product: LookupProduct) => {
    if (!lines.value.some((line) => line.product.id === product.id)) {
        lines.value.push({ product, quantity: 1 });
    }
    pickedId.value = '';
};

const removeLine = (productId: number) => {
    lines.value = lines.value.filter((line) => line.product.id !== productId);
};

const send = () => {
    form.items = lines.value.map((line) => ({
        product_id: line.product.id,
        quantity: Number(line.quantity),
    }));
    form.post(StockTransferController.store.url(), {
        preserveScroll: true,
        onSuccess: () => {
            lines.value = [];
            form.reset('notes', 'items');
        },
    });
};

// ── Recibir / anular ──
const canReceive = (transfer: Transfer) =>
    canManage.value &&
    transfer.status === 'sent' &&
    (props.isGlobal || transfer.to_branch_id === props.userBranchId);

const canCancel = (transfer: Transfer) =>
    canManage.value &&
    transfer.status === 'sent' &&
    (props.isGlobal || transfer.from_branch_id === props.userBranchId);

const receive = (transfer: Transfer) => {
    if (
        confirm(
            `¿Recibir la transferencia ${transfer.code}? Las unidades entran al stock de ${transfer.to_branch?.name}.`,
        )
    ) {
        router.post(
            StockTransferController.receive.url(transfer.id),
            {},
            { preserveScroll: true },
        );
    }
};

const cancel = (transfer: Transfer) => {
    if (
        confirm(
            `¿Anular la transferencia ${transfer.code}? Las unidades vuelven al stock de ${transfer.from_branch?.name}.`,
        )
    ) {
        router.post(
            StockTransferController.cancel.url(transfer.id),
            {},
            { preserveScroll: true },
        );
    }
};

const statusClass: Record<Transfer['status'], string> = {
    sent: 'bg-amber-100 text-amber-800 dark:bg-amber-900/40 dark:text-amber-300',
    received:
        'bg-green-100 text-green-800 dark:bg-green-900/40 dark:text-green-300',
    cancelled:
        'bg-slate-100 text-slate-700 dark:bg-slate-800 dark:text-slate-300',
};

const formatDate = (value: string) =>
    new Date(value).toLocaleString('es-PE', {
        day: '2-digit',
        month: 'short',
        hour: '2-digit',
        minute: '2-digit',
    });

const fieldClass =
    'rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm text-slate-900 focus:border-blue-600 focus:ring-2 focus:ring-blue-600/20 focus:outline-none dark:border-slate-700 dark:bg-slate-900 dark:text-slate-100';
</script>

<template>
    <ReportLayout
        title="Transferencias entre sucursales"
        description="La mercadería sale del stock del origen al enviarla y entra al destino cuando la recibe. Mientras tanto está en tránsito."
        :href="StockTransferController.index.url()"
    >
        <div class="space-y-6 p-4">
            <p
                v-if="flash.success"
                role="status"
                class="rounded-lg bg-green-50 px-4 py-3 text-sm text-green-800 dark:bg-green-900/30 dark:text-green-300"
            >
                {{ flash.success }}
            </p>

            <form
                v-if="canManage"
                class="space-y-4 rounded-xl border border-slate-200 p-4 dark:border-slate-800"
                @submit.prevent="send"
            >
                <h2
                    class="text-base font-semibold text-slate-900 dark:text-slate-100"
                >
                    Nueva transferencia
                </h2>

                <div class="grid gap-3 sm:grid-cols-2">
                    <label
                        v-if="isGlobal"
                        class="grid gap-1 text-sm text-slate-600 dark:text-slate-300"
                    >
                        Desde
                        <select
                            v-model="form.from_branch_id"
                            :class="fieldClass"
                        >
                            <option
                                v-for="branch in branches"
                                :key="branch.id"
                                :value="branch.id"
                            >
                                {{ branch.name }}
                            </option>
                        </select>
                        <InputError :message="form.errors.from_branch_id" />
                    </label>
                    <label
                        class="grid gap-1 text-sm text-slate-600 dark:text-slate-300"
                    >
                        Hacia
                        <select
                            v-model="form.to_branch_id"
                            required
                            :class="fieldClass"
                        >
                            <option :value="null" disabled>
                                Elige la sucursal de destino
                            </option>
                            <option
                                v-for="branch in destinations"
                                :key="branch.id"
                                :value="branch.id"
                            >
                                {{ branch.name }}
                            </option>
                        </select>
                        <InputError :message="form.errors.to_branch_id" />
                    </label>
                </div>

                <div
                    class="grid gap-1 text-sm text-slate-600 dark:text-slate-300"
                >
                    Agregar producto
                    <ProductPicker v-model="pickedId" @pick="addLine" />
                </div>

                <table v-if="lines.length > 0" class="w-full text-sm">
                    <thead class="text-left text-slate-500">
                        <tr>
                            <th class="py-2">Producto</th>
                            <th class="py-2">Stock</th>
                            <th class="py-2">Cantidad</th>
                            <th class="py-2">
                                <span class="sr-only">Quitar</span>
                            </th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr
                            v-for="line in lines"
                            :key="line.product.id"
                            class="border-t border-slate-100 dark:border-slate-800"
                        >
                            <td class="py-2">
                                {{ line.product.name }}
                                <span class="block text-xs text-slate-500">{{
                                    line.product.code
                                }}</span>
                            </td>
                            <td class="py-2 tabular-nums">
                                {{ line.product.stock }}
                            </td>
                            <td class="py-2">
                                <input
                                    v-model.number="line.quantity"
                                    type="number"
                                    min="1"
                                    :aria-label="`Cantidad de ${line.product.name}`"
                                    :class="[fieldClass, 'w-24']"
                                />
                            </td>
                            <td class="py-2 text-right">
                                <button
                                    type="button"
                                    class="text-sm text-red-600 hover:underline"
                                    @click="removeLine(line.product.id)"
                                >
                                    Quitar
                                </button>
                            </td>
                        </tr>
                    </tbody>
                </table>
                <InputError :message="form.errors.items" />

                <label
                    class="grid gap-1 text-sm text-slate-600 dark:text-slate-300"
                >
                    Nota (opcional)
                    <input
                        v-model="form.notes"
                        type="text"
                        maxlength="500"
                        placeholder="Ej.: reposición para el fin de semana"
                        :class="fieldClass"
                    />
                </label>

                <button
                    type="submit"
                    :disabled="form.processing || lines.length === 0"
                    class="rounded-lg bg-blue-600 px-4 py-2 text-sm font-semibold text-white hover:bg-blue-700 disabled:opacity-50"
                >
                    Enviar transferencia
                </button>
            </form>

            <EmptyState
                v-if="transfers.data.length === 0"
                message="Todavía no hay transferencias."
            />
            <table v-else class="w-full text-sm">
                <thead class="text-left text-slate-500">
                    <tr>
                        <th class="px-2 py-2">Código</th>
                        <th class="px-2 py-2">Ruta</th>
                        <th class="px-2 py-2">Productos</th>
                        <th class="px-2 py-2">Estado</th>
                        <th class="px-2 py-2">
                            <span class="sr-only">Acciones</span>
                        </th>
                    </tr>
                </thead>
                <tbody>
                    <tr
                        v-for="transfer in transfers.data"
                        :key="transfer.id"
                        class="border-t border-slate-100 align-top dark:border-slate-800"
                    >
                        <td class="px-2 py-3">
                            <span class="font-mono text-xs">{{
                                transfer.code
                            }}</span>
                            <span class="block text-xs text-slate-500">{{
                                formatDate(transfer.sent_at)
                            }}</span>
                        </td>
                        <td class="px-2 py-3">
                            {{ transfer.from_branch?.name }} →
                            {{ transfer.to_branch?.name }}
                        </td>
                        <td class="px-2 py-3">
                            <ul>
                                <li
                                    v-for="item in transfer.items"
                                    :key="item.id"
                                >
                                    {{ item.quantity }} ×
                                    {{ item.product?.name }}
                                </li>
                            </ul>
                        </td>
                        <td class="px-2 py-3">
                            <span
                                class="rounded-full px-2.5 py-0.5 text-xs font-semibold"
                                :class="statusClass[transfer.status]"
                            >
                                {{ statuses[transfer.status] }}
                            </span>
                        </td>
                        <td
                            class="space-x-2 px-2 py-3 text-right whitespace-nowrap"
                        >
                            <button
                                v-if="canReceive(transfer)"
                                type="button"
                                class="rounded-lg bg-green-600 px-3 py-1.5 text-xs font-semibold text-white hover:bg-green-700"
                                @click="receive(transfer)"
                            >
                                Recibir
                            </button>
                            <button
                                v-if="canCancel(transfer)"
                                type="button"
                                class="rounded-lg border border-slate-300 px-3 py-1.5 text-xs font-semibold text-slate-700 hover:bg-slate-50 dark:border-slate-700 dark:text-slate-300"
                                @click="cancel(transfer)"
                            >
                                Anular
                            </button>
                        </td>
                    </tr>
                </tbody>
            </table>

            <SimplePager
                :prev-url="transfers.prev_page_url"
                :next-url="transfers.next_page_url"
            />
        </div>
    </ReportLayout>
</template>
