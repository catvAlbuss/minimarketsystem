<script setup lang="ts">
import { Head, usePage } from '@inertiajs/vue3';
import { MessageCircle } from 'lucide-vue-next';
import { computed, nextTick, ref } from 'vue';
import SaleController from '@/actions/App/Http/Controllers/SaleController';
import { isCustomer } from '@/components/storefront/account';
import AnnouncementBar from '@/components/storefront/AnnouncementBar.vue';
import BenefitsStrip from '@/components/storefront/BenefitsStrip.vue';
import BranchButton from '@/components/storefront/BranchButton.vue';
import BranchSelector from '@/components/storefront/BranchSelector.vue';
import CartSidebar from '@/components/storefront/CartSidebar.vue';
import CategoryMenu from '@/components/storefront/CategoryMenu.vue';
import CategoryRail from '@/components/storefront/CategoryRail.vue';
import ComboCard from '@/components/storefront/ComboCard.vue';
import { whatsappLink } from '@/components/storefront/format';
import MobileTabBar from '@/components/storefront/MobileTabBar.vue';
import OffersBand from '@/components/storefront/OffersBand.vue';
import ProductsGrid from '@/components/storefront/ProductsGrid.vue';
import ProductShelf from '@/components/storefront/ProductShelf.vue';
import StoreFooter from '@/components/storefront/StoreFooter.vue';
import StoreHeader from '@/components/storefront/StoreHeader.vue';
import StoreHero from '@/components/storefront/StoreHero.vue';
import type { Product, StorePack } from '@/composables/useStorefront';
import {
    cartKey,
    useClosingCountdown,
    useStorefront,
} from '@/composables/useStorefront';
import { dashboard, login } from '@/routes';

defineProps<{ canRegister?: boolean; turnstileSiteKey?: string | null }>();

type StoreBranding = {
    primary_color: string;
    logo_url: string | null;
    cover_url: string | null;
    tagline: string | null;
    whatsapp: string | null;
    opening_hours: string | null;
};
type StoreTenant = { slug: string; name: string; branding: StoreBranding };

const page = usePage();
const tenant = computed(
    () => (page.props.tenant as StoreTenant | null) ?? null,
);
const storeName = computed(
    () => tenant.value?.name ?? String(page.props.name ?? 'Tienda en línea'),
);
const branding = computed<StoreBranding>(
    () =>
        tenant.value?.branding ?? {
            primary_color: '',
            logo_url: null,
            cover_url: null,
            tagline: null,
            whatsapp: null,
            opening_hours: null,
        },
);
const isLoggedIn = computed(() => !!page.props.auth?.user);
/** El cliente ve sus pedidos dentro de la tienda; el personal vuelve a su panel. */
const account = computed(() => {
    const user = page.props.auth?.user as
        | { name?: string; role?: string; roles?: string[] }
        | null
        | undefined;
    const firstName = user?.name?.trim().split(' ')[0];
    const greeting = firstName ? `Hola, ${firstName}` : 'Hola';

    if (!user) {
        return {
            href: login().url,
            greeting: 'Hola, inicia sesión',
            label: 'Mi cuenta',
        };
    }

    return isCustomer(user)
        ? {
              href: SaleController.myOrders.url(),
              greeting,
              label: 'Mis pedidos',
          }
        : { href: dashboard().url, greeting, label: 'Mi panel' };
});
const whatsappHref = computed(() =>
    whatsappLink(
        branding.value.whatsapp,
        `Hola ${storeName.value}, quiero hacer una consulta.`,
    ),
);

const {
    branches,
    filteredCategories,
    products,
    offers,
    offersTotal,
    promotions,
    productsMeta,
    selectedBranchId,
    selectedBranch,
    selectedCategoryId,
    search,
    loadingBranches,
    loadingCatalog,
    loadingPromotions,
    loadingOffers,
    catalogError,
    reloadStorefront,
    quantityOf,
    packQuantityOf,
    articlesOf,
    adultConfirmed,
    cart,
    checkoutLoading,
    placedOrder,
    clearPlacedOrder,
    checkoutError,
    checkoutErrors,
    checkoutBranchId,
    rememberContact,
    cartItems,
    cartTotal,
    cartCount,
    paymentMethod,
    onlinePayments,
    voucher,
    customerDni,
    customerName,
    customerLastName,
    customerEmail,
    customerAddress,
    customerPhone,
    deliveryType,
    deliveryDistance,
    operationNumber,
    paymentCapture,
    setBranch,
    setCategory,
    setSearch,
    setPage,
    addToCart,
    decreaseFromCart,
    removeFromCart,
    checkout,
    captchaToken,
    captchaResetKey,
    canLocate,
    customerLocated,
    locatingCustomer,
    locationError,
    locateCustomer,
    estimatedDistance,
    outOfDeliveryZone,
    deliveryFee,
    deliveryConfig,
} = useStorefront();

const cartOpen = ref(false);
const menuOpen = ref(false);
const branchOpen = ref(false);
const cartBump = ref(0);
const announcement = ref('');
const header = ref<InstanceType<typeof StoreHeader> | null>(null);

/** Portada completa solo sin búsqueda ni categoría: al filtrar, el cliente ve resultados de frente. */
const isHome = computed(
    () => search.value.trim() === '' && selectedCategoryId.value === null,
);
const selectedCategoryName = computed(
    () =>
        filteredCategories.value.find((c) => c.id === selectedCategoryId.value)
            ?.name ?? null,
);
const catalogTitle = computed(() => {
    const query = search.value.trim();
    if (query) return `Resultados para “${query}”`;
    return selectedCategoryName.value ?? 'Todos los productos';
});
const showOffers = computed(
    () => isHome.value && (loadingOffers.value || offers.value.length > 0),
);
const showCombos = computed(
    () =>
        isHome.value &&
        (loadingPromotions.value || promotions.value.length > 0),
);
/** Sede que manda el horario: la elegida o, si la tienda tiene una sola, esa. */
const clockBranch = computed(
    () =>
        selectedBranch.value ??
        (branches.value.length === 1 ? branches.value[0] : null),
);
const clock = useClosingCountdown(clockBranch);
/** Estado real de la sede para la portada; sin sede definida no se afirma nada. */
const heroStatus = computed(() => {
    const state = clock.value;
    if (state.state === 'open')
        return {
            open: true,
            text: `Abierto · cerramos a las ${state.closesAt}`,
        };
    if (state.state === 'closed')
        return {
            open: false,
            text: `Cerrado · abrimos ${state.tomorrow ? 'mañana' : 'hoy'} a las ${state.opensAt}`,
        };
    return null;
});
const hoursText = computed(() => {
    if (branding.value.opening_hours) return branding.value.opening_hours;
    const branch = clockBranch.value;
    return branch?.opening_time
        ? `Hoy de ${branch.opening_time.slice(0, 5)} a ${branch.closing_time.slice(0, 5)}`
        : null;
});
const maxDiscount = computed(() =>
    offers.value.reduce(
        (max, product) => Math.max(max, product.promotion_discount),
        0,
    ),
);
const minDeliveryFee = computed(() =>
    loadingBranches.value || branches.value.length === 0
        ? null
        : deliveryConfig.value.base_fee +
          deliveryConfig.value.min_km * deliveryConfig.value.fee_per_km,
);
const heroCta = computed(() =>
    offers.value.length > 0
        ? { href: '#ofertas', label: 'Ver ofertas' }
        : { href: '#catalogo', label: 'Ver productos' },
);

const scrollToSection = (id: string) => {
    window.document
        .getElementById(id)
        ?.scrollIntoView({ behavior: 'smooth', block: 'start' });
};

const onAdd = (product: Product, presentation: StorePack | null = null) => {
    const before = articlesOf(product.id);
    addToCart(product, presentation);
    if (articlesOf(product.id) === before) {
        announcement.value = `Llegaste al máximo de ${product.name} por pedido.`;
        return;
    }
    cartBump.value++;
    announcement.value = presentation
        ? `${product.name}, ${presentation.name}: ${packQuantityOf(product.id, presentation.id)} en tu carrito.`
        : `${product.name}: ${quantityOf(product.id)} en tu carrito.`;
};

/** Recibe el id del producto (su unidad suelta) o la clave de la línea del carrito. */
const onDecrease = (target: number | string) => {
    decreaseFromCart(target);
    const key = typeof target === 'number' ? cartKey(target) : target;
    const left = cart.value[key]?.quantity ?? 0;
    announcement.value =
        left === 0 ? 'Producto quitado del carrito.' : `${left} en tu carrito.`;
};

const onPageChange = (pageNumber: number) => {
    setPage(pageNumber);
    scrollToSection('catalogo');
};

const onPick = (product: Product) => {
    setSearch(product.name);
    scrollToSection('catalogo');
};

const onCategory = (id: number | null) => {
    setCategory(id);
    if (id !== null) nextTick(() => scrollToSection('catalogo'));
};

const clearFilters = () => {
    setSearch('');
    setCategory(null);
};

const goHome = () => {
    clearFilters();
    window.scrollTo({ top: 0, behavior: 'smooth' });
};

const goOffers = () => {
    clearFilters();
    nextTick(() => scrollToSection('ofertas'));
};
</script>

<template>
    <Head :title="`${storeName} · Tienda en línea`" />

    <div class="min-h-screen bg-background pb-16 text-foreground md:pb-0">
        <a
            href="#catalogo"
            class="sr-only z-50 rounded-md bg-card px-4 py-3 font-semibold focus:not-sr-only focus:fixed focus:top-2 focus:left-2"
            >Ir a los productos</a
        >

        <AnnouncementBar
            :hours-text="hoursText"
            :whatsapp="branding.whatsapp"
            :store-name="storeName"
        />

        <StoreHeader
            ref="header"
            :name="storeName"
            :logo-url="branding.logo_url"
            :search="search"
            :results="products"
            :results-total="productsMeta.total"
            :loading="loadingCatalog"
            :cart-count="cartCount"
            :cart-bump="cartBump"
            :account="account"
            :menu-open="menuOpen"
            @update:search="setSearch"
            @submit="scrollToSection('catalogo')"
            @pick="onPick"
            @open-cart="cartOpen = true"
            @open-menu="menuOpen = true"
        >
            <template #branch>
                <BranchButton
                    variant="header"
                    :branch-name="selectedBranch?.name ?? null"
                    :loading="loadingBranches"
                    @open="branchOpen = true"
                />
            </template>
        </StoreHeader>

        <div class="border-b border-border bg-card lg:hidden">
            <div class="w-full px-4 sm:px-6 lg:px-8 2xl:px-12">
                <BranchButton
                    variant="bar"
                    :branch-name="selectedBranch?.name ?? null"
                    :loading="loadingBranches"
                    @open="branchOpen = true"
                />
            </div>
        </div>

        <main
            class="w-full space-y-8 px-4 pt-4 pb-6 sm:px-6 md:space-y-12 md:pt-6 lg:px-8 2xl:px-12"
        >
            <h1 class="sr-only">{{ storeName }}: compra en línea</h1>

            <CategoryRail
                id="categorias"
                class="scroll-mt-40 md:scroll-mt-28"
                :categories="filteredCategories"
                :selected-category-id="selectedCategoryId"
                :loading="loadingCatalog"
                @update:category="onCategory"
            />

            <template v-if="isHome">
                <div class="space-y-4">
                    <StoreHero
                        :name="storeName"
                        :tagline="branding.tagline"
                        :cover-url="branding.cover_url"
                        :opening-hours="branding.opening_hours"
                        :status="heroStatus"
                        :cta-href="heroCta.href"
                        :cta-label="heroCta.label"
                        :max-discount="maxDiscount"
                        :offers-count="offersTotal"
                        :min-delivery-fee="minDeliveryFee"
                        :max-km="deliveryConfig.max_km"
                        :branch-name="selectedBranch?.name ?? null"
                        @choose-branch="branchOpen = true"
                    />
                    <BenefitsStrip
                        :delivery-config="deliveryConfig"
                        :delivery-ready="
                            !loadingBranches && branches.length > 0
                        "
                        :opening-hours="branding.opening_hours"
                        :online-payments="onlinePayments.online"
                    />
                </div>

                <OffersBand
                    v-if="showOffers"
                    id="ofertas"
                    class="scroll-mt-40 md:scroll-mt-28"
                    :offers="offers"
                    :loading="loadingOffers"
                    :branch="clockBranch"
                    :quantity-of="quantityOf"
                    @add="onAdd"
                    @decrease="onDecrease"
                    @choose-branch="branchOpen = true"
                />

                <ProductShelf
                    v-if="showCombos"
                    id="combos"
                    class="scroll-mt-40 md:scroll-mt-28"
                    title="Combos"
                    description="Varios productos juntos a un solo precio."
                    :loading="loadingPromotions && promotions.length === 0"
                    :count="promotions.length"
                    item-class="w-[86vw] max-w-[30rem] sm:w-[30rem]"
                >
                    <li
                        v-for="promotion in promotions"
                        :key="promotion.name_promotion"
                        class="w-[86vw] max-w-[30rem] shrink-0 snap-start sm:w-[30rem]"
                    >
                        <ComboCard
                            :promotion="promotion"
                            :whatsapp="branding.whatsapp"
                        />
                    </li>
                </ProductShelf>
            </template>

            <ProductsGrid
                id="catalogo"
                class="scroll-mt-40 md:scroll-mt-28"
                :title="catalogTitle"
                :products="products"
                :meta="productsMeta"
                :loading="loadingCatalog"
                :error="catalogError"
                :quantity-of="quantityOf"
                :pack-quantity-of="packQuantityOf"
                :filtered="!isHome"
                @add="onAdd"
                @decrease="onDecrease"
                @page-change="onPageChange"
                @retry="reloadStorefront"
                @clear-filters="clearFilters"
            />
        </main>

        <StoreFooter
            :name="storeName"
            :tagline="branding.tagline"
            :logo-url="branding.logo_url"
            :branches="branches"
            :opening-hours="branding.opening_hours"
            :whatsapp="branding.whatsapp"
            :login-href="login().url"
            :is-logged-in="isLoggedIn"
            :online-payments="onlinePayments.online"
        />

        <a
            v-if="whatsappHref"
            :href="whatsappHref"
            target="_blank"
            rel="noopener"
            class="fixed right-4 bottom-20 z-30 flex size-14 items-center justify-center gap-2 rounded-full bg-success text-background shadow-[0_8px_20px_-6px_color-mix(in_oklch,var(--foreground)_45%,transparent)] transition-transform hover:-translate-y-0.5 md:right-6 md:bottom-6 md:size-auto md:h-12 md:px-5"
            aria-label="Escríbenos por WhatsApp"
        >
            <MessageCircle class="size-6 md:size-5" aria-hidden="true" />
            <span class="hidden font-semibold md:inline">WhatsApp</span>
        </a>

        <MobileTabBar
            :cart-count="cartCount"
            :cart-bump="cartBump"
            @home="goHome"
            @categories="menuOpen = true"
            @search="header?.focusSearch()"
            @cart="cartOpen = true"
        />

        <p class="sr-only" aria-live="polite" aria-atomic="true">
            {{ announcement }}
        </p>

        <CategoryMenu
            v-model:open="menuOpen"
            :categories="filteredCategories"
            :selected-category-id="selectedCategoryId"
            :loading="loadingCatalog"
            :has-offers="offers.length > 0"
            @pick="onCategory"
            @offers="goOffers"
        />

        <BranchSelector
            v-model:open="branchOpen"
            :branches="branches"
            :selected-branch-id="selectedBranchId"
            @update:branch="setBranch"
        />
        <CartSidebar
            v-model:payment-method="paymentMethod"
            :online-payments="onlinePayments"
            v-model:voucher="voucher"
            v-model:checkout-branch-id="checkoutBranchId"
            v-model:remember-contact="rememberContact"
            :branches="branches"
            :store-name="storeName"
            :store-whatsapp="branding.whatsapp"
            :placed-order="placedOrder"
            :checkout-errors="checkoutErrors"
            v-model:customer-dni="customerDni"
            v-model:customer-name="customerName"
            v-model:customer-last-name="customerLastName"
            v-model:customer-email="customerEmail"
            v-model:customer-address="customerAddress"
            v-model:customer-phone="customerPhone"
            v-model:delivery-type="deliveryType"
            v-model:delivery-distance="deliveryDistance"
            v-model:operation-number="operationNumber"
            v-model:payment-capture="paymentCapture"
            v-model:captcha-token="captchaToken"
            v-model:adult-confirmed="adultConfirmed"
            :open="cartOpen"
            :cart-items="cartItems"
            :cart-total="cartTotal"
            :cart-count="cartCount"
            :checkout-loading="checkoutLoading"
            :checkout-error="checkoutError"
            :captcha-reset-key="captchaResetKey"
            :turnstile-site-key="turnstileSiteKey ?? null"
            :can-locate="canLocate"
            :customer-located="customerLocated"
            :locating-customer="locatingCustomer"
            :location-error="locationError"
            :estimated-distance="estimatedDistance"
            :out-of-delivery-zone="outOfDeliveryZone"
            :delivery-fee="deliveryFee"
            :delivery-config="deliveryConfig"
            @add="onAdd"
            @decrease="onDecrease"
            @remove="removeFromCart"
            @locate="locateCustomer"
            @checkout="checkout"
            @finish="clearPlacedOrder"
            @close="cartOpen = false"
        />
    </div>
</template>
