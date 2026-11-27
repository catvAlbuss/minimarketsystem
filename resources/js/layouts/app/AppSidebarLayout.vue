<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';
import {
    ChevronRight,
    Home,
    MapPin,
    Menu,
    Moon,
    Search,
    Sun,
} from 'lucide-vue-next';
import { computed, ref } from 'vue';

import AppSidebar from '@/components/AppSidebar.vue';
import CommandPalette from '@/components/hyper/CommandPalette.vue';
import LiveClock from '@/components/hyper/LiveClock.vue';
import NotificationsBell from '@/components/hyper/NotificationsBell.vue';
import ImpersonationBanner from '@/components/ImpersonationBanner.vue';
import SubscriptionBanner from '@/components/SubscriptionBanner.vue';
import { SidebarProvider, SidebarTrigger } from '@/components/ui/sidebar';
import { useAppearance } from '@/composables/useAppearance';
import type { BreadcrumbItem as BreadcrumbItemType } from '@/types';

type Props = { breadcrumbs?: BreadcrumbItemType[] };
const props = withDefaults(defineProps<Props>(), { breadcrumbs: () => [] });

const page = usePage();
const sidebarOpen = computed(() => page.props.sidebarOpen ?? true);
const current = computed(() => props.breadcrumbs.at(-1)?.title ?? '');
const parents = computed(() => props.breadcrumbs.slice(0, -1));
const onHome = computed(() => page.url.split('?')[0] === '/dashboard');
const paletteOpen = ref(false);
const tenantName = computed(
    () => (page.props.tenant as { name: string } | null)?.name ?? 'Hyper',
);
const branchName = computed(
    () => page.props.auth?.user?.branch_name ?? 'Todas las sedes',
);

// ── Claro / oscuro: el mismo ajuste que Configuración → Apariencia (claro por defecto) ──
const { resolvedAppearance, updateAppearance } = useAppearance();
const isDark = computed(() => resolvedAppearance.value === 'dark');
const toggleDark = () => updateAppearance(isDark.value ? 'light' : 'dark');
</script>

<template>
    <SidebarProvider :default-open="sidebarOpen">
        <AppSidebar />

        <!-- Área de trabajo: ancho completo, sin contenedor angosto -->
        <div class="flex min-h-svh min-w-0 flex-1 flex-col bg-background">
            <header
                class="sticky top-0 z-30 flex h-16 items-center gap-2 border-b border-border bg-background/95 px-2 backdrop-blur-sm sm:gap-3 sm:px-5"
            >
                <SidebarTrigger
                    class="size-11 shrink-0 rounded-lg text-foreground hover:bg-accent"
                    aria-label="Abrir o cerrar el menú"
                >
                    <Menu class="size-5" />
                </SidebarTrigger>

                <!-- Volver al inicio desde cualquier pantalla -->
                <Link
                    v-if="!onHome"
                    href="/dashboard"
                    class="inline-flex size-11 shrink-0 items-center justify-center gap-2 rounded-lg font-semibold text-foreground hover:bg-accent sm:w-auto sm:px-3"
                    aria-label="Volver al inicio"
                >
                    <Home class="size-5" />
                    <span class="hidden sm:inline">Inicio</span>
                </Link>

                <nav
                    aria-label="Estás en"
                    class="flex min-w-0 items-center gap-2 text-sm"
                >
                    <template v-for="item in parents" :key="item.title">
                        <ChevronRight
                            aria-hidden="true"
                            class="hidden size-4 text-muted-foreground sm:block"
                        />
                        <Link
                            :href="item.href"
                            class="hidden truncate text-muted-foreground hover:text-foreground sm:inline"
                        >
                            {{ item.title }}
                        </Link>
                    </template>
                    <ChevronRight
                        v-if="!onHome"
                        aria-hidden="true"
                        class="hidden size-4 text-muted-foreground sm:block"
                    />
                    <span
                        class="plate-title truncate text-lg text-foreground"
                        >{{ current }}</span
                    >
                </nav>

                <div class="ml-auto flex items-center gap-1 sm:gap-2">
                    <!-- Ir a cualquier parte (Ctrl+K) -->
                    <button
                        type="button"
                        class="inline-flex h-11 items-center gap-2 rounded-lg border border-border bg-card px-3 text-sm text-muted-foreground hover:bg-accent hover:text-foreground"
                        aria-label="Ir a… (Ctrl+K)"
                        @click="paletteOpen = true"
                    >
                        <Search class="size-4" />
                        <span class="hidden md:inline">Ir a…</span>
                        <kbd
                            class="hidden rounded border px-1.5 text-xs lg:inline"
                            >Ctrl K</kbd
                        >
                    </button>

                    <!-- Dónde estoy: tienda y sede -->
                    <div
                        class="hidden items-center gap-2 rounded-lg px-2 xl:flex"
                        :title="`${tenantName} · ${branchName}`"
                    >
                        <MapPin class="size-5 shrink-0 text-brand" />
                        <span class="grid leading-tight">
                            <span
                                class="max-w-44 truncate text-sm font-semibold"
                                >{{ branchName }}</span
                            >
                            <span
                                class="max-w-44 truncate text-xs text-muted-foreground"
                                >{{ tenantName }}</span
                            >
                        </span>
                    </div>

                    <LiveClock
                        class="hidden border-l border-border pl-3 lg:grid"
                    />

                    <NotificationsBell />

                    <button
                        type="button"
                        class="grid size-11 place-items-center rounded-lg text-muted-foreground hover:bg-accent hover:text-foreground"
                        :aria-label="
                            isDark ? 'Usar modo claro' : 'Usar modo oscuro'
                        "
                        @click="toggleDark"
                    >
                        <Sun v-if="isDark" class="size-5" />
                        <Moon v-else class="size-5" />
                    </button>
                </div>
            </header>

            <CommandPalette v-model:open="paletteOpen" />

            <ImpersonationBanner />
            <SubscriptionBanner />
            <main class="flex-1 px-3 py-5 sm:px-6 lg:px-8 lg:py-7">
                <slot />
            </main>
        </div>
    </SidebarProvider>
</template>
