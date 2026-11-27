<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import {
    Truck,
    MapPin,
    Package,
    Clock,
    CheckCircle,
    ArrowLeft,
    Home,
} from 'lucide-vue-next';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Progress } from '@/components/ui/progress';
import AppLayout from '@/layouts/app/AppSidebarLayout.vue';

defineProps<{
    deliveries: Array<any>;
}>();

const formatDate = (date: string) => {
    return new Date(date).toLocaleDateString('es-PE', {
        day: '2-digit',
        month: 'long',
        year: 'numeric',
        hour: '2-digit',
        minute: '2-digit',
    });
};

const getStatusProgress = (status: string) => {
    const statuses: Record<string, number> = {
        pending: 10,
        processing: 30,
        shipped: 60,
        in_transit: 80,
        out_for_delivery: 90,
        delivered: 100,
    };
    return statuses[status] || 0;
};

const getStatusLabel = (status: string) => {
    const labels: Record<string, string> = {
        pending: 'Pendiente',
        processing: 'Procesando',
        shipped: 'Enviado',
        in_transit: 'En tránsito',
        out_for_delivery: 'En ruta de entrega',
        delivered: 'Entregado',
        rejected: 'Rechazado',
        expired: 'Expirado',
    };
    return labels[status] || status;
};

type BadgeVariant = 'default' | 'secondary' | 'destructive' | 'outline';

const getStatusVariant = (status: string): BadgeVariant => {
    const variants: Record<string, BadgeVariant> = {
        pending: 'secondary',
        processing: 'outline',
        shipped: 'default',
        in_transit: 'default',
        out_for_delivery: 'default',
        delivered: 'default',
    };
    return variants[status] || 'secondary';
};
</script>

<template>
    <Head title="Mis Envíos" />

    <AppLayout
        :breadcrumbs="[
            { title: 'Dashboard', href: '/dashboard' },
            { title: 'Mis Envíos', href: '/my-deliveries' },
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
                    <h1 class="text-2xl font-bold">Mis Envíos</h1>
                    <p class="text-muted-foreground">
                        Seguimiento de tus entregas a domicilio
                    </p>
                </div>
            </div>

            <!-- No deliveries -->
            <div v-if="deliveries.length === 0" class="py-12 text-center">
                <div class="relative mx-auto mb-4 h-24 w-24">
                    <Truck class="mx-auto h-12 w-12 text-muted-foreground/50" />
                </div>
                <h3 class="text-lg font-medium">No tienes envíos activos</h3>
                <p class="mt-2 text-muted-foreground">
                    Tus pedidos con delivery aparecerán aquí
                </p>
                <Link href="/products">
                    <Button class="mt-4">Ir a comprar</Button>
                </Link>
            </div>

            <!-- Deliveries List -->
            <div v-else class="grid gap-6">
                <Card
                    v-for="delivery in deliveries"
                    :key="delivery.id"
                    class="overflow-hidden"
                >
                    <CardHeader class="pb-4">
                        <div
                            class="flex flex-wrap items-center justify-between gap-2"
                        >
                            <div class="flex items-center gap-3">
                                <div class="rounded-full bg-primary/10 p-2">
                                    <Truck class="h-5 w-5 text-primary" />
                                </div>
                                <div>
                                    <CardTitle class="text-base">{{
                                        delivery.voucher_number
                                    }}</CardTitle>
                                    <p class="text-sm text-muted-foreground">
                                        {{ formatDate(delivery.created_at) }}
                                    </p>
                                </div>
                            </div>
                            <Badge :variant="getStatusVariant(delivery.status)">
                                {{ getStatusLabel(delivery.status) }}
                            </Badge>
                        </div>
                    </CardHeader>

                    <CardContent class="space-y-6">
                        <!-- Animated Progress -->
                        <div class="space-y-2">
                            <div class="flex justify-between text-sm">
                                <span class="text-muted-foreground"
                                    >Progreso de entrega</span
                                >
                                <span class="font-medium"
                                    >{{
                                        getStatusProgress(delivery.status)
                                    }}%</span
                                >
                            </div>
                            <Progress
                                :model-value="
                                    getStatusProgress(delivery.status)
                                "
                                class="h-2"
                            />
                        </div>

                        <!-- Delivery Timeline -->
                        <div class="relative">
                            <div
                                class="absolute top-0 bottom-0 left-4 w-0.5 bg-border"
                            ></div>

                            <div class="space-y-4">
                                <!-- Step 1: Confirmed -->
                                <div class="relative flex items-start gap-4">
                                    <div
                                        class="z-10 flex h-8 w-8 items-center justify-center rounded-full bg-primary"
                                    >
                                        <CheckCircle
                                            class="h-4 w-4 text-primary-foreground"
                                        />
                                    </div>
                                    <div>
                                        <p class="font-medium">
                                            Pedido confirmado
                                        </p>
                                        <p
                                            class="text-sm text-muted-foreground"
                                        >
                                            Tu pedido ha sido recibido
                                        </p>
                                    </div>
                                </div>

                                <!-- Step 2: Processing -->
                                <div class="relative flex items-start gap-4">
                                    <div
                                        :class="[
                                            'z-10 flex h-8 w-8 items-center justify-center rounded-full',
                                            getStatusProgress(
                                                delivery.status,
                                            ) >= 30
                                                ? 'bg-primary'
                                                : 'bg-muted',
                                        ]"
                                    >
                                        <Package
                                            :class="[
                                                'h-4 w-4',
                                                getStatusProgress(
                                                    delivery.status,
                                                ) >= 30
                                                    ? 'text-primary-foreground'
                                                    : 'text-muted-foreground',
                                            ]"
                                        />
                                    </div>
                                    <div>
                                        <p
                                            :class="[
                                                'font-medium',
                                                getStatusProgress(
                                                    delivery.status,
                                                ) >= 30
                                                    ? ''
                                                    : 'text-muted-foreground',
                                            ]"
                                        >
                                            Preparando pedido
                                        </p>
                                        <p
                                            class="text-sm text-muted-foreground"
                                        >
                                            Empaquetando tus productos
                                        </p>
                                    </div>
                                </div>

                                <!-- Step 3: Shipped -->
                                <div class="relative flex items-start gap-4">
                                    <div
                                        :class="[
                                            'z-10 flex h-8 w-8 items-center justify-center rounded-full',
                                            getStatusProgress(
                                                delivery.status,
                                            ) >= 60
                                                ? 'bg-primary'
                                                : 'bg-muted',
                                        ]"
                                    >
                                        <Truck
                                            :class="[
                                                'h-4 w-4',
                                                getStatusProgress(
                                                    delivery.status,
                                                ) >= 60
                                                    ? 'text-primary-foreground'
                                                    : 'text-muted-foreground',
                                            ]"
                                        />
                                    </div>
                                    <div>
                                        <p
                                            :class="[
                                                'font-medium',
                                                getStatusProgress(
                                                    delivery.status,
                                                ) >= 60
                                                    ? ''
                                                    : 'text-muted-foreground',
                                            ]"
                                        >
                                            En camino
                                        </p>
                                        <p
                                            class="text-sm text-muted-foreground"
                                        >
                                            Tu pedido está en ruta
                                        </p>
                                    </div>
                                </div>

                                <!-- Step 4: Delivered -->
                                <div class="relative flex items-start gap-4">
                                    <div
                                        :class="[
                                            'z-10 flex h-8 w-8 items-center justify-center rounded-full',
                                            getStatusProgress(
                                                delivery.status,
                                            ) >= 100
                                                ? 'bg-primary'
                                                : 'bg-muted',
                                        ]"
                                    >
                                        <Home
                                            :class="[
                                                'h-4 w-4',
                                                getStatusProgress(
                                                    delivery.status,
                                                ) >= 100
                                                    ? 'text-primary-foreground'
                                                    : 'text-muted-foreground',
                                            ]"
                                        />
                                    </div>
                                    <div>
                                        <p
                                            :class="[
                                                'font-medium',
                                                getStatusProgress(
                                                    delivery.status,
                                                ) >= 100
                                                    ? ''
                                                    : 'text-muted-foreground',
                                            ]"
                                        >
                                            Entregado
                                        </p>
                                        <p
                                            class="text-sm text-muted-foreground"
                                        >
                                            {{
                                                delivery.delivered_at
                                                    ? formatDate(
                                                          delivery.delivered_at,
                                                      )
                                                    : 'Esperando entrega...'
                                            }}
                                        </p>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- Delivery Info -->
                        <div class="space-y-3 rounded-lg bg-muted p-4">
                            <div class="flex items-start gap-3">
                                <MapPin
                                    class="mt-0.5 h-5 w-5 text-muted-foreground"
                                />
                                <div>
                                    <p class="font-medium">
                                        Dirección de entrega
                                    </p>
                                    <p class="text-sm text-muted-foreground">
                                        {{ delivery.customer_address }}
                                    </p>
                                </div>
                            </div>

                            <div
                                v-if="delivery.delivery_distance"
                                class="flex items-center gap-3"
                            >
                                <Clock class="h-5 w-5 text-muted-foreground" />
                                <div>
                                    <p class="font-medium">Distancia</p>
                                    <p class="text-sm text-muted-foreground">
                                        {{ delivery.delivery_distance }} km
                                    </p>
                                </div>
                            </div>

                            <div class="flex items-center gap-3">
                                <Truck class="h-5 w-5 text-muted-foreground" />
                                <div>
                                    <p class="font-medium">Costo de envío</p>
                                    <p class="text-sm text-muted-foreground">
                                        S/
                                        {{
                                            parseFloat(
                                                delivery.delivery_fee || 0,
                                            ).toFixed(2)
                                        }}
                                    </p>
                                </div>
                            </div>
                        </div>

                        <!-- Products Summary -->
                        <div>
                            <p class="mb-3 font-medium">
                                Productos en este envío
                            </p>
                            <div class="space-y-2">
                                <div
                                    v-for="detail in delivery.sale_details"
                                    :key="detail.id"
                                    class="flex items-center gap-3 rounded bg-muted/50 p-2"
                                >
                                    <Package
                                        class="h-4 w-4 text-muted-foreground"
                                    />
                                    <span class="flex-1">{{
                                        detail.product?.name
                                    }}</span>
                                    <span class="text-sm text-muted-foreground"
                                        >x{{ detail.quantity }}</span
                                    >
                                </div>
                            </div>
                        </div>

                        <!-- Total -->
                        <div
                            class="flex items-center justify-between border-t pt-4"
                        >
                            <span class="text-muted-foreground"
                                >Total del pedido</span
                            >
                            <span class="text-xl font-bold"
                                >S/
                                {{
                                    parseFloat(delivery.total).toFixed(2)
                                }}</span
                            >
                        </div>
                    </CardContent>
                </Card>
            </div>
        </div>
    </AppLayout>
</template>
