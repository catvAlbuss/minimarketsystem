<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { Receipt, FileText, Download, ArrowLeft } from 'lucide-vue-next';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import AppLayout from '@/layouts/app/AppSidebarLayout.vue';

defineProps<{
    invoices: {
        data: Array<any>;
        links: Array<any>;
        meta: any;
    };
}>();

const formatDate = (date: string) => {
    return new Date(date).toLocaleDateString('es-PE', {
        day: '2-digit',
        month: 'long',
        year: 'numeric',
    });
};

const formatDateTime = (date: string) => {
    return new Date(date).toLocaleDateString('es-PE', {
        day: '2-digit',
        month: 'long',
        year: 'numeric',
        hour: '2-digit',
        minute: '2-digit',
    });
};

const getVoucherType = (voucher: string) => {
    const types: Record<string, string> = {
        ticket: 'Boleta',
        invoice: 'Factura',
        receipt: 'Recibo',
    };
    return types[voucher] || voucher;
};

type BadgeVariant = 'default' | 'secondary' | 'destructive' | 'outline';

const getStatusVariant = (status: string): BadgeVariant => {
    const variants: Record<string, BadgeVariant> = {
        completed: 'default',
        delivered: 'default',
        processing: 'outline',
        pending: 'secondary',
        pending_activation: 'secondary',
        rejected: 'destructive',
        expired: 'outline',
    };
    return variants[status] || 'secondary';
};
</script>

<template>
    <Head title="Mis Facturas" />

    <AppLayout
        :breadcrumbs="[
            { title: 'Dashboard', href: '/dashboard' },
            { title: 'Mis Facturas', href: '/my-invoices' },
        ]"
    >
        <div class="space-y-6 p-6">
            <!-- Header -->
            <div class="flex items-center gap-4">
                <Link href="/dashboard">
                    <Button variant="ghost" size="icon">
                        <ArrowLeft class="h-4 w-4" />
                    </Button>
                </Link>
                <div>
                    <h1 class="text-2xl font-bold">Mis Facturas</h1>
                    <p class="text-muted-foreground">
                        Comprobantes de tus compras
                    </p>
                </div>
            </div>

            <!-- No invoices -->
            <div v-if="invoices.data.length === 0" class="py-12 text-center">
                <FileText class="mx-auto h-12 w-12 text-muted-foreground/50" />
                <h3 class="mt-4 text-lg font-medium">No tienes facturas aún</h3>
                <p class="mt-2 text-muted-foreground">
                    Tus comprobantes aparecerán aquí después de realizar una
                    compra
                </p>
                <Link href="/products">
                    <Button class="mt-4">Ver productos</Button>
                </Link>
            </div>

            <!-- Invoices List -->
            <div v-else class="grid gap-4">
                <Card v-for="invoice in invoices.data" :key="invoice.id">
                    <CardHeader class="pb-4">
                        <div
                            class="flex flex-wrap items-center justify-between gap-2"
                        >
                            <div class="flex items-center gap-3">
                                <div class="rounded-full bg-primary/10 p-2">
                                    <Receipt class="h-5 w-5 text-primary" />
                                </div>
                                <div>
                                    <CardTitle class="text-base">{{
                                        invoice.voucher_number
                                    }}</CardTitle>
                                    <p class="text-sm text-muted-foreground">
                                        {{ getVoucherType(invoice.voucher) }} -
                                        {{ formatDate(invoice.created_at) }}
                                    </p>
                                </div>
                            </div>
                            <Badge :variant="getStatusVariant(invoice.status)">
                                {{
                                    invoice.status === 'completed' ||
                                    invoice.status === 'delivered'
                                        ? 'Pagado'
                                        : 'Pendiente'
                                }}
                            </Badge>
                        </div>
                    </CardHeader>

                    <CardContent class="space-y-4">
                        <!-- Invoice Details -->
                        <div class="grid gap-2 text-sm">
                            <div class="flex justify-between">
                                <span class="text-muted-foreground"
                                    >Fecha de emisión:</span
                                >
                                <span>{{
                                    formatDateTime(invoice.created_at)
                                }}</span>
                            </div>
                            <div class="flex justify-between">
                                <span class="text-muted-foreground"
                                    >Tipo de comprobante:</span
                                >
                                <span>{{
                                    getVoucherType(invoice.voucher)
                                }}</span>
                            </div>
                            <div class="flex justify-between">
                                <span class="text-muted-foreground"
                                    >Método de pago:</span
                                >
                                <span class="capitalize">{{
                                    invoice.payment_method
                                }}</span>
                            </div>
                            <div class="flex justify-between">
                                <span class="text-muted-foreground"
                                    >Total de items:</span
                                >
                                <span
                                    >{{
                                        invoice.sale_details?.length || 0
                                    }}
                                    productos</span
                                >
                            </div>
                        </div>

                        <!-- Products Summary -->
                        <div class="space-y-2 rounded-lg bg-muted/50 p-3">
                            <p class="text-sm font-medium">
                                Resumen de productos
                            </p>
                            <div
                                v-for="detail in invoice.sale_details?.slice(
                                    0,
                                    3,
                                )"
                                :key="detail.id"
                                class="flex justify-between text-sm"
                            >
                                <span class="truncate">{{
                                    detail.product?.name
                                }}</span>
                                <span class="text-muted-foreground"
                                    >x{{ detail.quantity }}</span
                                >
                            </div>
                            <p
                                v-if="(invoice.sale_details?.length || 0) > 3"
                                class="text-xs text-muted-foreground"
                            >
                                +{{ invoice.sale_details.length - 3 }} productos
                                más
                            </p>
                        </div>

                        <div
                            class="flex items-center justify-between border-t pt-4"
                        >
                            <span class="font-medium">Total pagado:</span>
                            <span class="text-xl font-bold"
                                >S/
                                {{ parseFloat(invoice.total).toFixed(2) }}</span
                            >
                        </div>

                        <div class="flex gap-2">
                            <Link :href="`/sales/${invoice.id}`" class="flex-1">
                                <Button
                                    variant="outline"
                                    size="sm"
                                    class="w-full"
                                >
                                    <Receipt class="mr-2 h-4 w-4" />
                                    Ver detalle
                                </Button>
                            </Link>
                            <Link
                                :href="`/sales/${invoice.id}/print`"
                                class="flex-1"
                            >
                                <Button
                                    variant="secondary"
                                    size="sm"
                                    class="w-full"
                                >
                                    <Download class="mr-2 h-4 w-4" />
                                    Descargar
                                </Button>
                            </Link>
                        </div>
                    </CardContent>
                </Card>
            </div>

            <!-- Pagination -->
            <div
                v-if="invoices.meta && invoices.meta.last_page > 1"
                class="flex justify-center gap-2"
            >
                <Link
                    v-for="link in invoices.links"
                    :key="link.label"
                    :href="link.url || '#'"
                >
                    <Button
                        :variant="link.active ? 'default' : 'outline'"
                        size="sm"
                        :disabled="!link.url"
                    >
                        <!-- Etiquetas del paginador de Laravel (&laquo; Anterior…), generadas por el servidor -->
                        <span v-html="link.label" />
                    </Button>
                </Link>
            </div>
        </div>
    </AppLayout>
</template>
