<script setup lang="ts">
import { Clock, MessageCircle, Truck, Wallet } from 'lucide-vue-next';
import { whatsappLink } from './format';

/** Barra de anuncio en el color de la marca: horario, cómo se entrega y WhatsApp si lo hay. */
const props = defineProps<{
    /** Horario de la marca o, si no lo cargó, el de la sede ("Hoy de 08:00 a 22:00"). */
    hoursText: string | null;
    whatsapp: string | null;
    storeName: string;
}>();

const formattedPhone = (phone: string) =>
    phone.replace(/^(\d{3})(\d{3})(\d{3})$/, '$1 $2 $3');
const whatsappHref = () =>
    whatsappLink(
        props.whatsapp,
        `Hola ${props.storeName}, quiero hacer un pedido.`,
    );
</script>

<template>
    <div class="bg-brand text-brand-foreground">
        <ul
            class="mx-auto flex h-9 max-w-screen-2xl items-center justify-center gap-x-8 overflow-hidden px-4 text-[0.8125rem] font-semibold sm:px-6 md:justify-between"
        >
            <li
                v-if="hoursText"
                class="hidden items-center gap-1.5 truncate md:flex"
            >
                <Clock class="size-4 shrink-0" aria-hidden="true" />
                {{ hoursText }}
            </li>
            <li class="flex items-center gap-1.5 truncate">
                <Truck class="size-4 shrink-0" aria-hidden="true" />
                Delivery y recojo en tienda
            </li>
            <li
                v-if="!whatsappHref()"
                class="hidden items-center gap-1.5 truncate lg:flex"
            >
                <Wallet class="size-4 shrink-0" aria-hidden="true" />
                Paga con Yape, Plin, efectivo o tarjeta
            </li>
            <li v-if="whatsappHref()" class="hidden sm:block">
                <a
                    :href="whatsappHref()!"
                    target="_blank"
                    rel="noopener"
                    class="flex items-center gap-1.5 underline-offset-4 hover:underline focus-visible:outline-brand-foreground"
                >
                    <MessageCircle class="size-4 shrink-0" aria-hidden="true" />
                    Pide por WhatsApp
                    <span class="tabular-nums">{{
                        formattedPhone(whatsapp!)
                    }}</span>
                </a>
            </li>
        </ul>
    </div>
</template>
