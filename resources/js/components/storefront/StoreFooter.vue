<script setup lang="ts">
import { BookOpen, Clock, MapPin, MessageCircle } from 'lucide-vue-next';
import type { Branch } from '@/composables/useStorefront';
import { whatsappLink } from './format';

/**
 * Pie con los datos que la tienda sí cargó (nombre, sedes, horario, WhatsApp) y el enlace al
 * Libro de Reclamaciones. No se inventan razón social ni RUC: se muestran cuando existan.
 */
const props = defineProps<{
    name: string;
    tagline: string | null;
    branches: Branch[];
    openingHours: string | null;
    whatsapp: string | null;
    loginHref: string;
    isLoggedIn: boolean;
}>();

const year = new Date().getFullYear();
const formattedPhone = (phone: string) =>
    phone.replace(/^(\d{3})(\d{3})(\d{3})$/, '$1 $2 $3');
</script>

<template>
    <footer class="mt-16 border-t border-border bg-card text-card-foreground">
        <div
            class="mx-auto grid max-w-screen-2xl gap-8 px-4 py-10 sm:px-6 md:grid-cols-[1.4fr_1fr_1fr]"
        >
            <div class="space-y-2">
                <p class="plate-title text-3xl">{{ name }}</p>
                <p v-if="tagline" class="max-w-sm text-muted-foreground">
                    {{ tagline }}
                </p>
                <p
                    v-if="openingHours"
                    class="flex items-center gap-2 text-sm text-muted-foreground"
                >
                    <Clock class="size-4 shrink-0" aria-hidden="true" />
                    {{ openingHours }}
                </p>
            </div>

            <div v-if="branches.length > 0">
                <h2 class="mb-3 font-semibold">Nuestras sedes</h2>
                <ul class="space-y-3 text-sm">
                    <li v-for="branch in branches" :key="branch.id">
                        <p class="font-medium">{{ branch.name }}</p>
                        <p
                            v-if="branch.address"
                            class="flex items-start gap-1.5 text-muted-foreground"
                        >
                            <MapPin
                                class="mt-0.5 size-3.5 shrink-0"
                                aria-hidden="true"
                            />
                            {{ branch.address }}
                        </p>
                    </li>
                </ul>
            </div>

            <div>
                <h2 class="mb-3 font-semibold">Atención</h2>
                <ul class="space-y-1 text-sm">
                    <li v-if="whatsappLink(props.whatsapp)">
                        <a
                            :href="whatsappLink(props.whatsapp)!"
                            target="_blank"
                            rel="noopener"
                            class="inline-flex min-h-11 items-center gap-2 underline-offset-4 hover:underline"
                        >
                            <MessageCircle class="size-4" aria-hidden="true" />
                            WhatsApp
                            <span class="tabular-nums">{{
                                formattedPhone(props.whatsapp!)
                            }}</span>
                        </a>
                    </li>
                    <li>
                        <a
                            href="#libro-de-reclamaciones"
                            class="inline-flex min-h-11 items-center gap-2 underline-offset-4 hover:underline"
                        >
                            <BookOpen class="size-4" aria-hidden="true" />
                            Libro de Reclamaciones
                        </a>
                    </li>
                    <li v-if="!isLoggedIn">
                        <a
                            :href="loginHref"
                            class="inline-flex min-h-11 items-center text-muted-foreground underline-offset-4 hover:underline"
                        >
                            Ingreso del personal
                        </a>
                    </li>
                </ul>
            </div>
        </div>
        <div class="border-t border-border">
            <p
                class="mx-auto max-w-screen-2xl px-4 py-4 text-xs text-muted-foreground sm:px-6"
            >
                © {{ year }} {{ name }} · Tienda en línea con Hyper
            </p>
        </div>
    </footer>
</template>
