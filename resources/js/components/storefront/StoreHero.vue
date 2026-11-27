<script setup lang="ts">
import { ArrowRight, Clock } from 'lucide-vue-next';
import { ref } from 'vue';

/**
 * Portada de la tienda. Con portada propia se muestra tal cual (es el aviso del minimarket); sin
 * ella, una composición tipográfica con el nombre y el lema sobre el color de la marca.
 * Nunca se rellena con fotos de stock.
 */
const props = defineProps<{
    name: string;
    tagline: string | null;
    coverUrl: string | null;
    openingHours: string | null;
    /** Ancla de la sección a la que lleva el botón principal. */
    ctaHref: string;
    ctaLabel: string;
}>();

const coverFailed = ref(false);
const coverLoaded = ref(false);
</script>

<template>
    <section aria-label="Portada de la tienda">
        <div
            v-if="props.coverUrl && !coverFailed"
            class="relative overflow-hidden rounded-lg bg-muted"
        >
            <img
                :src="props.coverUrl"
                :alt="tagline ? `${name}: ${tagline}` : name"
                fetchpriority="high"
                decoding="async"
                class="aspect-[4/3] w-full object-cover transition-opacity duration-500 sm:aspect-[3/1]"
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
            class="hero-type relative overflow-hidden rounded-lg bg-brand text-brand-foreground"
        >
            <div
                class="relative flex min-h-64 flex-col justify-end gap-5 px-5 pt-10 pb-6 sm:min-h-80 sm:px-10 sm:pb-10"
            >
                <p
                    class="hero-name plate-title max-w-[14ch] text-[clamp(3rem,11vw,6rem)] leading-[0.88] text-balance break-words"
                    aria-hidden="true"
                >
                    {{ name }}
                </p>
                <div
                    class="flex flex-col gap-4 sm:flex-row sm:items-end sm:justify-between"
                >
                    <div class="max-w-prose space-y-1.5">
                        <p
                            v-if="tagline"
                            class="text-lg leading-snug font-medium text-pretty sm:text-xl"
                        >
                            {{ tagline }}
                        </p>
                        <p
                            v-if="openingHours"
                            class="flex items-center gap-1.5 text-sm opacity-85"
                        >
                            <Clock class="size-4 shrink-0" aria-hidden="true" />
                            {{ openingHours }}
                        </p>
                    </div>
                    <a
                        :href="ctaHref"
                        class="inline-flex h-12 shrink-0 items-center justify-center gap-2 self-start rounded-md bg-brand-foreground px-6 text-base font-semibold text-brand transition-transform hover:translate-x-0.5 focus-visible:outline-brand-foreground sm:self-auto"
                    >
                        {{ ctaLabel }}
                        <ArrowRight class="size-4" aria-hidden="true" />
                    </a>
                </div>
            </div>
            <!-- Franja de cenefa: el borde de la góndola, en el tono de la marca. -->
            <div class="h-2 bg-brand-foreground/20" aria-hidden="true" />
        </div>
    </section>
</template>

<style scoped>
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
