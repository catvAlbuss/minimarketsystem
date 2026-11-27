<script setup lang="ts">
import { Head, useForm } from '@inertiajs/vue3';
import {
    Banknote,
    Bus,
    CircleCheck,
    CreditCard,
    Lightbulb,
    Lock,
    LockOpen,
    Plus,
    QrCode,
    Receipt,
    Smartphone,
    SprayCan,
    Store,
    TrendingDown,
    TrendingUp,
    Utensils,
    X,
} from 'lucide-vue-next';
import { computed, ref } from 'vue';
import type { Component } from 'vue';
import CashSessionController from '@/actions/App/Http/Controllers/CashSessionController';
import ExpenseController from '@/actions/App/Http/Controllers/ExpenseController';
import BranchChip from '@/components/hyper/BranchChip.vue';
import DayRoute, { type RouteStop } from '@/components/hyper/DayRoute.vue';
import RoutePlate from '@/components/hyper/RoutePlate.vue';
import { toneText } from '@/components/pos/types';
import { Spinner } from '@/components/ui/spinner';
import { useAlerts } from '@/composables/useAlerts';
import AppLayout from '@/layouts/AppLayout.vue';
import { formatMoney } from '@/lib/format';
import { routeInk } from '@/lib/routeColors';
import { type BreadcrumbItem } from '@/types';

type Totals = Record<string, { count: number; total: number }>;

type ExpenseRow = {
    id: number;
    category: string;
    amount: string | number;
    description: string;
    spent_at: string;
};

type Current = {
    id: number;
    branch: string | null;
    opened_at: string;
    opening_amount: number;
    totals: Totals;
    expenses: ExpenseRow[];
    expenses_total: number;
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
    expenseCategories: Record<string, string>;
    canCloseOthers: boolean;
}>();

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Caja', href: CashSessionController.index.url() },
];

const alerts = useAlerts();

// --- Sede y tintas ---
const branchIds = computed(() => props.branches.map((b) => b.id));
const inkOf = (id: number) => routeInk(id, branchIds.value);
const currentBranch = computed(() =>
    props.current
        ? (props.branches.find((b) => b.name === props.current?.branch) ?? null)
        : null,
);

// --- Formato ---
const toTime = (value: string) =>
    new Date(value).toLocaleTimeString('es-PE', {
        hour: '2-digit',
        minute: '2-digit',
    });

const toDateTime = (value: string | null) =>
    value
        ? new Date(value).toLocaleString('es-PE', {
              day: '2-digit',
              month: 'short',
              hour: '2-digit',
              minute: '2-digit',
          })
        : '—';

const flashSuccess = (page: { props: Record<string, unknown> }) =>
    (page.props.flash as { success?: string | null } | undefined)?.success ??
    null;

// --- Abrir caja ---
const openForm = useForm({
    opening_amount: '' as number | '',
    branch_id: props.branches[0]?.id ?? null,
});
const quickFunds = [0, 50, 100, 200];

const openCash = () =>
    openForm
        .transform((data) => ({
            ...data,
            opening_amount:
                data.opening_amount === '' ? 0 : data.opening_amount,
        }))
        .post(CashSessionController.open.url(), {
            preserveScroll: true,
            onSuccess: (page) => {
                openForm.reset();
                void alerts.toast(flashSuccess(page) ?? 'Caja abierta');
            },
        });

// --- Durante el turno ---
const methodIcons: Record<string, Component> = {
    cash: Banknote,
    card: CreditCard,
    yape: Smartphone,
    plin: QrCode,
};

const salesTotal = computed(() =>
    props.current
        ? Object.values(props.current.totals).reduce(
              (sum, row) => sum + Number(row.total),
              0,
          )
        : 0,
);
const salesCount = computed(() =>
    props.current
        ? Object.values(props.current.totals).reduce(
              (sum, row) => sum + Number(row.count),
              0,
          )
        : 0,
);
const cashSales = computed(() =>
    Number(props.current?.totals.cash?.total ?? 0),
);

// --- Gastos ---
const categoryIcons: Record<string, Component> = {
    food: Utensils,
    transport: Bus,
    services: Lightbulb,
    supplies: SprayCan,
    other: Receipt,
};

const showExpenseForm = ref(false);
const expenseForm = useForm({
    category: '',
    amount: '' as number | '',
    description: '',
    from_cash: true,
});
const expenseTooBig = computed(
    () =>
        props.current !== null &&
        expenseForm.amount !== '' &&
        Number(expenseForm.amount) > props.current.expected_cash,
);

const toggleExpenseForm = () => {
    showExpenseForm.value = !showExpenseForm.value;
    if (!showExpenseForm.value) {
        expenseForm.reset();
        expenseForm.clearErrors();
    }
};

const saveExpense = () =>
    expenseForm.post(ExpenseController.store.url(), {
        preserveScroll: true,
        onSuccess: (page) => {
            expenseForm.reset();
            showExpenseForm.value = false;
            void alerts.toast(flashSuccess(page) ?? 'Gasto registrado');
        },
    });

// --- Cerrar caja ---
const closeForm = useForm({ counted_cash: '' as number | '', notes: '' });
const countingFocused = ref(false);
const isClosing = computed(
    () => countingFocused.value || closeForm.counted_cash !== '',
);

const differencePreview = computed(() =>
    props.current && closeForm.counted_cash !== ''
        ? Math.round(
              (Number(closeForm.counted_cash) - props.current.expected_cash) *
                  100,
          ) / 100
        : null,
);

const differenceText = (value: number) =>
    value === 0
        ? 'Cuadra'
        : value > 0
          ? `Sobran ${formatMoney(value)}`
          : `Faltan ${formatMoney(Math.abs(value))}`;

const closeSession = async (id: number) => {
    const diff = differencePreview.value;
    if (diff === null) return;

    const confirmed = await alerts.confirm(
        diff === 0
            ? '¿Cerrar la caja?'
            : `${differenceText(diff)}. ¿Cerrar igual?`,
        `Contaste ${formatMoney(Number(closeForm.counted_cash))}. Después de cerrar ya no se puede cambiar.`,
        { confirmText: 'Cerrar caja', danger: diff < 0 },
    );
    if (!confirmed) return;

    closeForm.post(CashSessionController.close.url(id), {
        preserveScroll: true,
        onSuccess: (page) => {
            closeForm.reset();
            countingFocused.value = false;
            void alerts.success(flashSuccess(page) ?? 'Caja cerrada');
        },
    });
};

// --- Ruta del turno ---
const stops = computed<RouteStop[]>(() => {
    const current = props.current;
    if (!current) {
        return [
            {
                key: 'open',
                label: 'Apertura',
                state: 'now',
                note: 'fondo inicial',
            },
            { key: 'sales', label: 'Ventas', state: 'pending' },
            { key: 'expenses', label: 'Gastos', state: 'pending' },
            { key: 'close', label: 'Cierre', state: 'pending' },
        ];
    }
    const expensesCount = current.expenses.length;

    return [
        {
            key: 'open',
            label: 'Apertura',
            state: 'done',
            time: toTime(current.opened_at),
            amount: formatMoney(current.opening_amount),
            note: 'fondo',
        },
        {
            key: 'sales',
            label: 'Ventas',
            state: isClosing.value ? 'done' : 'now',
            amount: formatMoney(salesTotal.value),
            note: `${salesCount.value} ${salesCount.value === 1 ? 'venta' : 'ventas'}`,
        },
        {
            key: 'expenses',
            label: 'Gastos',
            state: expensesCount > 0 || isClosing.value ? 'done' : 'pending',
            amount: formatMoney(current.expenses_total),
            note:
                expensesCount === 0
                    ? 'sin gastos'
                    : `${expensesCount} ${expensesCount === 1 ? 'gasto' : 'gastos'}`,
        },
        {
            key: 'close',
            label: 'Cierre',
            state: isClosing.value ? 'now' : 'pending',
            amount:
                closeForm.counted_cash === ''
                    ? null
                    : formatMoney(Number(closeForm.counted_cash)),
            note: isClosing.value ? 'contando' : 'al terminar el turno',
        },
    ];
});

// --- Historial ---
const historyDiff = (row: HistoryRow) =>
    row.difference === null ? null : Number(row.difference);

const moneyFieldClass =
    'h-16 w-full rounded-lg border-2 border-input bg-card pr-4 pl-12 text-3xl font-semibold text-foreground tabular-nums placeholder:text-muted-foreground/50 focus-visible:border-brand focus-visible:ring-4 focus-visible:ring-brand/20 focus-visible:outline-none';
const fieldClass =
    'h-12 w-full rounded-md border border-input bg-card px-3 text-base text-foreground placeholder:text-muted-foreground focus-visible:border-ring';
</script>

<template>
    <Head title="Caja" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <div class="space-y-8">
            <RoutePlate
                title="Caja"
                as="h1"
                :ink="currentBranch ? inkOf(currentBranch.id) : 'var(--brand)'"
                :subtitle="
                    current
                        ? `Turno abierto desde las ${toTime(current.opened_at)}`
                        : 'Abre la caja con el fondo inicial para empezar a vender.'
                "
            >
                <BranchChip
                    v-if="current && currentBranch"
                    :name="currentBranch.name"
                    :ink="inkOf(currentBranch.id)"
                />
            </RoutePlate>

            <!-- Ruta del turno: apertura → ventas → gastos → cierre -->
            <section
                aria-label="Ruta del turno"
                class="rounded-lg border border-border bg-card px-5 pt-5 pb-1 sm:pb-5"
            >
                <DayRoute
                    :stops="stops"
                    :ink="currentBranch ? inkOf(currentBranch.id) : undefined"
                />
            </section>

            <!-- Sin sede -->
            <div
                v-if="!current && branches.length === 0"
                class="flex flex-col items-center gap-3 rounded-lg border border-dashed border-border px-6 py-14 text-center"
            >
                <Store
                    aria-hidden="true"
                    class="size-10 text-muted-foreground"
                />
                <p class="text-lg font-semibold">Sin sede asignada</p>
                <p class="max-w-[44ch] text-sm text-muted-foreground">
                    Para abrir caja necesitas una sede activa. Pide al
                    administrador que te asigne una.
                </p>
            </div>

            <!-- Paso: abrir caja -->
            <form
                v-else-if="!current"
                class="grid gap-6 rounded-lg border border-border bg-card p-5 sm:p-6 lg:grid-cols-[minmax(0,28rem)_1fr] lg:items-end"
                @submit.prevent="openCash"
            >
                <div class="space-y-4">
                    <h2 class="plate-title text-2xl">Abrir caja</h2>

                    <fieldset v-if="branches.length > 1" class="space-y-2">
                        <legend class="text-base font-semibold">Sede</legend>
                        <div
                            role="radiogroup"
                            aria-label="Sede"
                            class="flex flex-wrap gap-2"
                        >
                            <button
                                v-for="branch in branches"
                                :key="branch.id"
                                type="button"
                                role="radio"
                                :aria-checked="openForm.branch_id === branch.id"
                                class="flex min-h-11 items-center rounded-lg border-2 px-1.5"
                                :class="
                                    openForm.branch_id === branch.id
                                        ? ''
                                        : 'border-transparent hover:border-border'
                                "
                                :style="
                                    openForm.branch_id === branch.id
                                        ? { borderColor: inkOf(branch.id) }
                                        : undefined
                                "
                                @click="openForm.branch_id = branch.id"
                            >
                                <BranchChip
                                    :name="branch.name"
                                    :ink="inkOf(branch.id)"
                                />
                            </button>
                        </div>
                    </fieldset>

                    <div class="space-y-2">
                        <label
                            for="cash-opening"
                            class="block text-base font-semibold"
                            >¿Con cuánto sencillo empiezas?</label
                        >
                        <div class="relative">
                            <span
                                class="pointer-events-none absolute inset-y-0 left-4 grid place-items-center text-xl font-semibold text-muted-foreground"
                                >S/</span
                            >
                            <input
                                id="cash-opening"
                                v-model.number="openForm.opening_amount"
                                type="number"
                                inputmode="decimal"
                                min="0"
                                step="0.10"
                                placeholder="0.00"
                                autofocus
                                :class="moneyFieldClass"
                                :aria-invalid="
                                    openForm.errors.opening_amount
                                        ? true
                                        : undefined
                                "
                            />
                        </div>
                        <div class="flex flex-wrap gap-2">
                            <button
                                v-for="fund in quickFunds"
                                :key="fund"
                                type="button"
                                class="min-h-11 rounded-md border border-border bg-background px-4 text-base font-semibold tabular-nums hover:bg-accent"
                                @click="openForm.opening_amount = fund"
                            >
                                {{ fund === 0 ? 'Sin fondo' : `S/ ${fund}` }}
                            </button>
                        </div>
                        <p
                            v-if="
                                openForm.errors.opening_amount ||
                                openForm.errors.branch_id
                            "
                            role="alert"
                            class="text-sm font-medium"
                            :class="toneText.destructive"
                        >
                            {{
                                openForm.errors.opening_amount ??
                                openForm.errors.branch_id
                            }}
                        </p>
                    </div>
                </div>

                <div class="space-y-3 lg:pb-1">
                    <p class="max-w-[52ch] text-base text-muted-foreground">
                        El fondo es el sencillo que dejas en la gaveta para dar
                        vuelto. Al cerrar, el sistema lo suma a tus ventas en
                        efectivo.
                    </p>
                    <button
                        type="submit"
                        :disabled="openForm.processing"
                        class="inline-flex min-h-16 w-full items-center justify-center gap-3 rounded-lg bg-brand px-8 text-brand-foreground transition-[filter] hover:brightness-110 disabled:opacity-50 sm:w-auto"
                    >
                        <Spinner v-if="openForm.processing" class="size-5" />
                        <LockOpen v-else aria-hidden="true" class="size-6" />
                        <span class="plate-title text-2xl">{{
                            openForm.processing ? 'Abriendo…' : 'Abrir caja'
                        }}</span>
                    </button>
                </div>
            </form>

            <!-- Turno abierto -->
            <template v-else>
                <!-- La plata primero: lo que debe haber en la gaveta -->
                <section
                    aria-labelledby="cash-expected-title"
                    class="grid gap-6 rounded-lg border border-border bg-card p-5 sm:p-6 xl:grid-cols-[auto_minmax(0,1fr)] xl:items-center xl:gap-12"
                >
                    <div>
                        <h2
                            id="cash-expected-title"
                            class="text-base font-semibold text-muted-foreground"
                        >
                            Debe haber en la gaveta
                        </h2>
                        <p
                            class="figure-poster mt-1 text-6xl text-foreground sm:text-7xl"
                        >
                            {{ formatMoney(current.expected_cash) }}
                        </p>
                        <p
                            class="mt-3 flex flex-wrap items-center gap-x-2 gap-y-1 text-sm text-muted-foreground tabular-nums"
                        >
                            <span
                                >Fondo
                                <strong class="text-foreground">{{
                                    formatMoney(current.opening_amount)
                                }}</strong></span
                            >
                            <span aria-hidden="true">+</span>
                            <span
                                >efectivo vendido
                                <strong class="text-foreground">{{
                                    formatMoney(cashSales)
                                }}</strong></span
                            >
                            <span aria-hidden="true">−</span>
                            <span
                                >gastos
                                <strong class="text-foreground">{{
                                    formatMoney(current.expenses_total)
                                }}</strong></span
                            >
                        </p>
                    </div>

                    <!-- Ventas por medio de pago: una tira, no tarjetas -->
                    <dl
                        class="grid grid-cols-2 gap-px overflow-hidden rounded-lg border border-border bg-border sm:grid-cols-4"
                    >
                        <div
                            v-for="(label, method) in paymentMethods"
                            :key="method"
                            class="bg-card px-4 py-3"
                        >
                            <dt
                                class="flex items-center gap-1.5 text-sm font-semibold text-muted-foreground"
                            >
                                <component
                                    :is="methodIcons[method] ?? Receipt"
                                    aria-hidden="true"
                                    class="size-4"
                                />
                                {{ label }}
                            </dt>
                            <dd
                                class="figure-poster mt-1 text-3xl text-foreground"
                            >
                                {{
                                    formatMoney(
                                        current.totals[method]?.total ?? 0,
                                    )
                                }}
                            </dd>
                            <dd
                                class="text-sm text-muted-foreground tabular-nums"
                            >
                                {{ current.totals[method]?.count ?? 0 }}
                                {{
                                    (current.totals[method]?.count ?? 0) === 1
                                        ? 'venta'
                                        : 'ventas'
                                }}
                            </dd>
                        </div>
                    </dl>
                </section>

                <div class="grid gap-6 xl:grid-cols-2">
                    <!-- Gastos del turno -->
                    <section
                        aria-labelledby="cash-expenses-title"
                        class="flex flex-col rounded-lg border border-border bg-card"
                    >
                        <header
                            class="flex flex-wrap items-center justify-between gap-3 border-b border-border px-5 py-4"
                        >
                            <div>
                                <h2
                                    id="cash-expenses-title"
                                    class="plate-title text-xl"
                                >
                                    Gastos del turno
                                </h2>
                                <p class="text-sm text-muted-foreground">
                                    Lo que pagas con la plata de la caja.
                                </p>
                            </div>
                            <button
                                type="button"
                                class="inline-flex min-h-11 items-center gap-2 rounded-md px-4 text-base font-semibold"
                                :class="
                                    showExpenseForm
                                        ? 'text-muted-foreground hover:bg-accent hover:text-foreground'
                                        : 'bg-foreground text-background hover:opacity-90'
                                "
                                :aria-expanded="showExpenseForm"
                                aria-controls="cash-expense-form"
                                @click="toggleExpenseForm"
                            >
                                <X
                                    v-if="showExpenseForm"
                                    aria-hidden="true"
                                    class="size-4"
                                />
                                <Plus
                                    v-else
                                    aria-hidden="true"
                                    class="size-4"
                                />
                                {{
                                    showExpenseForm
                                        ? 'Cancelar'
                                        : 'Registrar gasto'
                                }}
                            </button>
                        </header>

                        <form
                            v-if="showExpenseForm"
                            id="cash-expense-form"
                            class="animate-rise space-y-4 border-b border-border bg-muted/50 px-5 py-5"
                            @submit.prevent="saveExpense"
                        >
                            <fieldset class="space-y-2">
                                <legend class="text-base font-semibold">
                                    ¿En qué?
                                </legend>
                                <div
                                    role="radiogroup"
                                    aria-label="Tipo de gasto"
                                    class="grid grid-cols-2 gap-2 sm:grid-cols-3"
                                >
                                    <button
                                        v-for="(
                                            label, key
                                        ) in expenseCategories"
                                        :key="key"
                                        type="button"
                                        role="radio"
                                        :aria-checked="
                                            expenseForm.category === key
                                        "
                                        class="flex min-h-14 items-center gap-2 rounded-lg border-2 px-3 py-2 text-left text-sm leading-tight font-semibold"
                                        :class="
                                            expenseForm.category === key
                                                ? 'border-foreground bg-card text-foreground'
                                                : 'border-border bg-card text-foreground hover:border-foreground/40'
                                        "
                                        @click="expenseForm.category = key"
                                    >
                                        <component
                                            :is="categoryIcons[key] ?? Receipt"
                                            aria-hidden="true"
                                            class="size-5 shrink-0"
                                        />
                                        {{ label }}
                                    </button>
                                </div>
                                <p
                                    v-if="expenseForm.errors.category"
                                    class="text-sm font-medium"
                                    :class="toneText.destructive"
                                >
                                    Elige en qué se gastó.
                                </p>
                            </fieldset>

                            <div
                                class="grid gap-4 sm:grid-cols-[12rem_minmax(0,1fr)]"
                            >
                                <div class="space-y-2">
                                    <label
                                        for="expense-amount"
                                        class="block text-base font-semibold"
                                        >Monto</label
                                    >
                                    <div class="relative">
                                        <span
                                            class="pointer-events-none absolute inset-y-0 left-3 grid place-items-center font-semibold text-muted-foreground"
                                            >S/</span
                                        >
                                        <input
                                            id="expense-amount"
                                            v-model.number="expenseForm.amount"
                                            type="number"
                                            inputmode="decimal"
                                            min="0.1"
                                            step="0.10"
                                            required
                                            placeholder="0.00"
                                            :class="[
                                                fieldClass,
                                                'pl-10 text-lg font-semibold tabular-nums',
                                            ]"
                                        />
                                    </div>
                                </div>
                                <div class="space-y-2">
                                    <label
                                        for="expense-description"
                                        class="block text-base font-semibold"
                                        >Detalle</label
                                    >
                                    <input
                                        id="expense-description"
                                        v-model="expenseForm.description"
                                        type="text"
                                        maxlength="255"
                                        required
                                        placeholder="Almuerzo de Rosa"
                                        :class="fieldClass"
                                    />
                                </div>
                            </div>

                            <p
                                v-if="
                                    expenseForm.errors.amount ||
                                    expenseForm.errors.description ||
                                    expenseForm.errors.from_cash ||
                                    expenseTooBig
                                "
                                role="alert"
                                class="text-sm font-medium"
                                :class="toneText.destructive"
                            >
                                {{
                                    expenseForm.errors.amount ??
                                    expenseForm.errors.description ??
                                    expenseForm.errors.from_cash ??
                                    'Es más de lo que debería haber en la gaveta.'
                                }}
                            </p>

                            <button
                                type="submit"
                                :disabled="
                                    expenseForm.processing ||
                                    !expenseForm.category ||
                                    expenseTooBig
                                "
                                class="inline-flex min-h-12 w-full items-center justify-center gap-2 rounded-lg bg-brand px-6 text-base font-semibold text-brand-foreground hover:brightness-110 disabled:opacity-50 sm:w-auto"
                            >
                                <Spinner
                                    v-if="expenseForm.processing"
                                    class="size-4"
                                />
                                {{
                                    expenseForm.processing
                                        ? 'Guardando…'
                                        : 'Guardar gasto'
                                }}
                            </button>
                        </form>

                        <div
                            v-if="
                                current.expenses.length === 0 &&
                                !showExpenseForm
                            "
                            class="flex flex-1 flex-col items-center justify-center gap-2 px-5 py-10 text-center"
                        >
                            <Receipt
                                aria-hidden="true"
                                class="size-8 text-muted-foreground"
                            />
                            <p class="font-semibold">
                                Sin gastos en este turno
                            </p>
                            <p class="text-sm text-muted-foreground">
                                Si pagas algo con la plata de la caja, anótalo
                                aquí para que cuadre.
                            </p>
                        </div>

                        <div
                            v-else-if="current.expenses.length > 0"
                            class="overflow-x-auto"
                        >
                            <table class="w-full text-base">
                                <caption class="sr-only">
                                    Gastos del turno
                                </caption>
                                <thead
                                    class="text-left text-sm text-muted-foreground"
                                >
                                    <tr>
                                        <th
                                            scope="col"
                                            class="px-5 py-2 font-semibold"
                                        >
                                            Hora
                                        </th>
                                        <th
                                            scope="col"
                                            class="px-2 py-2 font-semibold"
                                        >
                                            Gasto
                                        </th>
                                        <th
                                            scope="col"
                                            class="px-5 py-2 text-right font-semibold"
                                        >
                                            Monto
                                        </th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-border">
                                    <tr
                                        v-for="expense in current.expenses"
                                        :key="expense.id"
                                    >
                                        <td
                                            class="px-5 py-3 align-top text-sm whitespace-nowrap text-muted-foreground tabular-nums"
                                        >
                                            {{ toTime(expense.spent_at) }}
                                        </td>
                                        <td class="px-2 py-3">
                                            <span class="block font-medium">{{
                                                expense.description
                                            }}</span>
                                            <span
                                                class="flex items-center gap-1 text-sm text-muted-foreground"
                                            >
                                                <component
                                                    :is="
                                                        categoryIcons[
                                                            expense.category
                                                        ] ?? Receipt
                                                    "
                                                    aria-hidden="true"
                                                    class="size-3.5"
                                                />
                                                {{
                                                    expenseCategories[
                                                        expense.category
                                                    ] ?? expense.category
                                                }}
                                            </span>
                                        </td>
                                        <td
                                            class="px-5 py-3 text-right align-top font-semibold whitespace-nowrap tabular-nums"
                                        >
                                            {{ formatMoney(expense.amount) }}
                                        </td>
                                    </tr>
                                </tbody>
                                <tfoot>
                                    <tr class="border-t-2 border-border">
                                        <th
                                            scope="row"
                                            colspan="2"
                                            class="px-5 py-3 text-left font-semibold"
                                        >
                                            Total de gastos
                                        </th>
                                        <td
                                            class="px-5 py-3 text-right text-lg font-bold whitespace-nowrap tabular-nums"
                                        >
                                            {{
                                                formatMoney(
                                                    current.expenses_total,
                                                )
                                            }}
                                        </td>
                                    </tr>
                                </tfoot>
                            </table>
                        </div>
                    </section>

                    <!-- Cerrar caja (arqueo) -->
                    <form
                        aria-labelledby="cash-close-title"
                        class="space-y-5 rounded-lg border border-border bg-card p-5"
                        @submit.prevent="closeSession(current.id)"
                    >
                        <div>
                            <h2
                                id="cash-close-title"
                                class="plate-title text-xl"
                            >
                                Cerrar caja
                            </h2>
                            <p class="text-sm text-muted-foreground">
                                Cuenta los billetes y monedas de la gaveta y
                                escribe el total.
                            </p>
                        </div>

                        <div class="grid gap-4 sm:grid-cols-2">
                            <div>
                                <p
                                    class="text-sm font-semibold text-muted-foreground"
                                >
                                    Debe haber
                                </p>
                                <p class="figure-poster mt-2 text-4xl">
                                    {{ formatMoney(current.expected_cash) }}
                                </p>
                            </div>
                            <div class="space-y-2">
                                <label
                                    for="cash-counted"
                                    class="block text-sm font-semibold text-foreground"
                                    >Contaste</label
                                >
                                <div class="relative">
                                    <span
                                        class="pointer-events-none absolute inset-y-0 left-4 grid place-items-center text-xl font-semibold text-muted-foreground"
                                        >S/</span
                                    >
                                    <input
                                        id="cash-counted"
                                        v-model.number="closeForm.counted_cash"
                                        type="number"
                                        inputmode="decimal"
                                        min="0"
                                        step="0.10"
                                        required
                                        placeholder="0.00"
                                        :class="moneyFieldClass"
                                        aria-describedby="cash-diff"
                                        @focus="countingFocused = true"
                                        @blur="countingFocused = false"
                                    />
                                </div>
                            </div>
                        </div>

                        <!-- Vista previa del arqueo -->
                        <div
                            id="cash-diff"
                            aria-live="polite"
                            class="flex min-h-16 items-center gap-3 rounded-lg px-4 py-3"
                            :class="
                                differencePreview === null
                                    ? 'bg-muted text-muted-foreground'
                                    : differencePreview === 0
                                      ? 'bg-success/12'
                                      : differencePreview > 0
                                        ? 'bg-warning/15'
                                        : 'bg-destructive/12'
                            "
                        >
                            <template v-if="differencePreview === null">
                                <Lock
                                    aria-hidden="true"
                                    class="size-6 shrink-0"
                                />
                                <p class="text-base">
                                    Escribe lo contado para ver si cuadra.
                                </p>
                            </template>
                            <template v-else>
                                <CircleCheck
                                    v-if="differencePreview === 0"
                                    aria-hidden="true"
                                    class="size-7 shrink-0"
                                    :class="toneText.success"
                                />
                                <TrendingUp
                                    v-else-if="differencePreview > 0"
                                    aria-hidden="true"
                                    class="size-7 shrink-0"
                                    :class="toneText.warning"
                                />
                                <TrendingDown
                                    v-else
                                    aria-hidden="true"
                                    class="size-7 shrink-0"
                                    :class="toneText.destructive"
                                />
                                <p
                                    class="figure-poster text-3xl"
                                    :class="
                                        differencePreview === 0
                                            ? toneText.success
                                            : differencePreview > 0
                                              ? toneText.warning
                                              : toneText.destructive
                                    "
                                >
                                    {{ differenceText(differencePreview) }}
                                </p>
                            </template>
                        </div>

                        <div class="space-y-2">
                            <label
                                for="cash-notes"
                                class="block text-sm font-semibold"
                                >Nota
                                <span class="font-normal text-muted-foreground"
                                    >(opcional)</span
                                ></label
                            >
                            <input
                                id="cash-notes"
                                v-model="closeForm.notes"
                                type="text"
                                maxlength="500"
                                :placeholder="
                                    differencePreview !== null &&
                                    differencePreview !== 0
                                        ? 'Explica la diferencia'
                                        : 'Algo que deba saber el administrador'
                                "
                                :class="fieldClass"
                            />
                        </div>

                        <p
                            v-if="closeForm.errors.counted_cash"
                            role="alert"
                            class="text-sm font-medium"
                            :class="toneText.destructive"
                        >
                            {{ closeForm.errors.counted_cash }}
                        </p>

                        <button
                            type="submit"
                            :disabled="
                                closeForm.processing ||
                                closeForm.counted_cash === ''
                            "
                            class="inline-flex min-h-14 w-full items-center justify-center gap-3 rounded-lg bg-foreground px-6 text-background transition-opacity hover:opacity-90 disabled:opacity-40"
                        >
                            <Spinner
                                v-if="closeForm.processing"
                                class="size-5"
                            />
                            <Lock v-else aria-hidden="true" class="size-5" />
                            <span class="plate-title text-2xl">{{
                                closeForm.processing
                                    ? 'Cerrando…'
                                    : 'Cerrar caja'
                            }}</span>
                        </button>
                    </form>
                </div>
            </template>

            <!-- Historial de turnos -->
            <section aria-label="Turnos anteriores" class="space-y-3">
                <RoutePlate
                    title="Turnos anteriores"
                    :subtitle="
                        history.length === 0
                            ? ''
                            : `Últimos ${history.length} turnos, del más reciente al más antiguo`
                    "
                />

                <p
                    v-if="history.length === 0"
                    class="rounded-lg border border-dashed border-border px-5 py-8 text-center text-muted-foreground"
                >
                    Aún no hay turnos. El primero aparece aquí al cerrar la
                    caja.
                </p>

                <div
                    v-else
                    class="overflow-x-auto rounded-lg border border-border bg-card"
                >
                    <table class="w-full min-w-[56rem] text-base">
                        <thead
                            class="border-b border-border bg-muted/60 text-left text-sm text-muted-foreground"
                        >
                            <tr>
                                <th scope="col" class="px-4 py-3 font-semibold">
                                    Cajero
                                </th>
                                <th scope="col" class="px-3 py-3 font-semibold">
                                    Sede
                                </th>
                                <th scope="col" class="px-3 py-3 font-semibold">
                                    Apertura
                                </th>
                                <th scope="col" class="px-3 py-3 font-semibold">
                                    Cierre
                                </th>
                                <th
                                    scope="col"
                                    class="px-3 py-3 text-right font-semibold"
                                >
                                    Fondo
                                </th>
                                <th
                                    scope="col"
                                    class="px-3 py-3 text-right font-semibold"
                                >
                                    Esperado
                                </th>
                                <th
                                    scope="col"
                                    class="px-3 py-3 text-right font-semibold"
                                >
                                    Contado
                                </th>
                                <th
                                    scope="col"
                                    class="px-4 py-3 text-right font-semibold"
                                >
                                    Resultado
                                </th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-border">
                            <tr
                                v-for="row in history"
                                :key="row.id"
                                class="hover:bg-muted/40"
                            >
                                <td class="px-4 py-3 font-medium">
                                    {{ row.user?.name }}
                                    {{ row.user?.lastname }}
                                </td>
                                <td class="px-3 py-3">
                                    <BranchChip
                                        v-if="row.branch"
                                        :name="row.branch.name"
                                        :ink="inkOf(row.branch.id)"
                                    />
                                </td>
                                <td
                                    class="px-3 py-3 whitespace-nowrap tabular-nums"
                                >
                                    {{ toDateTime(row.opened_at) }}
                                </td>
                                <td
                                    class="px-3 py-3 whitespace-nowrap tabular-nums"
                                >
                                    <span v-if="row.closed_at">{{
                                        toDateTime(row.closed_at)
                                    }}</span>
                                    <span
                                        v-else
                                        class="inline-flex items-center gap-1.5 rounded-md bg-now px-2 py-0.5 text-sm font-semibold text-now-foreground"
                                    >
                                        <LockOpen
                                            aria-hidden="true"
                                            class="size-3.5"
                                        />
                                        Abierta
                                    </span>
                                </td>
                                <td
                                    class="px-3 py-3 text-right whitespace-nowrap tabular-nums"
                                >
                                    {{ formatMoney(row.opening_amount) }}
                                </td>
                                <td
                                    class="px-3 py-3 text-right whitespace-nowrap tabular-nums"
                                >
                                    {{
                                        row.expected_cash === null
                                            ? '—'
                                            : formatMoney(row.expected_cash)
                                    }}
                                </td>
                                <td
                                    class="px-3 py-3 text-right whitespace-nowrap tabular-nums"
                                >
                                    {{
                                        row.counted_cash === null
                                            ? '—'
                                            : formatMoney(row.counted_cash)
                                    }}
                                </td>
                                <td
                                    class="px-4 py-3 text-right font-semibold whitespace-nowrap tabular-nums"
                                >
                                    <span
                                        v-if="historyDiff(row) === null"
                                        class="text-muted-foreground"
                                        >—</span
                                    >
                                    <span
                                        v-else
                                        class="inline-flex items-center gap-1.5"
                                        :class="
                                            historyDiff(row) === 0
                                                ? toneText.success
                                                : (historyDiff(row) ?? 0) > 0
                                                  ? toneText.warning
                                                  : toneText.destructive
                                        "
                                    >
                                        <CircleCheck
                                            v-if="historyDiff(row) === 0"
                                            aria-hidden="true"
                                            class="size-4"
                                        />
                                        <TrendingUp
                                            v-else-if="
                                                (historyDiff(row) ?? 0) > 0
                                            "
                                            aria-hidden="true"
                                            class="size-4"
                                        />
                                        <TrendingDown
                                            v-else
                                            aria-hidden="true"
                                            class="size-4"
                                        />
                                        {{
                                            differenceText(
                                                historyDiff(row) ?? 0,
                                            )
                                        }}
                                    </span>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </section>
        </div>
    </AppLayout>
</template>
