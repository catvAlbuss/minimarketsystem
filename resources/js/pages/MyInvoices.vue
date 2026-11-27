<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import { FileText } from 'lucide-vue-next';
import SaleController from '@/actions/App/Http/Controllers/SaleController';
import RoutePlate from '@/components/hyper/RoutePlate.vue';
import EmptyRows from '@/components/people/EmptyRows.vue';
import OrderRow from '@/components/people/OrderRow.vue';
import type { CustomerOrderPage } from '@/components/people/orderTypes';
import SimplePager from '@/components/SimplePager.vue';
import AppLayout from '@/layouts/app/AppSidebarLayout.vue';
import { dashboard } from '@/routes';

defineProps<{
    invoices: CustomerOrderPage;
}>();
</script>

<template>
    <Head title="Mis comprobantes" />

    <AppLayout
        :breadcrumbs="[
            { title: 'Mi cuenta', href: dashboard.url() },
            {
                title: 'Mis comprobantes',
                href: SaleController.myInvoices.url(),
            },
        ]"
    >
        <div class="space-y-6">
            <RoutePlate
                as="h1"
                title="Mis comprobantes"
                subtitle="Boletas y facturas de tus compras. Si necesitas una copia impresa, pídela en la tienda con el número."
            />

            <section
                aria-label="Comprobantes"
                class="animate-rise overflow-hidden rounded-lg border border-border bg-card"
            >
                <EmptyRows
                    v-if="invoices.data.length === 0"
                    :icon="FileText"
                    title="Aún no tienes comprobantes"
                    text="Cada compra genera su boleta o factura y aparecerá aquí."
                />
                <template v-else>
                    <OrderRow
                        v-for="invoice in invoices.data"
                        :key="invoice.id"
                        :order="invoice"
                        show-voucher
                    />
                    <SimplePager
                        class="border-t border-border"
                        :prev-url="invoices.prev_page_url ?? null"
                        :next-url="invoices.next_page_url ?? null"
                    />
                </template>
            </section>
        </div>
    </AppLayout>
</template>
