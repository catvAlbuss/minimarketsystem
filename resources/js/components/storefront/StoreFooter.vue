<script setup lang="ts">
import {
    BookOpen,
    Clock,
    MapPin,
    MessageCircle,
    UserRound,
} from 'lucide-vue-next';
import { ref } from 'vue';
import type { Branch } from '@/composables/useStorefront';
import { whatsappLink } from './format';

/**
 * Pie en asfalto con los datos que la tienda sí cargó (nombre, sedes con horario, WhatsApp),
 * medios de pago y el Libro de Reclamaciones. No se inventan razón social ni RUC.
 */
const props = defineProps<{
    name: string;
    tagline: string | null;
    logoUrl: string | null;
    branches: Branch[];
    openingHours: string | null;
    whatsapp: string | null;
    loginHref: string;
    isLoggedIn: boolean;
    onlinePayments: boolean;
}>();

const year = new Date().getFullYear();
const logoFailed = ref(false);
const formattedPhone = (phone: string) =>
    phone.replace(/^(\d{3})(\d{3})(\d{3})$/, '$1 $2 $3');
const hours = (branch: Branch) =>
    `${branch.opening_time?.slice(0, 5)} a ${branch.closing_time?.slice(0, 5)}`;
const payments = () => [
    'Yape',
    'Plin',
    'Efectivo',
    'Tarjeta',
    ...(props.onlinePayments ? ['Pago en línea'] : []),
];

const link =
    'inline-flex min-h-11 items-center gap-2 text-rail-foreground underline-offset-4 hover:underline focus-visible:outline-rail-foreground';
</script>

<template>
    <footer class="mt-12 bg-rail text-rail-foreground md:mt-16">
        <div class="h-1.5 bg-brand" aria-hidden="true" />
        <div
            class="grid w-full gap-10 px-4 py-12 sm:px-6 md:grid-cols-2 lg:grid-cols-[1.5fr_1fr_1fr_1fr] lg:px-8 2xl:px-12"
        >
            <div class="space-y-3">
                <img
                    v-if="logoUrl && !logoFailed"
                    :src="logoUrl"
                    :alt="`Logo de ${name}`"
                    class="h-12 w-auto max-w-40 rounded-md bg-card object-contain p-1.5"
                    @error="logoFailed = true"
                />
                <p class="plate-title text-4xl">{{ name }}</p>
                <p v-if="tagline" class="max-w-sm text-rail-muted">
                    {{ tagline }}
                </p>
                <p
                    v-if="openingHours"
                    class="flex items-center gap-2 text-sm text-rail-muted"
                >
                    <Clock class="size-4 shrink-0" aria-hidden="true" />
                    {{ openingHours }}
                </p>
            </div>

            <div>
                <h2 class="plate-title mb-4 text-lg">Nuestras sedes</h2>
                <ul v-if="branches.length > 0" class="space-y-4 text-sm">
                    <li v-for="branch in branches" :key="branch.id">
                        <p class="font-semibold">{{ branch.name }}</p>
                        <p
                            v-if="branch.address"
                            class="mt-0.5 flex items-start gap-1.5 text-rail-muted"
                        >
                            <MapPin
                                class="mt-0.5 size-3.5 shrink-0"
                                aria-hidden="true"
                            />
                            {{ branch.address }}
                        </p>
                        <p
                            v-if="branch.opening_time"
                            class="mt-0.5 flex items-center gap-1.5 text-rail-muted tabular-nums"
                        >
                            <Clock
                                class="size-3.5 shrink-0"
                                aria-hidden="true"
                            />
                            {{ hours(branch) }}
                        </p>
                    </li>
                </ul>
                <p v-else class="text-sm text-rail-muted">
                    Pronto publicaremos nuestras sedes.
                </p>
            </div>

            <div>
                <h2 class="plate-title mb-4 text-lg">Atención</h2>
                <ul class="space-y-1 text-sm">
                    <li v-if="whatsappLink(props.whatsapp)">
                        <a
                            :href="whatsappLink(props.whatsapp)!"
                            target="_blank"
                            rel="noopener"
                            :class="link"
                        >
                            <MessageCircle class="size-4" aria-hidden="true" />
                            WhatsApp
                            <span class="tabular-nums">{{
                                formattedPhone(props.whatsapp!)
                            }}</span>
                        </a>
                    </li>
                    <li>
                        <a href="#libro-de-reclamaciones" :class="link">
                            <BookOpen class="size-4" aria-hidden="true" />
                            Libro de Reclamaciones
                        </a>
                    </li>
                    <li v-if="!isLoggedIn">
                        <a :href="loginHref" :class="link">
                            <UserRound class="size-4" aria-hidden="true" />
                            Ingreso del personal
                        </a>
                    </li>
                </ul>
            </div>

            <div>
                <h2 class="plate-title mb-4 text-lg">Medios de pago</h2>
                <ul class="flex flex-wrap gap-2">
                    <li
                        v-for="method in payments()"
                        :key="method"
                        class="rounded-md border border-rail-foreground/20 px-3 py-1.5 text-sm font-semibold"
                    >
                        {{ method }}
                    </li>
                </ul>
            </div>
        </div>
        <div class="border-t border-rail-foreground/15">
            <p
                class="w-full px-4 py-5 text-xs text-rail-muted sm:px-6 lg:px-8 2xl:px-12"
            >
                © {{ year }} {{ name }} · Tienda en línea con Hyper
            </p>
        </div>
    </footer>
</template>
