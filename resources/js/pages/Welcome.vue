<script setup lang="ts">
import { Head, usePage } from '@inertiajs/vue3';
import { MessageCircle } from 'lucide-vue-next';
import { computed, nextTick, ref } from 'vue';
import BenefitsStrip from '@/components/storefront/BenefitsStrip.vue';
import BranchSelector from '@/components/storefront/BranchSelector.vue';
import CartSidebar from '@/components/storefront/CartSidebar.vue';
import CategoryRail from '@/components/storefront/CategoryRail.vue';
import ComboCard from '@/components/storefront/ComboCard.vue';
import { whatsappLink } from '@/components/storefront/format';
import MobileTabBar from '@/components/storefront/MobileTabBar.vue';
import ProductCard from '@/components/storefront/ProductCard.vue';
import ProductsGrid from '@/components/storefront/ProductsGrid.vue';
import ProductShelf from '@/components/storefront/ProductShelf.vue';
import StoreFooter from '@/components/storefront/StoreFooter.vue';
import StoreHeader from '@/components/storefront/StoreHeader.vue';
import StoreHero from '@/components/storefront/StoreHero.vue';
import type { Product } from '@/composables/useStorefront';
import { useStorefront } from '@/composables/useStorefront';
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
const account = computed(() =>
    isLoggedIn.value
        ? { href: dashboard().url, label: 'Mi cuenta' }
        : { href: login().url, label: 'Ingresar' },
);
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
    promotions,
    productsMeta,
    selectedBranchId,
    selectedCategoryId,
    search,
    loadingBranches,
    loadingCatalog,
    loadingPromotions,
    loadingOffers,
    catalogError,
    reloadStorefront,
    quantityOf,
    checkoutLoading,
    checkoutMessage,
    checkoutError,
    cartItems,
    cartTotal,
    cartCount,
    paymentMethod,
    onlinePayments,
    voucher,
    document,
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

const onAdd = (product: Product) => {
    const before = quantityOf(product.id);
    addToCart(product);
    if (quantityOf(product.id) === before) {
        announcement.value = `Llegaste al máximo de ${product.name} por pedido.`;
        return;
    }
    cartBump.value++;
    announcement.value = `${product.name}: ${quantityOf(product.id)} en tu carrito.`;
};

const onDecrease = (productId: number) => {
    decreaseFromCart(productId);
    const left = quantityOf(productId);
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

const goCategories = () => {
    scrollToSection('categorias');
    window.document.getElementById('categories-title')?.focus({
        preventScroll: true,
    });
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
            @update:search="setSearch"
            @submit="scrollToSection('catalogo')"
            @pick="onPick"
            @open-cart="cartOpen = true"
        />

        <div class="border-b border-border bg-card">
            <div class="mx-auto max-w-screen-2xl px-4 py-1.5 sm:px-6">
                <BranchSelector
                    :branches="branches"
                    :selected-branch-id="selectedBranchId"
                    :loading="loadingBranches"
                    @update:branch="setBranch"
                />
            </div>
        </div>

        <main
            class="mx-auto max-w-screen-2xl space-y-10 px-4 py-5 sm:px-6 md:space-y-14 md:py-8"
        >
            <h1 class="sr-only">{{ storeName }}: compra en línea</h1>

            <div v-if="isHome" class="space-y-4">
                <StoreHero
                    :name="storeName"
                    :tagline="branding.tagline"
                    :cover-url="branding.cover_url"
                    :opening-hours="branding.opening_hours"
                    :cta-href="heroCta.href"
                    :cta-label="heroCta.label"
                />
                <BenefitsStrip
                    :delivery-config="deliveryConfig"
                    :delivery-ready="!loadingBranches && branches.length > 0"
                    :opening-hours="branding.opening_hours"
                />
            </div>

            <CategoryRail
                id="categorias"
                class="scroll-mt-40 md:scroll-mt-28"
                :categories="filteredCategories"
                :selected-category-id="selectedCategoryId"
                :loading="loadingCatalog"
                @update:category="onCategory"
            />

            <ProductShelf
                v-if="showOffers"
                id="ofertas"
                class="scroll-mt-40 md:scroll-mt-28"
                title="Ofertas"
                description="Precios rebajados por tiempo limitado."
                :loading="loadingOffers && offers.length === 0"
                item-class="w-[40vw] max-w-52 sm:w-52"
            >
                <li
                    v-for="product in offers"
                    :key="product.id"
                    class="w-[40vw] max-w-52 shrink-0 snap-start sm:w-52"
                >
                    <ProductCard
                        :product="product"
                        :quantity="quantityOf(product.id)"
                        @add="onAdd"
                        @decrease="onDecrease"
                    />
                </li>
            </ProductShelf>

            <ProductShelf
                v-if="showCombos"
                id="combos"
                class="scroll-mt-40 md:scroll-mt-28"
                title="Combos"
                description="Varios productos juntos a un solo precio."
                :loading="loadingPromotions && promotions.length === 0"
                item-class="w-[85vw] max-w-96 sm:w-96"
            >
                <li
                    v-for="promotion in promotions"
                    :key="promotion.name_promotion"
                    class="w-[85vw] max-w-96 shrink-0 snap-start sm:w-96"
                >
                    <ComboCard
                        :promotion="promotion"
                        :whatsapp="branding.whatsapp"
                    />
                </li>
            </ProductShelf>

            <ProductsGrid
                id="catalogo"
                class="scroll-mt-40 md:scroll-mt-28"
                :title="catalogTitle"
                :products="products"
                :meta="productsMeta"
                :loading="loadingCatalog"
                :error="catalogError"
                :quantity-of="quantityOf"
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
            :branches="branches"
            :opening-hours="branding.opening_hours"
            :whatsapp="branding.whatsapp"
            :login-href="login().url"
            :is-logged-in="isLoggedIn"
        />

        <a
            v-if="whatsappHref"
            :href="whatsappHref"
            target="_blank"
            rel="noopener"
            class="fixed right-4 bottom-20 z-30 flex size-14 items-center justify-center gap-2 rounded-full bg-foreground text-background shadow-[0_8px_20px_-6px_color-mix(in_oklch,var(--foreground)_45%,transparent)] transition-transform hover:-translate-y-0.5 md:right-6 md:bottom-6 md:size-auto md:h-12 md:px-5"
            aria-label="Escríbenos por WhatsApp"
        >
            <MessageCircle class="size-6 md:size-5" aria-hidden="true" />
            <span class="hidden font-semibold md:inline">WhatsApp</span>
        </a>

        <MobileTabBar
            :cart-count="cartCount"
            :cart-bump="cartBump"
            @home="goHome"
            @categories="goCategories"
            @search="header?.focusSearch()"
            @cart="cartOpen = true"
        />

        <p class="sr-only" aria-live="polite" aria-atomic="true">
            {{ announcement }}
        </p>

        <CartSidebar
            v-model:payment-method="paymentMethod"
            :online-payments="onlinePayments"
            v-model:voucher="voucher"
            v-model:document="document"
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
            :open="cartOpen"
            :cart-items="cartItems"
            :cart-total="cartTotal"
            :cart-count="cartCount"
            :checkout-loading="checkoutLoading"
            :checkout-message="checkoutMessage"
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
            @close="cartOpen = false"
        />
    </div>
</template>
