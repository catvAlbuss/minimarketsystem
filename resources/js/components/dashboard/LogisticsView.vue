<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { ArrowLeftRight, Boxes, PackageX } from 'lucide-vue-next';
import BranchChip from '@/components/hyper/BranchChip.vue';
import RoutePlate from '@/components/hyper/RoutePlate.vue';
import { formatMoney } from '@/lib/format';
import { routeInk } from '@/lib/routeColors';

export type LogisticsData = {
    low_stock: {
        id: number;
        name: string;
        code: string;
        quantity: number;
        branch_id: number;
    }[];
    in_transit: {
        id: number;
        code: string;
        from_branch_id: number;
        to_branch_id: number;
        sent_at: string;
        items_count: number;
        from_branch: { name: string } | null;
        to_branch: { name: string } | null;
    }[];
    pending_buys: {
        id: number;
        voucher_number: string;
        total: string;
        created_at: string;
        provider: { company_name: string } | null;
    }[];
};

const props = defineProps<{
    data: LogisticsData;
    branches: { id: number; name: string }[];
    userName: string;
}>();

const branchIds = props.branches.map((branch) => branch.id);
const branchName = (id: number) =>
    props.branches.find((branch) => branch.id === id)?.name ?? '';
</script>

<template>
    <div class="space-y-8">
        <RoutePlate
            as="h1"
            :title="`Hola, ${userName}`"
            subtitle="Lo que falta, lo que viene y lo que hay que recibir."
        />

        <div class="grid gap-8 xl:grid-cols-3">
            <section class="space-y-3 xl:col-span-2">
                <RoutePlate
                    title="Por reponer"
                    :subtitle="`${data.low_stock.length} productos en su mínimo o por debajo`"
                >
                    <Link
                        href="/buys"
                        class="inline-flex min-h-11 items-center gap-2 rounded-lg bg-brand px-4 font-semibold text-brand-foreground"
                    >
                        <Boxes class="size-5" /> Pedir al proveedor
                    </Link>
                </RoutePlate>
                <p
                    v-if="data.low_stock.length === 0"
                    class="rounded-lg border border-dashed p-6 text-center text-muted-foreground"
                >
                    Todo el stock está bien.
                </p>
                <ul v-else class="divide-y rounded-lg border bg-card">
                    <li
                        v-for="item in data.low_stock"
                        :key="`${item.branch_id}-${item.id}`"
                        class="flex items-center justify-between gap-3 px-4 py-3"
                    >
                        <span class="min-w-0">
                            <span class="block truncate font-semibold">{{
                                item.name
                            }}</span>
                            <BranchChip
                                class="mt-1"
                                :name="branchName(item.branch_id)"
                                :ink="routeInk(item.branch_id, branchIds)"
                            />
                        </span>
                        <span
                            class="figure-poster shrink-0 text-3xl"
                            :class="
                                item.quantity <= 0
                                    ? 'text-destructive'
                                    : 'text-warning'
                            "
                        >
                            <PackageX
                                v-if="item.quantity <= 0"
                                class="mr-1 inline size-6 align-[-0.15em]"
                            />{{ item.quantity }}
                        </span>
                    </li>
                </ul>
            </section>

            <div class="space-y-8">
                <section class="space-y-3">
                    <RoutePlate
                        title="En camino"
                        subtitle="Transferencias entre sedes"
                    />
                    <p
                        v-if="data.in_transit.length === 0"
                        class="rounded-lg border border-dashed p-6 text-center text-muted-foreground"
                    >
                        Nada en tránsito.
                    </p>
                    <ul v-else class="space-y-2">
                        <li
                            v-for="transfer in data.in_transit"
                            :key="transfer.id"
                        >
                            <Link
                                href="/inventory/transfers"
                                class="flex items-center gap-2 rounded-lg border bg-card p-3 hover:bg-accent"
                            >
                                <BranchChip
                                    :name="transfer.from_branch?.name ?? ''"
                                    :ink="
                                        routeInk(
                                            transfer.from_branch_id,
                                            branchIds,
                                        )
                                    "
                                />
                                <ArrowLeftRight
                                    class="size-4 text-muted-foreground"
                                />
                                <BranchChip
                                    :name="transfer.to_branch?.name ?? ''"
                                    :ink="
                                        routeInk(
                                            transfer.to_branch_id,
                                            branchIds,
                                        )
                                    "
                                />
                                <span
                                    class="ml-auto text-sm text-muted-foreground"
                                    >{{ transfer.items_count }} prod.</span
                                >
                            </Link>
                        </li>
                    </ul>
                </section>

                <section class="space-y-3">
                    <RoutePlate title="Compras por recibir" />
                    <p
                        v-if="data.pending_buys.length === 0"
                        class="rounded-lg border border-dashed p-6 text-center text-muted-foreground"
                    >
                        No hay compras pendientes.
                    </p>
                    <ul v-else class="divide-y rounded-lg border bg-card">
                        <li
                            v-for="buy in data.pending_buys"
                            :key="buy.id"
                            class="flex items-center justify-between gap-3 px-4 py-3"
                        >
                            <span class="min-w-0 truncate font-semibold">{{
                                buy.provider?.company_name ?? 'Proveedor'
                            }}</span>
                            <span class="tabular shrink-0">{{
                                formatMoney(buy.total)
                            }}</span>
                        </li>
                    </ul>
                </section>
            </div>
        </div>
    </div>
</template>
