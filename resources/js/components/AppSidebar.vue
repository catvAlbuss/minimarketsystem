<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';
import { computed, ref } from 'vue';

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
import { useNavigation } from '@/lib/navigation';

/**
 * Menú del panel (letrero de ruta): riel en asfalto con la franja de la marca del minimarket, agrupado
 * por función. Muestra solo lo que el rol puede abrir (permisos) y lo que incluye el plan; cada destino
 * con su atajo Alt + letra. En el celular es un panel que se cierra al elegir.
 */
const page = usePage();
const { setOpenMobile, isMobile } = useSidebar();
const { sections, isActive } = useNavigation();

const ROLE_LABELS: Record<string, string> = {
    root: 'Dueño',
    managment: 'Gerencia',
    administrator_general: 'Administración general',
    logistic_general: 'Logística general',
    administrator: 'Administración de sede',
    logistic: 'Logística',
    cashier: 'Caja',
    asistente: 'Asistente',
    cliente: 'Cliente',
};

const tenantName = computed(
    () =>
        (page.props.tenant as { name: string } | null)?.name ??
        'Hyper MiniMarket',
);
const logoUrl = computed(
    () =>
        (
            page.props.tenant as {
                branding?: { logo_url?: string | null };
            } | null
        )?.branding?.logo_url ?? null,
);
// Si el archivo del logo no carga, se muestran las iniciales (nunca un ícono de imagen rota).
const logoFailed = ref(false);
const initials = computed(() =>
    tenantName.value
        .split(/\s+/)
        .slice(0, 2)
        .map((word) => word.charAt(0))
        .join('')
        .toUpperCase(),
);
const roleLabel = computed(() => {
    const role = (page.props.auth?.user?.roles as string[] | undefined)?.[0];

    return role ? (ROLE_LABELS[role] ?? role) : 'Panel de la tienda';
});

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
                        class="hover:bg-sidebar-accent hover:text-sidebar-foreground"
                        :tooltip="tenantName"
                    >
                        <Link href="/dashboard" @click="onNavigate">
                            <img
                                v-if="logoUrl && !logoFailed"
                                :src="logoUrl"
                                alt=""
                                class="size-9 shrink-0 rounded-md bg-white object-contain p-0.5"
                                @error="logoFailed = true"
                            />
                            <span
                                v-else
                                class="grid size-9 shrink-0 place-items-center rounded-md bg-brand text-sm font-bold text-brand-foreground"
                            >
                                {{ initials }}
                            </span>
                            <span class="grid min-w-0 leading-tight">
                                <span
                                    class="plate-title truncate text-lg text-sidebar-foreground"
                                    >{{ tenantName }}</span
                                >
                                <span
                                    class="truncate text-xs font-semibold text-now"
                                    >{{ roleLabel }}</span
                                >
                            </span>
                        </Link>
                    </SidebarMenuButton>
                </SidebarMenuItem>
            </SidebarMenu>
        </SidebarHeader>

        <SidebarContent class="gap-0 pb-2">
            <SidebarGroup
                v-for="section in sections"
                :key="section.label"
                class="py-1.5"
            >
                <SidebarGroupLabel
                    class="plate-title h-7 text-[0.8rem] tracking-wider text-rail-muted"
                >
                    {{ section.label }}
                </SidebarGroupLabel>
                <SidebarGroupContent>
                    <SidebarMenu class="gap-0.5">
                        <SidebarMenuItem
                            v-for="item in section.items"
                            :key="item.href"
                        >
                            <SidebarMenuButton
                                as-child
                                :is-active="isActive(item.href)"
                                :tooltip="
                                    item.shortcut
                                        ? `${item.title} (Alt+${item.shortcut})`
                                        : item.title
                                "
                                class="h-11 text-[0.95rem] text-sidebar-foreground/90 hover:bg-sidebar-accent hover:text-sidebar-foreground data-[active=true]:bg-sidebar-accent data-[active=true]:font-semibold data-[active=true]:text-sidebar-foreground"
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
                                    <span class="truncate">{{
                                        item.title
                                    }}</span>
                                    <kbd
                                        v-if="item.shortcut"
                                        class="ml-auto hidden shrink-0 rounded border border-sidebar-border px-1.5 font-sans text-[0.7rem] whitespace-nowrap text-rail-muted group-data-[collapsible=icon]:hidden lg:inline"
                                        >Alt {{ item.shortcut }}</kbd
                                    >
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
