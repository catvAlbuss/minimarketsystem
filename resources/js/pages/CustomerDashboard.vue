<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import {
    Package,
    Truck,
    Receipt,
    ShoppingBag,
    MapPin,
    Clock,
    CheckCircle,
} from 'lucide-vue-next';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import AppLayout from '@/layouts/app/AppSidebarLayout.vue';

defineProps<{
    myOrders: Array<any>;
    ordersCount: number;
    totalSpent: number;
    pendingDeliveries: number;
    roleLabel: string;
    userRole: string;
}>();

type BadgeVariant = 'default' | 'secondary' | 'destructive' | 'outline';

const getStatusBadge = (
    status: string,
    deliveryType: string,
): { variant: BadgeVariant; label: string; icon: any } => {
    if (status === 'completed') {
        return deliveryType === 'delivery'
            ? { variant: 'default', label: 'Enviado', icon: Truck }
            : { variant: 'default', label: 'Completado', icon: CheckCircle };
    }
    if (status === 'pending_activation') {
        return {
            variant: 'secondary',
            label: 'Pendiente de pago',
            icon: Clock,
        };
    }
    if (status === 'processing') {
        return { variant: 'outline', label: 'Procesando', icon: Package };
    }
    if (status === 'shipped') {
        return { variant: 'default', label: 'En camino', icon: Truck };
    }
    if (status === 'rejected') {
        return { variant: 'destructive', label: 'Rechazado', icon: Clock };
    }
    if (status === 'expired') {
        return { variant: 'outline', label: 'Expirado', icon: Clock };
    }
    return { variant: 'secondary', label: status, icon: Clock };
};

const getPaymentMethodLabel = (method: string) => {
    const methods: Record<string, string> = {
        cash: 'Efectivo',
        card: 'Tarjeta',
        yape: 'Yape',
        plin: 'Plin',
    };
    return methods[method] || method;
};

const formatDate = (date: string) => {
    return new Date(date).toLocaleDateString('es-PE', {
        day: '2-digit',
        month: 'long',
        year: 'numeric',
        hour: '2-digit',
        minute: '2-digit',
    });
};
</script>

<template>
    <Head title="Mi Dashboard" />

    <AppLayout :breadcrumbs="[{ title: 'Dashboard', href: '/dashboard' }]">
        <div class="space-y-6 p-6">
            <!-- Header -->
            <div class="flex items-center justify-between">
                <div>
                    <h1 class="text-2xl font-bold">Mi Dashboard</h1>
                    <p class="text-muted-foreground">Bienvenido de vuelta</p>
                </div>
                <Badge variant="outline" class="capitalize">{{
                    roleLabel
                }}</Badge>
            </div>

            <!-- Stats Cards -->
            <div class="grid gap-4 md:grid-cols-3">
                <Card>
                    <CardHeader
                        class="flex flex-row items-center justify-between space-y-0 pb-2"
                    >
                        <CardTitle class="text-sm font-medium"
                            >Mis Pedidos</CardTitle
                        >
                        <ShoppingBag class="h-4 w-4 text-muted-foreground" />
                    </CardHeader>
                    <CardContent>
                        <div class="text-2xl font-bold">{{ ordersCount }}</div>
                        <p class="text-xs text-muted-foreground">
                            Total de compras realizadas
                        </p>
                    </CardContent>
                </Card>

                <Card>
                    <CardHeader
                        class="flex flex-row items-center justify-between space-y-0 pb-2"
                    >
                        <CardTitle class="text-sm font-medium"
                            >Total Gastado</CardTitle
                        >
                        <Receipt class="h-4 w-4 text-muted-foreground" />
                    </CardHeader>
                    <CardContent>
                        <div class="text-2xl font-bold">
                            S/ {{ totalSpent.toFixed(2) }}
                        </div>
                        <p class="text-xs text-muted-foreground">
                            En todas tus compras
                        </p>
                    </CardContent>
                </Card>

                <Card>
                    <CardHeader
                        class="flex flex-row items-center justify-between space-y-0 pb-2"
                    >
                        <CardTitle class="text-sm font-medium"
                            >Envíos Pendientes</CardTitle
                        >
                        <Truck class="h-4 w-4 text-muted-foreground" />
                    </CardHeader>
                    <CardContent>
                        <div class="text-2xl font-bold">
                            {{ pendingDeliveries }}
                        </div>
                        <p class="text-xs text-muted-foreground">
                            En proceso de entrega
                        </p>
                    </CardContent>
                </Card>
            </div>

            <!-- Recent Orders -->
            <div class="space-y-4">
                <div class="flex items-center justify-between">
                    <h2 class="text-xl font-semibold">Mis Compras Recientes</h2>
                    <Link href="/my-orders">
                        <Button variant="outline" size="sm"
                            >Ver todas mis compras</Button
                        >
                    </Link>
                </div>

                <div v-if="myOrders.length === 0" class="py-12 text-center">
                    <ShoppingBag
                        class="mx-auto h-12 w-12 text-muted-foreground/50"
                    />
                    <h3 class="mt-4 text-lg font-medium">
                        No tienes compras aún
                    </h3>
                    <p class="text-muted-foreground">
                        Explora nuestro catálogo y realiza tu primera compra
                    </p>
                    <Link href="/products" class="mt-4 inline-block">
                        <Button>Ver productos</Button>
                    </Link>
                </div>

                <div v-else class="grid gap-4 md:grid-cols-2 lg:grid-cols-3">
                    <Card
                        v-for="order in myOrders"
                        :key="order.id"
                        class="overflow-hidden"
                    >
                        <CardHeader class="pb-3">
                            <div class="flex items-center justify-between">
                                <div class="flex items-center gap-2">
                                    <component
                                        :is="
                                            getStatusBadge(
                                                order.status,
                                                order.delivery_type,
                                            ).icon
                                        "
                                        class="h-4 w-4"
                                    />
                                    <Badge
                                        :variant="
                                            getStatusBadge(
                                                order.status,
                                                order.delivery_type,
                                            ).variant
                                        "
                                    >
                                        {{
                                            getStatusBadge(
                                                order.status,
                                                order.delivery_type,
                                            ).label
                                        }}
                                    </Badge>
                                </div>
                                <span class="text-sm text-muted-foreground">
                                    {{ order.voucher_number }}
                                </span>
                            </div>
                        </CardHeader>

                        <CardContent class="space-y-4">
                            <!-- Products -->
                            <div class="space-y-2">
                                <div
                                    v-for="detail in order.sale_details.slice(
                                        0,
                                        3,
                                    )"
                                    :key="detail.id"
                                    class="flex items-center gap-2 text-sm"
                                >
                                    <Package
                                        class="h-4 w-4 text-muted-foreground"
                                    />
                                    <span class="flex-1 truncate">{{
                                        detail.product?.name
                                    }}</span>
                                    <span class="text-muted-foreground"
                                        >x{{ detail.quantity }}</span
                                    >
                                </div>
                                <p
                                    v-if="order.sale_details.length > 3"
                                    class="text-xs text-muted-foreground"
                                >
                                    +{{ order.sale_details.length - 3 }}
                                    productos más
                                </p>
                            </div>

                            <div class="space-y-2 border-t pt-3">
                                <div class="flex justify-between text-sm">
                                    <span class="text-muted-foreground"
                                        >Fecha:</span
                                    >
                                    <span>{{
                                        formatDate(order.created_at)
                                    }}</span>
                                </div>

                                <div class="flex justify-between text-sm">
                                    <span class="text-muted-foreground"
                                        >Pago:</span
                                    >
                                    <span class="capitalize">{{
                                        getPaymentMethodLabel(
                                            order.payment_method,
                                        )
                                    }}</span>
                                </div>

                                <div
                                    v-if="order.delivery_type === 'delivery'"
                                    class="flex items-start gap-2 text-sm"
                                >
                                    <MapPin
                                        class="mt-0.5 h-4 w-4 text-muted-foreground"
                                    />
                                    <span class="text-sm">{{
                                        order.customer_address ||
                                        'Dirección de entrega'
                                    }}</span>
                                </div>
                                <div
                                    v-else
                                    class="flex items-center gap-2 text-sm text-muted-foreground"
                                >
                                    <CheckCircle class="h-4 w-4" />
                                    <span>Recojo en tienda</span>
                                </div>

                                <div
                                    class="flex items-center justify-between border-t pt-2"
                                >
                                    <span class="font-medium">Total:</span>
                                    <span class="text-lg font-bold"
                                        >S/
                                        {{
                                            parseFloat(order.total).toFixed(2)
                                        }}</span
                                    >
                                </div>
                            </div>

                            <div class="flex gap-2">
                                <Link
                                    :href="`/sales/${order.id}`"
                                    class="flex-1"
                                >
                                    <Button
                                        variant="outline"
                                        size="sm"
                                        class="w-full"
                                    >
                                        <Receipt class="mr-2 h-4 w-4" />
                                        Ver comprobante
                                    </Button>
                                </Link>
                                <Link
                                    v-if="order.delivery_type === 'delivery'"
                                    href="/my-deliveries"
                                    class="flex-1"
                                >
                                    <Button
                                        variant="secondary"
                                        size="sm"
                                        class="w-full"
                                    >
                                        <Truck class="mr-2 h-4 w-4" />
                                        Seguir envío
                                    </Button>
                                </Link>
                            </div>
                        </CardContent>
                    </Card>
                </div>
            </div>
        </div>
    </AppLayout>
</template>
