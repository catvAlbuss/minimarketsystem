<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';

import {
    ArrowLeftRight,
    BadgePercent,
    ChartColumn,
    FileText,
    Home,
    ListOrdered,
    Package,
    Receipt,
    ShoppingCart,
    Store,
    Tag,
    TrendingUp,
    Truck,
    UserCog,
    Users,
    Wallet,
} from 'lucide-vue-next';
import { computed } from 'vue';

import {
    Sidebar,
    SidebarContent,
    SidebarFooter,
    SidebarHeader,
    SidebarMenu,
    SidebarMenuButton,
    SidebarMenuItem,
    SidebarGroup,
    SidebarGroupLabel,
    SidebarGroupContent,
} from '@/components/ui/sidebar';
import { dashboard } from '@/routes';
import branches from '@/routes/branches';

import buy_details from '@/routes/buy_details';
import buys from '@/routes/buys';
import categories from '@/routes/categories';
import customers from '@/routes/customers';
import products from '@/routes/products';
import promotions from '@/routes/promotions';
import providers from '@/routes/providers';
import reports from '@/routes/reports';
import sales from '@/routes/sales';
import users from '@/routes/users';
import { type NavItem } from '@/types';
import NavUser from './NavUser.vue';

const page = usePage();
const currentPath = computed(() => page.url);
const tenantName = computed(
    () =>
        (page.props.tenant as { name: string } | null)?.name ??
        'Hyper MiniMarket',
);

/**
 * Permisos de Spatie del usuario (compartidos por HandleInertiaRequests).
 * El menú muestra solo lo que el servidor permite: antes se armaba por rol y divergía
 * de los permisos reales (enlaces que daban 403, reportes sin enlace).
 */
const permissions = computed<string[]>(
    () => (page.props.auth.user?.permissions as string[] | undefined) ?? [],
);

type GatedNavItem = NavItem & {
    permission?: string | string[];
    // Función del plan (p. ej. transferencias solo en planes con sedes).
    feature?: string;
};

const planFeatures = computed<Record<string, boolean>>(
    () =>
        (
            page.props.subscription as {
                features?: Record<string, boolean>;
            } | null
        )?.features ?? {},
);
type NavGroup = { label: string; items: GatedNavItem[] };

const safeRouteUrl = (resolver: () => string, fallback = '#') => {
    try {
        const url = resolver();
        return typeof url === 'string' && url.length > 0 ? url : fallback;
    } catch {
        return fallback;
    }
};

const isActive = (href: NavItem['href']) => {
    const hrefStr = typeof href === 'string' ? href : href.url;

    return (
        currentPath.value === hrefStr ||
        currentPath.value.startsWith(`${hrefStr}/`) ||
        currentPath.value.startsWith(`${hrefStr}?`)
    );
};

/** Un ítem sin permiso declarado es visible para todos; con varios, basta uno. */
const canSee = (item: GatedNavItem): boolean => {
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

const navGroups: NavGroup[] = [
    {
        label: 'Principal',
        items: [
            { title: 'Inicio', href: dashboard(), icon: Home },
            {
                title: 'Sucursales',
                href: safeRouteUrl(() => branches.index.url()),
                icon: Store,
                permission: 'view branches',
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
        label: 'Inventario',
        items: [
            {
                title: 'Categorías',
                href: safeRouteUrl(() => categories.index.url()),
                icon: Tag,
                permission: 'view categories',
            },
            {
                title: 'Productos',
                href: safeRouteUrl(() => products.index.url()),
                icon: Package,
                permission: 'view products',
            },
            {
                title: 'Promociones',
                href: safeRouteUrl(() => promotions.index.url()),
                icon: BadgePercent,
                permission: 'view promotions',
            },
            {
                title: 'Kardex',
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
        label: 'Ventas',
        items: [
            {
                title: 'Punto de venta',
                href: safeRouteUrl(() => sales.index.url()),
                icon: TrendingUp,
                permission: 'view sales',
            },
            {
                title: 'Caja (apertura y cierre)',
                href: '/cash',
                icon: Wallet,
                permission: 'create sales',
            },
            {
                title: 'Historial de ventas',
                href: safeRouteUrl(() => sales.history.url()),
                icon: Receipt,
                permission: 'view sales',
            },
        ],
    },
    {
        label: 'Compras',
        items: [
            {
                title: 'Compras',
                href: safeRouteUrl(() => buys.index.url()),
                icon: ShoppingCart,
                permission: 'view buys',
            },
            {
                title: 'Detalle de compras',
                href: safeRouteUrl(() => buy_details.index.url()),
                icon: ListOrdered,
                permission: 'view buys',
            },
        ],
    },
    {
        label: 'Personas',
        items: [
            {
                title: 'Clientes',
                href: safeRouteUrl(() => customers.index.url()),
                icon: Users,
                permission: 'view customers',
            },
            {
                title: 'Proveedores',
                href: safeRouteUrl(() => providers.index.url()),
                icon: Truck,
                permission: 'view providers',
            },
            {
                title: 'Personal',
                href: safeRouteUrl(() => users.index.url()),
                icon: UserCog,
                permission: 'view users',
            },
        ],
    },
    {
        label: 'Reportes',
        items: [
            {
                title: 'Ventas por día',
                href: safeRouteUrl(() => reports.sales.url()),
                icon: ChartColumn,
                permission: 'view reports',
            },
            {
                title: 'Productos más vendidos',
                href: safeRouteUrl(() => reports.products.url()),
                icon: Package,
                permission: 'view reports',
            },
            {
                title: 'Proveedores',
                href: safeRouteUrl(() => reports.providers.url()),
                icon: Truck,
                permission: 'view reports',
            },
            {
                title: 'Rendimiento del personal',
                href: safeRouteUrl(() => reports.staff.url()),
                icon: UserCog,
                permission: 'view staff performance',
            },
        ],
    },
];

const filteredNavGroups = computed(() =>
    navGroups
        .map((group) => ({ ...group, items: group.items.filter(canSee) }))
        .filter((group) => group.items.length > 0),
);
</script>

<template>
    <Sidebar
        collapsible="icon"
        variant="inset"
        class="border-r border-blue-100/80 bg-white text-slate-900 transition-colors duration-300 dark:border-slate-800 dark:bg-slate-950 dark:text-slate-100"
    >
        <SidebarHeader
            class="border-b border-blue-100/80 bg-white dark:border-slate-800 dark:bg-slate-950"
        >
            <SidebarMenu>
                <SidebarMenuItem>
                    <SidebarMenuButton
                        size="lg"
                        as-child
                        class="rounded-xl py-4 hover:bg-sky-50 dark:hover:bg-sky-950/40"
                    >
                        <Link
                            :href="dashboard()"
                            class="flex items-center gap-3 px-2"
                        >
                            <div
                                class="flex h-10 w-10 flex-shrink-0 items-center justify-center rounded-xl bg-gradient-to-br from-blue-700 to-sky-400 shadow-lg shadow-sky-200/80 dark:shadow-sky-900/40"
                            >
                                <svg
                                    class="h-5 w-5 text-white"
                                    fill="none"
                                    stroke="currentColor"
                                    stroke-width="2.2"
                                    viewBox="0 0 24 24"
                                >
                                    <path
                                        stroke-linecap="round"
                                        stroke-linejoin="round"
                                        d="M12 2L2 7l10 5 10-5-10-5zM2 17l10 5 10-5M2 12l10 5 10-5"
                                    />
                                </svg>
                            </div>

                            <div class="flex flex-col leading-tight">
                                <span
                                    class="text-base font-extrabold tracking-tight text-blue-700 dark:text-sky-300"
                                >
                                    {{ tenantName }}
                                </span>
                                <span
                                    class="text-[10px] font-semibold tracking-widest text-sky-500 uppercase dark:text-sky-500"
                                >
                                    Panel de control
                                </span>
                            </div>
                        </Link>
                    </SidebarMenuButton>
                </SidebarMenuItem>
            </SidebarMenu>
        </SidebarHeader>

        <SidebarContent class="sidebar-scroll bg-white dark:bg-slate-950">
            <SidebarGroup v-for="group in filteredNavGroups" :key="group.label">
                <SidebarGroupLabel
                    class="px-4 pt-4 pb-1 text-[10px] font-bold tracking-widest text-sky-600 uppercase dark:text-sky-500"
                >
                    {{ group.label }}
                </SidebarGroupLabel>

                <SidebarGroupContent>
                    <nav class="space-y-0.5 px-2 pb-1">
                        <Link
                            v-for="item in group.items"
                            :key="item.title"
                            :href="item.href"
                            class="group flex items-center gap-3 rounded-lg border-l-[3px] px-3 py-2.5 text-sm font-medium transition-all duration-200"
                            :class="
                                isActive(item.href)
                                    ? 'border-blue-600 bg-blue-50 text-blue-700 dark:border-sky-400 dark:bg-slate-900 dark:text-sky-300'
                                    : 'border-transparent text-slate-600 hover:bg-sky-50 hover:text-blue-700 dark:text-slate-400 dark:hover:bg-slate-900 dark:hover:text-sky-300'
                            "
                        >
                            <component
                                :is="item.icon"
                                class="h-[18px] w-[18px] flex-shrink-0 transition-colors duration-200"
                                :class="
                                    isActive(item.href)
                                        ? 'text-blue-600 dark:text-sky-400'
                                        : 'text-slate-400 group-hover:text-blue-600 dark:text-slate-500 dark:group-hover:text-sky-400'
                                "
                            />

                            <span class="truncate">{{ item.title }}</span>

                            <span
                                v-if="isActive(item.href)"
                                class="ml-auto h-1.5 w-1.5 flex-shrink-0 rounded-full bg-blue-600 dark:bg-sky-400"
                            />
                        </Link>
                    </nav>
                </SidebarGroupContent>
            </SidebarGroup>
        </SidebarContent>

        <SidebarFooter
            class="border-t border-blue-100/80 bg-white p-2 dark:border-slate-800 dark:bg-slate-950"
        >
            <SidebarMenu>
                <SidebarMenuItem>
                    <NavUser />
                </SidebarMenuItem>
            </SidebarMenu>
        </SidebarFooter>
    </Sidebar>
</template>

<style scoped>
.sidebar-scroll {
    scrollbar-width: thin;
    scrollbar-color: #38bdf8 transparent;
}

.sidebar-scroll::-webkit-scrollbar {
    width: 8px;
}

.sidebar-scroll::-webkit-scrollbar-track {
    background: transparent;
}

.sidebar-scroll::-webkit-scrollbar-thumb {
    background: linear-gradient(180deg, #2563eb 0%, #38bdf8 100%);
    border-radius: 9999px;
    border: 2px solid transparent;
    background-clip: padding-box;
}

.dark .sidebar-scroll::-webkit-scrollbar-thumb {
    background: linear-gradient(180deg, #38bdf8 0%, #0ea5e9 100%);
    background-clip: padding-box;
}
</style>
