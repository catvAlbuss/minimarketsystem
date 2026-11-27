<script setup lang="ts">
import { Head, router, useForm } from '@inertiajs/vue3';
import {
    ArrowRight,
    Ban,
    PackageCheck,
    Plus,
    Trash2,
    Truck,
} from 'lucide-vue-next';
import { computed, ref } from 'vue';
import StockTransferController from '@/actions/App/Http/Controllers/StockTransferController';
import BusyBar from '@/components/catalog/BusyBar.vue';
import EmptyBlock from '@/components/catalog/EmptyBlock.vue';
import FieldBlock from '@/components/catalog/FieldBlock.vue';
import {
    fieldClass,
    labelClass,
    touchButton,
} from '@/components/catalog/fields';
import FormSheet from '@/components/catalog/FormSheet.vue';
import LoadFailed from '@/components/catalog/LoadFailed.vue';
import { useCan } from '@/components/catalog/useCan';
import { useFlashToast } from '@/components/catalog/useFlashToast';
import { useVisitLoading } from '@/components/catalog/useVisitLoading';
import BranchChip from '@/components/hyper/BranchChip.vue';
import DayRoute, { type RouteStop } from '@/components/hyper/DayRoute.vue';
import RoutePlate from '@/components/hyper/RoutePlate.vue';
import InputError from '@/components/InputError.vue';
import ProductPicker from '@/components/ProductPicker.vue';
import SimplePager from '@/components/SimplePager.vue';
import { Button } from '@/components/ui/button';
import { useAlerts } from '@/composables/useAlerts';
import type { LookupProduct } from '@/composables/useProductLookup';
import AppLayout from '@/layouts/AppLayout.vue';
import { formatInteger } from '@/lib/format';
import { routeInk } from '@/lib/routeColors';
import { type BreadcrumbItem } from '@/types';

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
        from?: number | null;
        to?: number | null;
    };
    branches: { id: number; name: string }[];
    userBranchId: number | null;
    isGlobal: boolean;
    statuses: Record<string, string>;
}>();

const breadcrumbs: BreadcrumbItem[] = [
    {
        title: 'Transferencias',
        href: StockTransferController.index.url(),
    },
];

const can = useCan();
const alerts = useAlerts();
const { loading, failed, retry } = useVisitLoading();
useFlashToast();

const canManage = computed(() => can('manage inventory'));
const branchIds = computed(() => props.branches.map((b) => b.id));
const inkOf = (id: number | null | undefined) =>
    id ? routeInk(id, branchIds.value) : 'var(--brand)';
const branchName = (id: number | null) =>
    props.branches.find((b) => b.id === id)?.name ?? '';

// ── Nueva transferencia ──
type Line = { product: LookupProduct; quantity: number };
const sheetOpen = ref(false);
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
const errors = computed(
    () => form.errors as Record<string, string | undefined>,
);
const itemErrors = computed(() =>
    Object.entries(errors.value)
        .filter(([key, message]) => key.startsWith('items.') && message)
        .map(([, message]) => message as string),
);

const destinations = computed(() =>
    props.branches.filter((branch) => branch.id !== form.from_branch_id),
);
const totalUnits = computed(() =>
    lines.value.reduce((sum, line) => sum + (Number(line.quantity) || 0), 0),
);

const addLine = (product: LookupProduct) => {
    const existing = lines.value.find((line) => line.product.id === product.id);
    if (existing) {
        // Escanear dos veces el mismo producto suma una unidad.
        existing.quantity = (Number(existing.quantity) || 0) + 1;
    } else {
        lines.value.push({ product, quantity: 1 });
    }
    pickedId.value = '';
    form.clearErrors('items');
};

const removeLine = (productId: number) => {
    lines.value = lines.value.filter((line) => line.product.id !== productId);
};

const openCreate = () => {
    form.clearErrors();
    sheetOpen.value = true;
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
            form.reset('notes', 'items', 'to_branch_id');
            sheetOpen.value = false;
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

const settling = ref<number | null>(null);

const settle = (url: string, transferId: number) =>
    router.post(
        url,
        {},
        {
            preserveScroll: true,
            onStart: () => (settling.value = transferId),
            onFinish: () => (settling.value = null),
            onError: (errs) =>
                alerts.error(
                    'No se pudo completar',
                    Object.values(errs)[0] ??
                        'Inténtalo de nuevo en un momento.',
                ),
        },
    );

const receive = async (transfer: Transfer) => {
    const confirmed = await alerts.confirm(
        `¿Recibir ${transfer.code}?`,
        `Confirma que llegó todo: las unidades entran al stock de ${transfer.to_branch?.name ?? 'destino'}.`,
        { confirmText: 'Sí, llegó todo' },
    );
    if (confirmed) {
        settle(StockTransferController.receive.url(transfer.id), transfer.id);
    }
};

const cancel = async (transfer: Transfer) => {
    const confirmed = await alerts.confirm(
        `¿Anular ${transfer.code}?`,
        `Las unidades vuelven al stock de ${transfer.from_branch?.name ?? 'origen'}.`,
        { danger: true, confirmText: 'Sí, anular' },
    );
    if (confirmed) {
        settle(StockTransferController.cancel.url(transfer.id), transfer.id);
    }
};

// ── La transferencia como ruta: origen → en tránsito → destino ──
const formatDate = (value: string) =>
    new Date(value).toLocaleString('es-PE', {
        day: '2-digit',
        month: 'short',
        hour: '2-digit',
        minute: '2-digit',
    });

const unitsOf = (transfer: Transfer) =>
    transfer.items.reduce((sum, item) => sum + Number(item.quantity), 0);

const stopsOf = (transfer: Transfer): RouteStop[] => [
    {
        key: 'from',
        label: transfer.from_branch?.name ?? 'Origen',
        state: 'done',
        time: formatDate(transfer.sent_at),
        note: 'Salió',
    },
    {
        key: 'transit',
        label: 'En tránsito',
        state:
            transfer.status === 'sent'
                ? 'now'
                : transfer.status === 'received'
                  ? 'done'
                  : 'void',
        note: `${formatInteger(unitsOf(transfer))} unidades`,
    },
    {
        key: 'to',
        label: transfer.to_branch?.name ?? 'Destino',
        state: transfer.status === 'received' ? 'done' : 'pending',
        note:
            transfer.status === 'received'
                ? 'Recibida'
                : transfer.status === 'cancelled'
                  ? 'No llegó'
                  : 'Por recibir',
    },
];

const inTransit = computed(
    () => props.transfers.data.filter((t) => t.status === 'sent').length,
);
</script>

<template>
    <Head title="Transferencias" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <div class="space-y-5">
            <RoutePlate
                as="h1"
                title="Transferencias"
                :subtitle="
                    inTransit > 0
                        ? `${inTransit} en tránsito en esta página. La mercadería sale del origen al enviarla y entra al destino al recibirla.`
                        : 'La mercadería sale del origen al enviarla y entra al destino al recibirla.'
                "
            >
                <Button
                    v-if="canManage && branches.length > 1"
                    type="button"
                    :class="touchButton"
                    @click="openCreate"
                >
                    <Plus aria-hidden="true" class="size-5" />
                    Nueva transferencia
                </Button>
            </RoutePlate>

            <p
                v-if="canManage && branches.length < 2"
                class="rounded-md bg-muted px-4 py-3 text-sm"
            >
                Necesitas al menos dos sucursales activas para transferir
                mercadería.
            </p>

            <LoadFailed v-if="failed" @retry="retry" />

            <section
                aria-label="Transferencias"
                class="overflow-hidden rounded-lg border bg-card"
                :aria-busy="loading"
            >
                <BusyBar :active="loading" />
                <EmptyBlock
                    v-if="transfers.data.length === 0"
                    :icon="Truck"
                    title="Aún no hay transferencias"
                    text="Cuando una sucursal envíe mercadería a otra, verás aquí su recorrido."
                >
                    <Button
                        v-if="canManage && branches.length > 1"
                        type="button"
                        :class="touchButton"
                        @click="openCreate"
                    >
                        <Plus aria-hidden="true" /> Enviar la primera
                    </Button>
                </EmptyBlock>

                <ol
                    v-else
                    class="divide-y transition-opacity"
                    :class="loading ? 'opacity-60' : ''"
                >
                    <li
                        v-for="transfer in transfers.data"
                        :key="transfer.id"
                        class="grid gap-x-8 gap-y-4 px-4 py-5 sm:px-5 lg:grid-cols-[minmax(0,1fr)_minmax(0,1.5fr)_auto] lg:items-start"
                    >
                        <!-- Qué va y de dónde a dónde -->
                        <div class="min-w-0 space-y-2">
                            <p class="flex flex-wrap items-center gap-2">
                                <span class="font-semibold tabular-nums">{{
                                    transfer.code
                                }}</span>
                                <span class="text-sm text-muted-foreground">{{
                                    statuses[transfer.status]
                                }}</span>
                            </p>
                            <p class="flex flex-wrap items-center gap-1.5">
                                <BranchChip
                                    :name="
                                        transfer.from_branch?.name ?? 'Origen'
                                    "
                                    :ink="inkOf(transfer.from_branch_id)"
                                />
                                <ArrowRight
                                    aria-hidden="true"
                                    class="size-4 text-muted-foreground"
                                />
                                <span class="sr-only">hacia</span>
                                <BranchChip
                                    :name="
                                        transfer.to_branch?.name ?? 'Destino'
                                    "
                                    :ink="inkOf(transfer.to_branch_id)"
                                />
                            </p>
                            <ul class="text-sm">
                                <li
                                    v-for="item in transfer.items.slice(0, 4)"
                                    :key="item.id"
                                    class="flex gap-2"
                                >
                                    <span
                                        class="w-10 shrink-0 text-right font-semibold tabular-nums"
                                        >{{
                                            formatInteger(item.quantity)
                                        }}</span
                                    >
                                    <span class="min-w-0 truncate">{{
                                        item.product?.name ??
                                        'Producto eliminado'
                                    }}</span>
                                </li>
                                <li
                                    v-if="transfer.items.length > 4"
                                    class="pl-12 text-muted-foreground"
                                >
                                    y {{ transfer.items.length - 4 }} productos
                                    más
                                </li>
                            </ul>
                            <p
                                v-if="transfer.notes || transfer.sender"
                                class="text-sm text-muted-foreground"
                            >
                                <template v-if="transfer.sender"
                                    >Envió {{ transfer.sender.name }}
                                    {{ transfer.sender.lastname }}</template
                                ><template
                                    v-if="transfer.notes && transfer.sender"
                                >
                                    · </template
                                ><template v-if="transfer.notes"
                                    >«{{ transfer.notes }}»</template
                                >
                            </p>
                        </div>

                        <!-- El recorrido -->
                        <DayRoute
                            :stops="stopsOf(transfer)"
                            :ink="inkOf(transfer.from_branch_id)"
                        />

                        <!-- Acciones -->
                        <div
                            v-if="canReceive(transfer) || canCancel(transfer)"
                            class="flex flex-wrap gap-2 lg:flex-col lg:items-stretch"
                        >
                            <Button
                                v-if="canReceive(transfer)"
                                type="button"
                                :class="touchButton"
                                :disabled="settling !== null"
                                @click="receive(transfer)"
                            >
                                <span
                                    v-if="settling === transfer.id"
                                    aria-hidden="true"
                                    class="size-4 animate-spin rounded-full border-2 border-current border-t-transparent"
                                />
                                <PackageCheck v-else aria-hidden="true" />
                                Recibir
                            </Button>
                            <Button
                                v-if="canCancel(transfer)"
                                type="button"
                                variant="outline"
                                class="text-destructive hover:bg-destructive/10 hover:text-destructive"
                                :class="touchButton"
                                :disabled="settling !== null"
                                @click="cancel(transfer)"
                            >
                                <Ban aria-hidden="true" />
                                Anular
                            </Button>
                        </div>
                    </li>
                </ol>

                <SimplePager
                    class="border-t"
                    :prev-url="transfers.prev_page_url"
                    :next-url="transfers.next_page_url"
                    :from="transfers.from"
                    :to="transfers.to"
                    noun="transferencias"
                />
            </section>
        </div>

        <FormSheet
            v-if="canManage"
            v-model:open="sheetOpen"
            wide
            title="Nueva transferencia"
            description="Elige a qué sucursal va y escanea o busca cada producto."
        >
            <form
                id="transfer-form"
                class="space-y-6"
                novalidate
                @submit.prevent="send"
            >
                <div class="grid gap-4 sm:grid-cols-2">
                    <FieldBlock
                        v-if="isGlobal"
                        label="Sale de"
                        for="from_branch_id"
                        :error="form.errors.from_branch_id"
                    >
                        <select
                            id="from_branch_id"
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
                    </FieldBlock>
                    <FieldBlock
                        label="Va hacia"
                        for="to_branch_id"
                        :error="form.errors.to_branch_id"
                    >
                        <select
                            id="to_branch_id"
                            v-model="form.to_branch_id"
                            required
                            :aria-invalid="
                                !!form.errors.to_branch_id || undefined
                            "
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
                    </FieldBlock>
                </div>

                <p
                    v-if="form.from_branch_id && form.to_branch_id"
                    class="flex flex-wrap items-center gap-1.5 text-sm"
                    aria-live="polite"
                >
                    <BranchChip
                        :name="branchName(form.from_branch_id)"
                        :ink="inkOf(form.from_branch_id)"
                    />
                    <ArrowRight
                        aria-hidden="true"
                        class="size-4 text-muted-foreground"
                    />
                    <span class="sr-only">hacia</span>
                    <BranchChip
                        :name="branchName(form.to_branch_id)"
                        :ink="inkOf(form.to_branch_id)"
                    />
                </p>

                <div class="grid gap-1.5">
                    <span :class="labelClass">Agregar producto</span>
                    <ProductPicker
                        v-model="pickedId"
                        :invalid="!!errors.items"
                        @pick="addLine"
                    />
                    <p class="text-sm text-muted-foreground">
                        Con el lector: escanea y se agrega. Escanear otra vez
                        suma una unidad.
                    </p>
                </div>

                <div class="rounded-md border">
                    <p
                        class="flex justify-between border-b bg-muted/60 px-3 py-2 text-xs font-semibold text-muted-foreground"
                    >
                        <span>Productos ({{ lines.length }})</span>
                        <span class="tabular-nums"
                            >{{ formatInteger(totalUnits) }} unidades</span
                        >
                    </p>
                    <p
                        v-if="lines.length === 0"
                        class="px-3 py-4 text-sm text-muted-foreground"
                    >
                        Todavía no agregas productos.
                    </p>
                    <ul v-else class="divide-y">
                        <li
                            v-for="line in lines"
                            :key="line.product.id"
                            class="flex items-center gap-3 px-3 py-1.5"
                        >
                            <span class="min-w-0 flex-1">
                                <span
                                    class="block truncate text-sm font-medium"
                                    >{{ line.product.name }}</span
                                >
                                <span
                                    class="block text-xs text-muted-foreground tabular-nums"
                                    >{{ line.product.code }} · hay
                                    {{
                                        formatInteger(line.product.stock)
                                    }}</span
                                >
                            </span>
                            <input
                                v-model.number="line.quantity"
                                type="number"
                                inputmode="numeric"
                                min="1"
                                :aria-label="`Cantidad de ${line.product.name}`"
                                :class="[
                                    fieldClass,
                                    'w-24 text-right tabular-nums',
                                ]"
                            />
                            <Button
                                type="button"
                                variant="ghost"
                                class="size-11 shrink-0 text-destructive hover:bg-destructive/10 hover:text-destructive"
                                :aria-label="`Quitar ${line.product.name}`"
                                @click="removeLine(line.product.id)"
                            >
                                <Trash2 aria-hidden="true" />
                            </Button>
                        </li>
                    </ul>
                </div>
                <InputError :message="errors.items" />
                <InputError
                    v-for="message in itemErrors"
                    :key="message"
                    :message="message"
                />

                <FieldBlock
                    label="Nota"
                    for="notes"
                    optional
                    :error="form.errors.notes"
                >
                    <input
                        id="notes"
                        v-model="form.notes"
                        type="text"
                        maxlength="500"
                        placeholder="Ej.: reposición para el fin de semana"
                        :class="fieldClass"
                    />
                </FieldBlock>
            </form>

            <template #footer>
                <Button
                    type="button"
                    variant="outline"
                    :class="touchButton"
                    @click="sheetOpen = false"
                >
                    Cancelar
                </Button>
                <Button
                    type="submit"
                    form="transfer-form"
                    :class="touchButton"
                    :disabled="form.processing || lines.length === 0"
                >
                    <span
                        v-if="form.processing"
                        aria-hidden="true"
                        class="size-4 animate-spin rounded-full border-2 border-current border-t-transparent"
                    />
                    <Truck v-else aria-hidden="true" />
                    Enviar transferencia
                </Button>
            </template>
        </FormSheet>
    </AppLayout>
</template>
