<script setup lang="ts">
import { ArrowRight, Clock, MapPin, Truck } from 'lucide-vue-next';
import { ref } from 'vue';
import { soles } from './format';

/**
 * Portada en mosaico de retail. A la izquierda, la portada propia del minimarket (su aviso, tal
 * cual) o, sin ella, el nombre y el lema en letrero sobre la marca. A la derecha, dos mosaicos con
 * datos reales: la mayor rebaja de hoy (amarillo "ahora") y el delivery con su tarifa.
 * Nunca se rellena con fotos de stock ni se inventan cifras.
 */
const props = defineProps<{
    name: string;
    tagline: string | null;
    coverUrl: string | null;
    openingHours: string | null;
    /** Estado real de la sede ahora ("Abierto ahora · cerramos a las 22:00"). */
    status: { open: boolean; text: string } | null;
    ctaHref: string;
    ctaLabel: string;
    /** Mayor descuento entre las ofertas de hoy (0 si no hay). */
    maxDiscount: number;
    offersCount: number;
    /** Tarifa mínima de delivery; null mientras no llega del servidor. */
    minDeliveryFee: number | null;
    maxKm: number;
    branchName: string | null;
}>();

const emit = defineEmits<{ 'choose-branch': [] }>();

const coverFailed = ref(false);
const coverLoaded = ref(false);
</script>

<template>
    <section
        aria-label="Portada de la tienda"
        class="grid gap-3 sm:gap-4 lg:grid-cols-[minmax(0,2.1fr)_minmax(0,1fr)]"
    >
        <div
            v-if="props.coverUrl && !coverFailed"
            class="relative min-h-56 overflow-hidden rounded-2xl bg-muted"
        >
            <img
                :src="props.coverUrl"
                :alt="tagline ? `${name}: ${tagline}` : name"
                fetchpriority="high"
                decoding="async"
                class="absolute inset-0 h-full w-full object-cover transition-opacity duration-500"
                :class="coverLoaded ? 'opacity-100' : 'opacity-0'"
                @load="coverLoaded = true"
                @error="coverFailed = true"
            />
            <div
                v-if="!coverLoaded"
                class="absolute inset-0 animate-pulse bg-brand/15"
                aria-hidden="true"
            />
        </div>

        <div
            v-else
            class="band relative flex min-h-64 flex-col justify-between gap-8 overflow-hidden rounded-2xl bg-brand px-5 pt-6 pb-6 text-brand-foreground sm:min-h-80 sm:px-10 sm:pt-9 sm:pb-9"
        >
            <div
                class="flex flex-wrap items-center gap-2 text-sm font-semibold"
            >
                <p
                    v-if="status"
                    class="inline-flex items-center gap-2 rounded-full bg-brand-foreground px-3 py-1.5 text-brand"
                >
                    <span
                        class="size-2 rounded-full"
                        :class="status.open ? 'bg-success' : 'bg-destructive'"
                        aria-hidden="true"
                    />
                    {{ status.text }}
                </p>
                <p v-if="openingHours" class="flex items-center gap-1.5">
                    <Clock class="size-4 shrink-0" aria-hidden="true" />
                    {{ openingHours }}
                </p>
            </div>
            <div class="space-y-5">
                <p
                    class="hero-name plate-title max-w-[14ch] text-[clamp(3.25rem,10vw,6rem)] leading-[0.86] text-balance break-words"
                    aria-hidden="true"
                >
                    {{ name }}
                </p>
                <div
                    class="flex flex-col gap-5 sm:flex-row sm:items-end sm:justify-between"
                >
                    <p
                        class="max-w-[36ch] text-lg leading-snug font-medium text-pretty sm:text-xl"
                    >
                        {{
                            tagline ??
                            'Tu minimarket de siempre, ahora también en línea.'
                        }}
                    </p>
                    <a
                        :href="ctaHref"
                        class="cta inline-flex h-12 shrink-0 items-center justify-center gap-2 self-start rounded-full bg-brand-foreground px-7 text-base font-bold text-brand focus-visible:outline-brand-foreground sm:self-auto"
                    >
                        {{ ctaLabel }}
                        <ArrowRight class="size-4" aria-hidden="true" />
                    </a>
                </div>
            </div>
            <!-- Cenefa: el borde de la góndola, en el tono de la marca. -->
            <div
                class="cenefa absolute inset-x-0 bottom-0 h-2"
                aria-hidden="true"
            />
        </div>

        <div class="grid grid-cols-2 gap-3 sm:gap-4 lg:grid-cols-1">
            <a
                v-if="maxDiscount > 0"
                href="#ofertas"
                class="tile group flex min-h-40 flex-col justify-between gap-3 rounded-2xl bg-now p-4 text-now-foreground sm:p-6"
            >
                <p class="text-sm leading-tight font-bold sm:text-base">
                    Ofertas de hoy
                </p>
                <p class="leading-none">
                    <span class="block text-sm font-semibold">Hasta</span>
                    <span class="figure-poster text-[3.25rem] sm:text-[4.5rem]"
                        >-{{ maxDiscount }}%</span
                    >
                </p>
                <p
                    class="flex items-center justify-between gap-2 text-sm font-semibold"
                >
                    <span class="tabular-nums"
                        >{{ offersCount }}
                        <span class="sm:hidden">rebajados</span
                        ><span class="hidden sm:inline">{{
                            offersCount === 1
                                ? 'producto rebajado'
                                : 'productos rebajados'
                        }}</span></span
                    >
                    <ArrowRight
                        class="size-5 shrink-0 transition-transform group-hover:translate-x-1"
                        aria-hidden="true"
                    />
                </p>
            </a>
            <a
                v-else
                href="#catalogo"
                class="tile group flex min-h-40 flex-col justify-between gap-3 rounded-2xl bg-now p-4 text-now-foreground sm:p-6"
            >
                <p class="text-sm font-bold sm:text-base">Recojo en tienda</p>
                <p class="figure-poster text-[2.5rem] sm:text-[3.5rem]">
                    Gratis
                </p>
                <p
                    class="flex items-center justify-between gap-2 text-sm font-semibold"
                >
                    Pide y recoge
                    <ArrowRight
                        class="size-5 shrink-0 transition-transform group-hover:translate-x-1"
                        aria-hidden="true"
                    />
                </p>
            </a>

            <button
                type="button"
                class="tile group flex min-h-40 flex-col justify-between gap-3 rounded-2xl bg-rail p-4 text-left text-rail-foreground sm:p-6 dark:ring-1 dark:ring-border"
                aria-haspopup="dialog"
                @click="emit('choose-branch')"
            >
                <p
                    class="flex items-center gap-2 text-sm leading-tight font-bold sm:text-base"
                >
                    <Truck class="size-5 shrink-0" aria-hidden="true" />
                    Delivery
                </p>
                <p class="leading-none">
                    <span class="block text-sm font-semibold text-rail-muted"
                        >Desde</span
                    >
                    <span
                        v-if="minDeliveryFee !== null"
                        class="figure-poster text-[2.5rem] sm:text-[3.5rem]"
                        >{{ soles(minDeliveryFee) }}</span
                    >
                    <span
                        v-else
                        class="mt-1 block h-10 w-28 animate-pulse rounded-md bg-rail-foreground/15"
                    />
                </p>
                <p
                    class="flex items-center justify-between gap-2 text-sm font-semibold"
                >
                    <span class="flex min-w-0 items-center gap-1.5">
                        <MapPin class="size-4 shrink-0" aria-hidden="true" />
                        <span class="truncate">{{
                            branchName ?? `Hasta ${maxKm} km`
                        }}</span>
                    </span>
                    <ArrowRight
                        class="size-5 shrink-0 transition-transform group-hover:translate-x-1"
                        aria-hidden="true"
                    />
                </p>
            </button>
        </div>
    </section>
</template>

<style scoped>
.cenefa {
    background: repeating-linear-gradient(
        -45deg,
        color-mix(in oklch, var(--brand-foreground) 22%, transparent) 0 10px,
        transparent 10px 20px
    );
}
.cta {
    transition: transform 200ms cubic-bezier(0.16, 1, 0.3, 1);
}
.cta:hover {
    transform: translateX(2px);
}
.tile {
    transition:
        transform 220ms cubic-bezier(0.16, 1, 0.3, 1),
        box-shadow 220ms ease-out;
}
.tile:hover {
    transform: translateY(-2px);
    box-shadow: 0 14px 28px -16px
        color-mix(in oklch, var(--foreground) 55%, transparent);
}
.hero-name {
    animation: hero-reveal 700ms cubic-bezier(0.16, 1, 0.3, 1) both;
}

@keyframes hero-reveal {
    from {
        clip-path: inset(0 0 100% 0);
        transform: translateY(0.15em);
    }
    to {
        clip-path: inset(0 0 -10% 0);
        transform: none;
    }
}
</style>
