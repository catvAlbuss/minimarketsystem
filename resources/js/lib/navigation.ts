import { usePage } from '@inertiajs/vue3';
import {
    ArrowLeftRight,
    BadgePercent,
    Boxes,
    ChartColumn,
    ClipboardList,
    CreditCard,
    FileText,
    Home,
    ListOrdered,
    Package,
    PackageCheck,
    Palette,
    Receipt,
    ScanBarcode,
    ScanLine,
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

/**
 * Mapa único de la navegación del panel: lo usan el menú lateral, la paleta de comandos (Ctrl+K) y los
 * atajos de teclado. Cada destino declara el permiso de Spatie (y la función del plan) que lo habilita:
 * nadie ve un enlace que le daría "no autorizado".
 */
export type NavDestination = {
    title: string;
    href: string;
    icon: Component;
    /** Palabras extra para encontrarlo en la paleta (sinónimos del día a día). */
    keywords?: string;
    permission?: string | string[];
    feature?: string;
    /** Atajo con Alt + tecla. */
    shortcut?: string;
};

export type NavSection = {
    label: string;
    /** Para qué sirve el grupo, en palabras del usuario (se muestra en la paleta). */
    hint: string;
    items: NavDestination[];
};

export const NAV_SECTIONS: NavSection[] = [
    {
        label: 'Hoy',
        hint: 'Cómo va el negocio',
        items: [
            {
                title: 'Inicio',
                href: '/dashboard',
                icon: Home,
                keywords: 'panel resumen ganancias tablero',
                shortcut: 'I',
            },
        ],
    },
    {
        label: 'Vender',
        hint: 'Caja y ventas del día',
        items: [
            {
                title: 'Punto de venta',
                href: '/sales',
                icon: ScanBarcode,
                keywords: 'pos cobrar escanear vender boleta',
                permission: 'create sales',
                shortcut: 'V',
            },
            {
                title: 'Caja: abrir, gastos y cierre',
                href: '/cash',
                icon: Wallet,
                keywords: 'arqueo turno cuadre gasto almuerzo pasaje',
                permission: 'create sales',
                shortcut: 'C',
            },
            {
                title: 'Ventas hechas',
                href: '/sales/history',
                icon: Receipt,
                keywords: 'historial comprobantes pedidos online anular',
                permission: 'view sales',
                shortcut: 'H',
            },
        ],
    },
    {
        label: 'Mercadería',
        hint: 'Productos, precios y stock',
        items: [
            {
                title: 'Productos',
                href: '/products',
                icon: Package,
                keywords: 'catálogo precios stock códigos de barras',
                permission: 'view products',
                shortcut: 'P',
            },
            {
                title: 'Categorías',
                href: '/categories',
                icon: Tag,
                permission: 'view categories',
            },
            {
                title: 'Promociones y combos',
                href: '/promotions',
                icon: BadgePercent,
                keywords: 'ofertas descuentos',
                permission: 'view promotions',
            },
            {
                title: 'Conteo de inventario',
                href: '/inventory/counts',
                icon: ScanLine,
                keywords:
                    'inventario contar escanear pistola código de barras stock físico',
                permission: 'manage inventory',
            },
            {
                title: 'Movimientos (kardex)',
                href: '/inventory/kardex',
                icon: ListOrdered,
                keywords: 'inventario entradas salidas',
                permission: 'view inventory',
                shortcut: 'K',
            },
            {
                title: 'Transferencias entre sedes',
                href: '/inventory/transfers',
                icon: ArrowLeftRight,
                keywords: 'enviar mercadería sede',
                permission: 'view inventory',
                feature: 'transfers',
            },
        ],
    },
    {
        label: 'Compras',
        hint: 'Reponer y recibir mercadería',
        items: [
            {
                title: 'Llegó mercadería',
                href: '/buys/receive',
                icon: PackageCheck,
                keywords: 'ingreso recibir lote costo invertido escanear',
                permission: 'create buys',
            },
            {
                title: 'Compras a proveedores',
                href: '/buys',
                icon: Boxes,
                keywords: 'reponer pedido proveedor stock bajo',
                permission: 'view buys',
                shortcut: 'R',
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
        hint: 'Clientes, proveedores y personal',
        items: [
            {
                title: 'Clientes',
                href: '/customers',
                icon: Users,
                keywords: 'dni ruc',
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
                keywords: 'cajeros usuarios roles',
                permission: 'view users',
            },
        ],
    },
    {
        label: 'Negocio',
        hint: 'Sedes, reportes y ajustes',
        items: [
            {
                title: 'Sedes',
                href: '/branches',
                icon: Store,
                keywords: 'sucursales locales',
                permission: 'view branches',
            },
            {
                title: 'Reporte de ventas',
                href: '/reports/sales',
                icon: ChartColumn,
                keywords: 'ganancias estadísticas',
                permission: 'view reports',
            },
            {
                title: 'Rendimiento del personal',
                href: '/reports/staff',
                icon: UserCog,
                permission: 'view staff performance',
            },
            {
                title: 'Marca de la tienda',
                href: '/settings/branding',
                icon: Palette,
                keywords: 'logo color portada tienda online',
                permission: 'view branches',
            },
            {
                title: 'Pagos en línea (Culqi)',
                href: '/settings/payments',
                icon: CreditCard,
                keywords: 'tarjeta yape culqi',
                permission: 'view branches',
            },
        ],
    },
    {
        label: 'Mi cuenta',
        hint: 'Tus pedidos en la tienda',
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
];

/** Las secciones y destinos que el usuario actual puede abrir (permisos + plan). */
export function useNavigation() {
    const page = usePage();
    const permissions = computed<string[]>(
        () =>
            (page.props.auth?.user?.permissions as string[] | undefined) ?? [],
    );
    const features = computed<Record<string, boolean>>(
        () =>
            (
                page.props.subscription as {
                    features?: Record<string, boolean>;
                } | null
            )?.features ?? {},
    );

    const allowed = (item: NavDestination): boolean => {
        if (item.feature && !features.value[item.feature]) {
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

    const sections = computed(() =>
        NAV_SECTIONS.map((section) => ({
            ...section,
            items: section.items.filter(allowed),
        })).filter((section) => section.items.length > 0),
    );

    const destinations = computed(() =>
        sections.value.flatMap((section) =>
            section.items.map((item) => ({ ...item, section: section.label })),
        ),
    );

    const path = computed(() => page.url.split('?')[0]);
    const isActive = (href: string) =>
        path.value === href ||
        (href !== '/sales' && path.value.startsWith(`${href}/`));

    return { sections, destinations, isActive };
}
