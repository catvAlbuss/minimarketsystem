<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';
import { Menu, Moon, Sun } from 'lucide-vue-next';
import { computed, onMounted, ref } from 'vue';

import AppSidebar from '@/components/AppSidebar.vue';
import ImpersonationBanner from '@/components/ImpersonationBanner.vue';
import SubscriptionBanner from '@/components/SubscriptionBanner.vue';
import { SidebarProvider, SidebarTrigger } from '@/components/ui/sidebar';
import type { BreadcrumbItem as BreadcrumbItemType } from '@/types';

type Props = { breadcrumbs?: BreadcrumbItemType[] };
const props = withDefaults(defineProps<Props>(), { breadcrumbs: () => [] });

const page = usePage();
const sidebarOpen = computed(() => page.props.sidebarOpen ?? true);
const current = computed(() => props.breadcrumbs.at(-1)?.title ?? '');
const parents = computed(() => props.breadcrumbs.slice(0, -1));

// ── Claro / oscuro (se recuerda por equipo) ───────────────────────────────
const isDark = ref(false);
const applyTheme = (dark: boolean) => {
    document.documentElement.classList.toggle('dark', dark);
    localStorage.setItem('theme', dark ? 'dark' : 'light');
};
const toggleDark = () => {
    isDark.value = !isDark.value;
    applyTheme(isDark.value);
};
onMounted(() => {
    const saved = localStorage.getItem('theme');
    isDark.value = saved
        ? saved === 'dark'
        : window.matchMedia('(prefers-color-scheme: dark)').matches;
    applyTheme(isDark.value);
});
</script>

<template>
    <SidebarProvider :default-open="sidebarOpen">
        <AppSidebar />

        <!-- Área de trabajo: ancho completo, sin contenedor angosto -->
        <div class="flex min-h-svh min-w-0 flex-1 flex-col bg-background">
            <header
                class="sticky top-0 z-30 flex h-14 items-center gap-3 border-b border-border bg-background/95 px-3 backdrop-blur-sm sm:px-6"
            >
                <SidebarTrigger
                    class="size-11 rounded-lg text-foreground hover:bg-accent"
                    aria-label="Abrir o cerrar el menú"
                >
                    <Menu class="size-5" />
                </SidebarTrigger>

                <nav
                    aria-label="Estás en"
                    class="flex min-w-0 items-center gap-2 text-sm"
                >
                    <template v-for="item in parents" :key="item.title">
                        <Link
                            :href="item.href"
                            class="hidden truncate text-muted-foreground hover:text-foreground sm:inline"
                        >
                            {{ item.title }}
                        </Link>
                        <span
                            aria-hidden="true"
                            class="hidden text-border sm:inline"
                            >/</span
                        >
                    </template>
                    <span class="truncate font-semibold text-foreground">{{
                        current
                    }}</span>
                </nav>

                <button
                    type="button"
                    class="ml-auto grid size-11 place-items-center rounded-lg text-muted-foreground hover:bg-accent hover:text-foreground"
                    :aria-label="
                        isDark ? 'Usar modo claro' : 'Usar modo oscuro'
                    "
                    @click="toggleDark"
                >
                    <Sun v-if="isDark" class="size-5" />
                    <Moon v-else class="size-5" />
                </button>
            </header>

            <ImpersonationBanner />
            <SubscriptionBanner />
            <main class="flex-1 px-3 py-5 sm:px-6 lg:px-8 lg:py-7">
                <slot />
            </main>
        </div>
    </SidebarProvider>
</template>
