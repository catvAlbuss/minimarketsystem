<script setup lang="ts">
import { useForm, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';
import CashSessionController from '@/actions/App/Http/Controllers/CashSessionController';
import InputError from '@/components/InputError.vue';
import ReportLayout from '@/components/reports/ReportLayout.vue';
import { formatMoney } from '@/lib/format';

type Totals = Record<string, { count: number; total: number }>;

type Current = {
    id: number;
    branch: string | null;
    opened_at: string;
    opening_amount: number;
    totals: Totals;
    expected_cash: number;
};

type HistoryRow = {
    id: number;
    opening_amount: string;
    opened_at: string;
    closed_at: string | null;
    expected_cash: string | null;
    counted_cash: string | null;
    difference: string | null;
    user: { id: number; name: string; lastname: string } | null;
    branch: { id: number; name: string } | null;
};

const props = defineProps<{
    current: Current | null;
    history: HistoryRow[];
    branches: { id: number; name: string }[];
    paymentMethods: Record<string, string>;
    canCloseOthers: boolean;
}>();

const page = usePage();
const flash = computed(
    () => page.props.flash as { success: string | null; error: string | null },
);

const openForm = useForm({
    opening_amount: 0,
    branch_id: props.branches[0]?.id ?? null,
});
const closeForm = useForm({ counted_cash: '' as number | '', notes: '' });

const openCash = () =>
    openForm.post(CashSessionController.open.url(), { preserveScroll: true });

const closeSession = (id: number) => {
    if (
        confirm(
            '¿Cerrar la caja? Se guarda el arqueo y ya no se podrá modificar.',
        )
    ) {
        closeForm.post(CashSessionController.close.url(id), {
            preserveScroll: true,
            onSuccess: () => closeForm.reset(),
        });
    }
};

const differencePreview = computed(() =>
    props.current && closeForm.counted_cash !== ''
        ? Number(closeForm.counted_cash) - props.current.expected_cash
        : null,
);

const formatDate = (value: string | null) =>
    value
        ? new Date(value).toLocaleString('es-PE', {
              day: '2-digit',
              month: 'short',
              hour: '2-digit',
              minute: '2-digit',
          })
        : '—';

const differenceClass = (value: number | null) =>
    value === null || value === 0
        ? 'text-slate-700 dark:text-slate-300'
        : value > 0
          ? 'text-amber-700 dark:text-amber-400'
          : 'text-red-700 dark:text-red-400';

const fieldClass =
    'rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm text-slate-900 focus:border-blue-600 focus:ring-2 focus:ring-blue-600/20 focus:outline-none dark:border-slate-700 dark:bg-slate-900 dark:text-slate-100';
</script>

<template>
    <ReportLayout
        title="Caja"
        description="Abre tu caja con el fondo inicial; al cerrar, cuenta el efectivo y el sistema calcula el arqueo."
        :href="CashSessionController.index.url()"
    >
        <div class="space-y-6 p-4">
            <p
                v-if="flash.success"
                role="status"
                class="rounded-lg bg-green-50 px-4 py-3 text-sm text-green-800 dark:bg-green-900/30 dark:text-green-300"
            >
                {{ flash.success }}
            </p>

            <!-- Sin caja abierta -->
            <form
                v-if="!current"
                class="flex flex-wrap items-end gap-3 rounded-xl border border-slate-200 p-4 dark:border-slate-800"
                @submit.prevent="openCash"
            >
                <label
                    v-if="branches.length > 1"
                    class="grid gap-1 text-sm text-slate-600 dark:text-slate-300"
                >
                    Sucursal
                    <select v-model="openForm.branch_id" :class="fieldClass">
                        <option
                            v-for="branch in branches"
                            :key="branch.id"
                            :value="branch.id"
                        >
                            {{ branch.name }}
                        </option>
                    </select>
                </label>
                <label
                    class="grid gap-1 text-sm text-slate-600 dark:text-slate-300"
                >
                    Fondo inicial (S/)
                    <input
                        v-model.number="openForm.opening_amount"
                        type="number"
                        min="0"
                        step="0.10"
                        required
                        :class="fieldClass"
                    />
                </label>
                <button
                    type="submit"
                    :disabled="openForm.processing"
                    class="rounded-lg bg-blue-600 px-4 py-2 text-sm font-semibold text-white hover:bg-blue-700 disabled:opacity-50"
                >
                    Abrir caja
                </button>
                <InputError
                    class="w-full"
                    :message="
                        openForm.errors.opening_amount ??
                        openForm.errors.branch_id
                    "
                />
            </form>

            <!-- Caja abierta -->
            <section
                v-else
                class="space-y-4 rounded-xl border border-slate-200 p-4 dark:border-slate-800"
            >
                <header>
                    <h2
                        class="text-base font-semibold text-slate-900 dark:text-slate-100"
                    >
                        Caja abierta · {{ current.branch }}
                    </h2>
                    <p class="text-sm text-slate-500">
                        Desde {{ formatDate(current.opened_at) }} · fondo
                        inicial {{ formatMoney(current.opening_amount) }}
                    </p>
                </header>

                <dl class="grid gap-3 sm:grid-cols-4">
                    <div
                        v-for="(label, method) in paymentMethods"
                        :key="method"
                        class="rounded-lg bg-slate-50 p-3 dark:bg-slate-900"
                    >
                        <dt class="text-xs text-slate-500 uppercase">
                            {{ label }}
                        </dt>
                        <dd
                            class="text-lg font-semibold text-slate-900 tabular-nums dark:text-slate-100"
                        >
                            {{
                                formatMoney(current.totals[method]?.total ?? 0)
                            }}
                        </dd>
                        <dd class="text-xs text-slate-500">
                            {{ current.totals[method]?.count ?? 0 }} ventas
                        </dd>
                    </div>
                </dl>

                <form
                    class="flex flex-wrap items-end gap-3"
                    @submit.prevent="closeSession(current.id)"
                >
                    <p
                        class="w-full text-sm text-slate-700 dark:text-slate-300"
                    >
                        Efectivo esperado en caja:
                        <strong class="tabular-nums">{{
                            formatMoney(current.expected_cash)
                        }}</strong>
                        (fondo + ventas en efectivo)
                    </p>
                    <label
                        class="grid gap-1 text-sm text-slate-600 dark:text-slate-300"
                    >
                        Efectivo contado (S/)
                        <input
                            v-model.number="closeForm.counted_cash"
                            type="number"
                            min="0"
                            step="0.10"
                            required
                            :class="fieldClass"
                        />
                    </label>
                    <label
                        class="grid flex-1 gap-1 text-sm text-slate-600 dark:text-slate-300"
                    >
                        Nota (opcional)
                        <input
                            v-model="closeForm.notes"
                            type="text"
                            maxlength="500"
                            :class="fieldClass"
                        />
                    </label>
                    <button
                        type="submit"
                        :disabled="closeForm.processing"
                        class="rounded-lg bg-slate-900 px-4 py-2 text-sm font-semibold text-white hover:bg-slate-700 disabled:opacity-50 dark:bg-slate-100 dark:text-slate-900"
                    >
                        Cerrar caja
                    </button>
                    <p
                        v-if="differencePreview !== null"
                        class="w-full text-sm tabular-nums"
                        :class="differenceClass(differencePreview)"
                    >
                        {{
                            differencePreview === 0
                                ? 'El efectivo cuadra.'
                                : differencePreview > 0
                                  ? `Sobrante de ${formatMoney(differencePreview)}`
                                  : `Faltante de ${formatMoney(Math.abs(differencePreview))}`
                        }}
                    </p>
                    <InputError
                        class="w-full"
                        :message="closeForm.errors.counted_cash"
                    />
                </form>
            </section>

            <!-- Historial -->
            <table v-if="history.length > 0" class="w-full text-sm">
                <caption
                    class="pb-2 text-left text-sm font-semibold text-slate-900 dark:text-slate-100"
                >
                    Turnos recientes
                </caption>
                <thead class="text-left text-slate-500">
                    <tr>
                        <th class="px-2 py-2">Cajero</th>
                        <th class="px-2 py-2">Sucursal</th>
                        <th class="px-2 py-2">Apertura</th>
                        <th class="px-2 py-2">Cierre</th>
                        <th class="px-2 py-2 text-right">Esperado</th>
                        <th class="px-2 py-2 text-right">Contado</th>
                        <th class="px-2 py-2 text-right">Diferencia</th>
                    </tr>
                </thead>
                <tbody>
                    <tr
                        v-for="row in history"
                        :key="row.id"
                        class="border-t border-slate-100 dark:border-slate-800"
                    >
                        <td class="px-2 py-2">
                            {{ row.user?.name }} {{ row.user?.lastname }}
                        </td>
                        <td class="px-2 py-2">{{ row.branch?.name }}</td>
                        <td class="px-2 py-2">
                            {{ formatDate(row.opened_at) }}
                        </td>
                        <td class="px-2 py-2">
                            {{
                                row.closed_at
                                    ? formatDate(row.closed_at)
                                    : 'Abierta'
                            }}
                        </td>
                        <td class="px-2 py-2 text-right tabular-nums">
                            {{
                                row.expected_cash === null
                                    ? '—'
                                    : formatMoney(Number(row.expected_cash))
                            }}
                        </td>
                        <td class="px-2 py-2 text-right tabular-nums">
                            {{
                                row.counted_cash === null
                                    ? '—'
                                    : formatMoney(Number(row.counted_cash))
                            }}
                        </td>
                        <td
                            class="px-2 py-2 text-right tabular-nums"
                            :class="
                                differenceClass(
                                    row.difference === null
                                        ? null
                                        : Number(row.difference),
                                )
                            "
                        >
                            {{
                                row.difference === null
                                    ? '—'
                                    : formatMoney(Number(row.difference))
                            }}
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>
    </ReportLayout>
</template>
