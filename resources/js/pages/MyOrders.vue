<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import AppLayout from '@/layouts/app/AppSidebarLayout.vue';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Button } from '@/components/ui/button';
import { Badge } from '@/components/ui/badge';
import { Package, Truck, Receipt, ShoppingBag, MapPin, Clock, CheckCircle, ArrowLeft } from 'lucide-vue-next';

const props = defineProps<{
    orders: {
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
        hour: '2-digit',
        minute: '2-digit'
    });
};

const getPaymentMethodLabel = (method: string) => {
    const methods: Record<string, string> = {
        'cash': 'Efectivo',
        'card': 'Tarjeta',
        'yape': 'Yape',
        'plin': 'Plin'
    };
    return methods[method] || method;
};

type BadgeVariant = 'default' | 'secondary' | 'destructive' | 'outline';

const getStatusBadge = (status: string, deliveryType: string): { variant: BadgeVariant; label: string } => {
    if (status === 'completed') {
        return deliveryType === 'delivery' 
            ? { variant: 'default', label: 'Enviado' }
            : { variant: 'default', label: 'Completado' };
    }
    if (status === 'pending_activation') {
        return { variant: 'secondary', label: 'Pendiente de pago' };
    }
    if (status === 'processing') {
        return { variant: 'outline', label: 'Procesando' };
    }
    if (status === 'shipped') {
        return { variant: 'default', label: 'En camino' };
    }
    if (status === 'delivered') {
        return { variant: 'default', label: 'Entregado' };
    }
    return { variant: 'secondary', label: status };
};
</script>

<template>
    <Head title="Mis Pedidos" />
    
    <AppLayout :breadcrumbs="[
        { title: 'Dashboard', href: '/dashboard' },
        { title: 'Mis Pedidos', href: '/my-orders' }
    ]">
        <div class="p-6 space-y-6">
            <!-- Header -->
            <div class="flex items-center gap-4">
                <Link href="/dashboard">
                    <Button variant="ghost" size="icon">
                        <ArrowLeft class="h-4 w-4" />
                    </Button>
                </Link>
                <div>
                    <h1 class="text-2xl font-bold">Mis Pedidos</h1>
                    <p class="text-muted-foreground">Historial de todas tus compras</p>
                </div>
            </div>

            <!-- No orders -->
            <div v-if="orders.data.length === 0" class="text-center py-12">
                <ShoppingBag class="mx-auto h-12 w-12 text-muted-foreground/50" />
                <h3 class="mt-4 text-lg font-medium">No tienes pedidos aún</h3>
                <p class="text-muted-foreground mt-2">Realiza tu primera compra y aparecerá aquí</p>
                <Link href="/products">
                    <Button class="mt-4">Ver productos</Button>
                </Link>
            </div>

            <!-- Orders List -->
            <div v-else class="grid gap-4">
                <Card v-for="order in orders.data" :key="order.id">
                    <CardHeader class="pb-4">
                        <div class="flex items-center justify-between flex-wrap gap-2">
                            <div class="flex items-center gap-3">
                                <div class="p-2 bg-primary/10 rounded-full">
                                    <Receipt class="h-5 w-5 text-primary" />
                                </div>
                                <div>
                                    <CardTitle class="text-base">{{ order.voucher_number }}</CardTitle>
                                    <p class="text-sm text-muted-foreground">
                                        {{ formatDate(order.created_at) }}
                                    </p>
                                </div>
                            </div>
                            <div class="flex items-center gap-2">
                                <Badge :variant="getStatusBadge(order.status, order.delivery_type).variant">
                                    {{ getStatusBadge(order.status, order.delivery_type).label }}
                                </Badge>
                            </div>
                        </div>
                    </CardHeader>

                    <CardContent class="space-y-4">
                        <!-- Products -->
                        <div class="space-y-2">
                            <div 
                                v-for="detail in order.sale_details" 
                                :key="detail.id"
                                class="flex items-center gap-3 p-2 bg-muted/50 rounded"
                            >
                                <Package class="h-4 w-4 text-muted-foreground" />
                                <span class="flex-1">{{ detail.product?.name }}</span>
                                <span class="text-sm text-muted-foreground">x{{ detail.quantity }}</span>
                                <span class="font-medium">S/ {{ parseFloat(detail.sub_total).toFixed(2) }}</span>
                            </div>
                        </div>

                        <div class="border-t pt-4 space-y-2">
                            <div class="flex justify-between text-sm">
                                <span class="text-muted-foreground">Método de pago:</span>
                                <span class="capitalize">{{ getPaymentMethodLabel(order.payment_method) }}</span>
                            </div>

                            <div v-if="order.delivery_type === 'delivery'" class="flex items-start gap-2">
                                <MapPin class="h-4 w-4 text-muted-foreground mt-0.5" />
                                <span class="text-sm">{{ order.customer_address || 'Dirección de entrega' }}</span>
                            </div>
                            <div v-else class="flex items-center gap-2 text-sm text-muted-foreground">
                                <CheckCircle class="h-4 w-4" />
                                <span>Recojo en tienda</span>
                            </div>

                            <div class="flex justify-between items-center pt-2 border-t">
                                <span class="font-medium">Total:</span>
                                <span class="text-xl font-bold">S/ {{ parseFloat(order.total).toFixed(2) }}</span>
                            </div>
                        </div>

                        <div class="flex gap-2">
                            <Link :href="`/sales/${order.id}`" class="flex-1">
                                <Button variant="outline" size="sm" class="w-full">
                                    <Receipt class="h-4 w-4 mr-2" />
                                    Ver comprobante
                                </Button>
                            </Link>
                            <Link v-if="order.delivery_type === 'delivery' && order.status !== 'delivered'" href="/my-deliveries" class="flex-1">
                                <Button variant="secondary" size="sm" class="w-full">
                                    <Truck class="h-4 w-4 mr-2" />
                                    Seguir envío
                                </Button>
                            </Link>
                        </div>
                    </CardContent>
                </Card>
            </div>

            <!-- Pagination -->
            <div v-if="orders.meta && orders.meta.last_page > 1" class="flex justify-center gap-2">
                <Link 
                    v-for="link in orders.links" 
                    :key="link.label" 
                    :href="link.url || '#'">
                    <Button 
                        :variant="link.active ? 'default' : 'outline'" 
                        size="sm"
                        :disabled="!link.url"
                        v-html="link.label"
                    />
                </Link>
            </div>
        </div>
    </AppLayout>
</template>
