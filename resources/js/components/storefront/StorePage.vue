<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';
import { ShoppingBag, UserRound } from 'lucide-vue-next';
import { computed, onMounted, ref } from 'vue';
import SaleController from '@/actions/App/Http/Controllers/SaleController';
import StorefrontController from '@/actions/App/Http/Controllers/StorefrontController';
import type { Branch } from '@/composables/useStorefront';
import { dashboard, home, login } from '@/routes';
import type { StoreUser } from './account';
import { isCustomer } from './account';
import StoreFooter from './StoreFooter.vue';

/**
 * Marco de las páginas sueltas de la tienda (seguimiento del pedido, Mis pedidos): cabecera corta con
 * la marca, la cuenta y "Seguir comprando", y el mismo pie de la portada. Sin buscador ni carrito:
 * aquí la persona viene a ver su pedido, no a comprar.
 */
type StoreBranding = {
    logo_url: string | null;
    tagline: string | null;
    whatsapp: string | null;
    opening_hours: string | null;
};

const page = usePage();
const tenant = computed(
    () =>
        (page.props.tenant as {
            name: string;
            branding: StoreBranding;
        } | null) ?? null,
);
const storeName = computed(
    () => tenant.value?.name ?? String(page.props.name ?? 'Tienda en línea'),
);
const branding = computed<StoreBranding>(
    () =>
        tenant.value?.branding ?? {
            logo_url: null,
            tagline: null,
            whatsapp: null,
            opening_hours: null,
        },
);
const user = computed(
    () => (page.props.auth?.user as StoreUser | null | undefined) ?? null,
);
const account = computed(() => {
    const firstName = user.value?.name?.trim().split(' ')[0];
    if (!user.value)
        return {
            href: login().url,
            greeting: 'Hola, inicia sesión',
            label: 'Mi cuenta',
        };

    return {
        href: isCustomer(user.value)
            ? SaleController.myOrders.url()
            : dashboard().url,
        greeting: firstName ? `Hola, ${firstName}` : 'Hola',
        label: isCustomer(user.value) ? 'Mis pedidos' : 'Mi panel',
    };
});

// Sedes y pago en línea para el pie (la misma respuesta cacheada de la portada).
const branches = ref<Branch[]>([]);
const onlinePayments = ref(false);
onMounted(async () => {
    try {
        const res = await fetch(StorefrontController.branches.url(), {
            headers: { Accept: 'application/json' },
        });
        if (!res.ok) return;
        const payload = await res.json();
        branches.value = payload.data ?? [];
        onlinePayments.value = !!payload.meta?.payments?.online;
    } catch {
        // Sin sedes, el pie lo dice; la página sigue sirviendo.
    }
});

const logoFailed = ref(false);
</script>

<template>
    <div class="flex min-h-screen flex-col bg-background text-foreground">
        <header
            class="sticky top-0 z-30 border-b border-border bg-card text-card-foreground"
        >
            <div
                class="flex w-full items-center gap-3 px-4 py-2 sm:px-6 md:py-3 lg:px-8 2xl:px-12"
            >
                <Link
                    :href="home.url()"
                    class="flex min-h-11 min-w-0 items-center gap-2.5 rounded-md"
                >
                    <img
                        v-if="branding.logo_url && !logoFailed"
                        :src="branding.logo_url"
                        :alt="`Logo de ${storeName}`"
                        class="h-9 w-auto max-w-28 shrink-0 object-contain md:h-11 md:max-w-36 dark:rounded-md dark:bg-foreground dark:p-1"
                        @error="logoFailed = true"
                    />
                    <span
                        :title="storeName"
                        class="plate-title truncate text-[1.65rem] leading-none text-brand md:text-[2rem] dark:text-foreground"
                        :class="{
                            'hidden sm:inline':
                                branding.logo_url && !logoFailed,
                        }"
                        >{{ storeName }}</span
                    >
                </Link>

                <div class="ml-auto flex items-center gap-1 md:gap-3">
                    <Link
                        :href="account.href"
                        class="flex min-h-11 items-center gap-2 rounded-lg px-2 hover:bg-secondary"
                    >
                        <UserRound class="size-6 shrink-0" aria-hidden="true" />
                        <span class="hidden leading-tight sm:block">
                            <span class="block text-xs text-muted-foreground">{{
                                account.greeting
                            }}</span>
                            <span class="block text-sm font-bold">{{
                                account.label
                            }}</span>
                        </span>
                        <span class="sr-only sm:hidden">{{
                            account.label
                        }}</span>
                    </Link>
                    <Link
                        :href="home.url()"
                        class="inline-flex min-h-11 items-center gap-2 rounded-full bg-brand px-4 font-semibold text-brand-foreground transition-[filter] hover:brightness-95"
                    >
                        <ShoppingBag class="size-5" aria-hidden="true" />
                        <span class="hidden sm:inline">Seguir comprando</span>
                        <span class="sm:hidden">Tienda</span>
                    </Link>
                </div>
            </div>
        </header>

        <main
            class="w-full flex-1 px-4 pt-6 pb-6 sm:px-6 md:pt-8 lg:px-8 2xl:px-12"
        >
            <slot />
        </main>

        <StoreFooter
            :name="storeName"
            :tagline="branding.tagline"
            :logo-url="branding.logo_url"
            :branches="branches"
            :opening-hours="branding.opening_hours"
            :whatsapp="branding.whatsapp"
            :login-href="login().url"
            :is-logged-in="!!user"
            :online-payments="onlinePayments"
        />
    </div>
</template>
