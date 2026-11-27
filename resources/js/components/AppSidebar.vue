<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';
import {
    ArrowLeftRight,
    BadgePercent,
    Boxes,
    ChartColumn,
    ClipboardList,
    FileText,
    Home,
    ListOrdered,
    Package,
    Palette,
    Receipt,
    ScanBarcode,
    ShoppingCart,
    Store,
    Tag,
    Truck,
    UserCog,
    Users,
    Wallet,
} from 'lucide-vue-next';
import type { Component } from 'vue';
import { computed } from 'vue';

import NavUser from '@/components/NavUser.vue';
import {
    Sidebar,
    SidebarContent,
    SidebarFooter,
    SidebarGroup,
    SidebarGroupContent,
    SidebarGroupLabel,
    SidebarHeader,
    SidebarMenu,
    SidebarMenuButton,
    SidebarMenuItem,
    SidebarRail,
    useSidebar,
} from '@/components/ui/sidebar';

/**
 * Menú del panel (letrero de ruta): riel en asfalto con la franja de la marca del minimarket, agrupado
 * por tarea y con iconos acompañados de texto. Muestra solo lo que el servidor permite (permisos de
 * Spatie) y lo que incluye el plan. En el celular es un panel que se cierra al elegir.
 */
const page = usePage();
const { setOpenMobile, isMobile } = useSidebar();

const tenantName = computed(
    () =>
        (page.props.tenant as { name: string } | null)?.name ??
        'Hyper MiniMarket',
);
const initials = computed(() =>
    tenantName.value
        .split(/\s+/)
        .slice(0, 2)
        .map((word) => word.charAt(0))
        .join('')
        .toUpperCase(),
);
const permissions = computed<string[]>(
    () => (page.props.auth.user?.permissions as string[] | undefined) ?? [],
);
const planFeatures = computed<Record<string, boolean>>(
    () =>
        (
            page.props.subscription as {
                features?: Record<string, boolean>;
            } | null
        )?.features ?? {},
);

type Item = {
    title: string;
    href: string;
    icon: Component;
    permission?: string | string[];
    feature?: string;
};
type Group = { label: string; items: Item[] };

const groups: Group[] = [
    {
        label: 'Hoy',
        items: [{ title: 'Inicio', href: '/dashboard', icon: Home }],
    },
    {
        label: 'Vender',
        items: [
            {
                title: 'Punto de venta',
                href: '/sales',
                icon: ScanBarcode,
                permission: 'view sales',
            },
            {
                title: 'Caja',
                href: '/cash',
                icon: Wallet,
                permission: 'create sales',
            },
            {
                title: 'Ventas hechas',
                href: '/sales/history',
                icon: Receipt,
                permission: 'view sales',
            },
        ],
    },
    {
        label: 'Mi cuenta',
        items: [
            {
                title: 'Mis pedidos',
                href: '/my-orders',
                icon: ShoppingCart,
                permission: 'view own orders',
            },
            {
                title: 'Mis comprobantes',
                href: '/my-invoices',
                icon: FileText,
                permission: 'view own invoices',
            },
            {
                title: 'Mis envíos',
                href: '/my-deliveries',
                icon: Truck,
                permission: 'view own orders',
            },
        ],
    },
    {
        label: 'Mercadería',
        items: [
            {
                title: 'Productos',
                href: '/products',
                icon: Package,
                permission: 'view products',
            },
            {
                title: 'Categorías',
                href: '/categories',
                icon: Tag,
                permission: 'view categories',
            },
            {
                title: 'Promociones',
                href: '/promotions',
                icon: BadgePercent,
                permission: 'view promotions',
            },
            {
                title: 'Movimientos (kardex)',
                href: '/inventory/kardex',
                icon: ListOrdered,
                permission: 'view inventory',
            },
            {
                title: 'Transferencias',
                href: '/inventory/transfers',
                icon: ArrowLeftRight,
                permission: 'view inventory',
                feature: 'transfers',
            },
        ],
    },
    {
        label: 'Compras',
        items: [
            {
                title: 'Compras',
                href: '/buys',
                icon: Boxes,
                permission: 'view buys',
            },
            {
                title: 'Detalle de compras',
                href: '/buy_details',
                icon: ClipboardList,
                permission: 'view buys',
            },
        ],
    },
    {
        label: 'Personas',
        items: [
            {
                title: 'Clientes',
                href: '/customers',
                icon: Users,
                permission: 'view customers',
            },
            {
                title: 'Proveedores',
                href: '/providers',
                icon: Truck,
                permission: 'view providers',
            },
            {
                title: 'Personal',
                href: '/users',
                icon: UserCog,
                permission: 'view users',
            },
        ],
    },
    {
        label: 'Negocio',
        items: [
            {
                title: 'Sedes',
                href: '/branches',
                icon: Store,
                permission: 'view branches',
            },
            {
                title: 'Reportes',
                href: '/reports/sales',
                icon: ChartColumn,
                permission: 'view reports',
            },
            {
                title: 'Rendimiento del personal',
                href: '/reports/staff',
                icon: UserCog,
                permission: 'view staff performance',
            },
            {
                title: 'Marca y pagos en línea',
                href: '/settings/branding',
                icon: Palette,
                permission: 'view branches',
            },
        ],
    },
];

const canSee = (item: Item): boolean => {
    if (item.feature && !planFeatures.value[item.feature]) {
        return false;
    }
    if (!item.permission) {
        return true;
    }
    const required = Array.isArray(item.permission)
        ? item.permission
        : [item.permission];

    return required.some((permission) =>
        permissions.value.includes(permission),
    );
};

const visibleGroups = computed(() =>
    groups
        .map((group) => ({ ...group, items: group.items.filter(canSee) }))
        .filter((group) => group.items.length > 0),
);

const path = computed(() => page.url.split('?')[0]);
const isActive = (href: string) =>
    path.value === href ||
    (href !== '/sales' && path.value.startsWith(`${href}/`));

const onNavigate = () => {
    if (isMobile.value) {
        setOpenMobile(false);
    }
};
</script>

<template>
    <Sidebar collapsible="icon" class="border-r-0">
        <SidebarHeader class="gap-0 p-0">
            <!-- Franja de la marca del minimarket, como el color de una ruta -->
            <div aria-hidden="true" class="h-1.5 w-full bg-brand" />
            <SidebarMenu class="p-2">
                <SidebarMenuItem>
                    <SidebarMenuButton
                        size="lg"
                        as-child
                        class="hover:bg-sidebar-accent"
                        :tooltip="tenantName"
                    >
                        <Link href="/dashboard" @click="onNavigate">
                            <span
                                class="grid size-9 shrink-0 place-items-center rounded-md bg-brand text-sm font-bold text-brand-foreground"
                            >
                                {{ initials }}
                            </span>
                            <span class="grid min-w-0 leading-tight">
                                <span
                                    class="plate-title truncate text-lg text-sidebar-foreground"
                                    >{{ tenantName }}</span
                                >
                                <span class="truncate text-xs text-rail-muted"
                                    >Panel de la tienda</span
                                >
                            </span>
                        </Link>
                    </SidebarMenuButton>
                </SidebarMenuItem>
            </SidebarMenu>
        </SidebarHeader>

        <SidebarContent>
            <SidebarGroup
                v-for="group in visibleGroups"
                :key="group.label"
                class="py-1"
            >
                <SidebarGroupLabel
                    class="plate-title text-xs tracking-wider text-rail-muted"
                >
                    {{ group.label }}
                </SidebarGroupLabel>
                <SidebarGroupContent>
                    <SidebarMenu>
                        <SidebarMenuItem
                            v-for="item in group.items"
                            :key="item.href"
                        >
                            <SidebarMenuButton
                                as-child
                                :is-active="isActive(item.href)"
                                :tooltip="item.title"
                                class="h-11 text-[0.95rem] text-sidebar-foreground/85 hover:bg-sidebar-accent hover:text-sidebar-foreground data-[active=true]:bg-sidebar-accent data-[active=true]:font-semibold data-[active=true]:text-sidebar-foreground"
                            >
                                <Link
                                    :href="item.href"
                                    :aria-current="
                                        isActive(item.href) ? 'page' : undefined
                                    "
                                    @click="onNavigate"
                                >
                                    <component
                                        :is="item.icon"
                                        class="size-5"
                                        :class="
                                            isActive(item.href)
                                                ? 'text-now'
                                                : 'text-rail-muted'
                                        "
                                    />
                                    <span>{{ item.title }}</span>
                                </Link>
                            </SidebarMenuButton>
                        </SidebarMenuItem>
                    </SidebarMenu>
                </SidebarGroupContent>
            </SidebarGroup>
        </SidebarContent>

        <SidebarFooter class="border-t border-sidebar-border p-2">
            <NavUser />
        </SidebarFooter>
        <SidebarRail />
    </Sidebar>
</template>
