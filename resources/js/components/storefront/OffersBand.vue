<script setup lang="ts">
import { ChevronLeft, ChevronRight, MapPin } from 'lucide-vue-next';
import { computed, nextTick, toRef, watch } from 'vue';
import type { Branch, Product } from '@/composables/useStorefront';
import { useClosingCountdown } from '@/composables/useStorefront';
import AddToCart from './AddToCart.vue';
import DiscountSeal from './DiscountSeal.vue';
import PriceTag from './PriceTag.vue';
import ProductImage from './ProductImage.vue';
import { useScrollTrack } from './useScrollTrack';

/**
 * Banda "Ofertas de hoy" en el color de la marca: cuenta regresiva real hasta el cierre de la sede
 * (si está cerrada, a qué hora abre; sin sede elegida, pide elegirla) y carrusel de productos
 * rebajados con sello de descuento y sticker de precio.
 */
const props = defineProps<{
    offers: Product[];
    loading: boolean;
    /** Sede cuyo horario manda la cuenta regresiva (null: sin elegir entre varias). */
    branch: Branch | null;
    quantityOf: (productId: number) => number;
}>();

const emit = defineEmits<{
    add: [product: Product];
    decrease: [productId: number];
    'choose-branch': [];
}>();

const clock = useClosingCountdown(toRef(props, 'branch'));
const { track, canPrev, canNext, scrollPage, update } = useScrollTrack();

watch(
    () => props.offers.length,
    () => nextTick(update),
);

const digits = computed(() => {
    if (clock.value.state !== 'open') return null;
    const total = Math.floor(clock.value.remainingMs / 1000);
    const pad = (value: number) => String(value).padStart(2, '0');

    return [
        pad(Math.min(Math.floor(total / 3600), 99)),
        pad(Math.floor((total % 3600) / 60)),
        pad(total % 60),
    ];
});

/** Texto para lectores de pantalla: cambia por minuto, no por segundo. */
const spokenRemaining = computed(() => {
    if (clock.value.state !== 'open') return '';
    const minutes = Math.floor(clock.value.remainingMs / 60000);
    const hours = Math.floor(minutes / 60);
    const rest = minutes % 60;

    return `Cerramos a las ${clock.value.closesAt}: quedan ${hours ? `${hours} h ` : ''}${rest} min para pedir hoy.`;
});

const arrow =
    'hidden size-11 items-center justify-center rounded-full bg-card text-card-foreground shadow-[0_4px_12px_-4px_color-mix(in_oklch,var(--foreground)_40%,transparent)] transition-[opacity,transform] hover:scale-105 disabled:pointer-events-none disabled:opacity-40 focus-visible:outline-brand-foreground md:flex';
const itemWidth =
    'w-[72vw] max-w-72 sm:w-64 sm:max-w-none lg:w-[calc((100%-3*1rem)/4)] 2xl:w-[calc((100%-4*1rem)/5)]';
</script>

<template>
    <section
        aria-labelledby="ofertas-title"
        :aria-busy="loading"
        class="band overflow-hidden rounded-2xl bg-brand text-brand-foreground"
    >
        <div
            class="flex flex-wrap items-center justify-between gap-x-6 gap-y-3 px-4 pt-5 pb-4 sm:px-6 sm:pt-6"
        >
            <div
                class="flex flex-wrap items-center gap-x-6 gap-y-3 sm:flex-nowrap"
            >
                <h2
                    id="ofertas-title"
                    class="plate-title text-[2.5rem] leading-none sm:text-5xl"
                >
                    Ofertas de hoy
                </h2>

                <div
                    v-if="digits"
                    class="flex items-center gap-3"
                    role="timer"
                    :aria-label="spokenRemaining"
                >
                    <p
                        class="text-sm leading-tight font-semibold"
                        aria-hidden="true"
                    >
                        <span class="hidden sm:inline"
                            >Pide hoy,<br />cerramos en</span
                        ><span class="sm:hidden">Cerramos en</span>
                    </p>
                    <div class="flex items-center gap-1" aria-hidden="true">
                        <template v-for="(pair, i) in digits" :key="i">
                            <span
                                v-if="i > 0"
                                class="figure-poster px-0.5 text-2xl"
                                >:</span
                            >
                            <span
                                v-for="(digit, j) in pair.split('')"
                                :key="j"
                                class="digit figure-poster flex h-11 w-8 items-center justify-center rounded-md bg-card text-[1.75rem] text-card-foreground sm:h-12 sm:w-9 sm:text-[2rem]"
                                >{{ digit }}</span
                            >
                        </template>
                    </div>
                </div>

                <p
                    v-else-if="clock.state === 'closed'"
                    class="rounded-full bg-card px-4 py-2 text-sm font-bold text-card-foreground tabular-nums"
                >
                    Cerrado ahora · Abrimos
                    {{ clock.tomorrow ? 'mañana' : 'hoy' }} a las
                    {{ clock.opensAt }}
                </p>

                <button
                    v-else-if="!branch"
                    type="button"
                    class="inline-flex min-h-11 items-center gap-2 rounded-full bg-card px-4 text-sm font-bold text-card-foreground transition-transform hover:scale-[1.02] focus-visible:outline-brand-foreground"
                    @click="emit('choose-branch')"
                >
                    <MapPin class="size-4" aria-hidden="true" />
                    Elige tu sede para ver su horario
                </button>
            </div>

            <div class="flex shrink-0 gap-2">
                <button
                    type="button"
                    :class="arrow"
                    :disabled="!canPrev"
                    aria-label="Ver ofertas anteriores"
                    aria-controls="ofertas-track"
                    @click="scrollPage(-1)"
                >
                    <ChevronLeft class="size-5" aria-hidden="true" />
                </button>
                <button
                    type="button"
                    :class="arrow"
                    :disabled="!canNext"
                    aria-label="Ver más ofertas"
                    aria-controls="ofertas-track"
                    @click="scrollPage(1)"
                >
                    <ChevronRight class="size-5" aria-hidden="true" />
                </button>
            </div>
        </div>

        <ul
            id="ofertas-track"
            ref="track"
            class="track flex snap-x snap-mandatory scroll-px-4 gap-4 overflow-x-auto px-4 pb-5 sm:scroll-px-6 sm:px-6 sm:pb-6"
        >
            <template v-if="loading && offers.length === 0">
                <li
                    v-for="n in 5"
                    :key="n"
                    :class="itemWidth"
                    class="shrink-0 snap-start"
                    aria-hidden="true"
                >
                    <div
                        class="h-[26rem] animate-pulse rounded-xl bg-brand-foreground/15"
                    />
                </li>
            </template>
            <li
                v-for="(product, index) in offers"
                v-else
                :key="product.id"
                :class="itemWidth"
                class="offer shrink-0 snap-start"
                :style="{ animationDelay: `${Math.min(index, 6) * 45}ms` }"
            >
                <article
                    class="group flex h-full flex-col overflow-hidden rounded-xl bg-card text-card-foreground"
                    :aria-labelledby="`offer-${product.id}`"
                >
                    <div class="relative">
                        <ProductImage
                            :product="product"
                            size="lg"
                            :eager="index < 4"
                            :dimmed="product.availability === 'out'"
                        />
                        <DiscountSeal
                            :percent="product.promotion_discount"
                            size="lg"
                            class="absolute top-3 right-3"
                        />
                    </div>
                    <div class="flex flex-1 flex-col gap-3 p-4">
                        <h3
                            :id="`offer-${product.id}`"
                            class="line-clamp-2 min-h-[2.5em] text-base leading-tight font-semibold text-pretty"
                            :title="product.name"
                        >
                            {{ product.name }}
                        </h3>
                        <PriceTag
                            class="mt-auto"
                            :price="product.final_price"
                            :regular="product.unit_price"
                            size="lg"
                        />
                        <AddToCart
                            :product="product"
                            :quantity="quantityOf(product.id)"
                            @add="emit('add', $event)"
                            @decrease="emit('decrease', $event)"
                        />
                    </div>
                </article>
            </li>
        </ul>
    </section>
</template>

<style scoped>
.track {
    scrollbar-width: none;
    overscroll-behavior-x: contain;
}
.track::-webkit-scrollbar {
    display: none;
}
.offer {
    animation: offer-in 480ms cubic-bezier(0.16, 1, 0.3, 1) both;
}
@keyframes offer-in {
    from {
        opacity: 0;
        transform: translateY(10px);
    }
}
.digit {
    box-shadow: inset 0 -2px 0
        color-mix(in oklch, var(--foreground) 12%, transparent);
}
</style>
