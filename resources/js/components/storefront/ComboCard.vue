<script setup lang="ts">
import { MessageCircle, Package, Store } from 'lucide-vue-next';
import { ref } from 'vue';
import type { Promotion } from '@/composables/useStorefront';
import { amount, whatsappLink } from './format';

/**
 * Combo como banner oscuro (asfalto): nombre en letrero, qué trae, sticker de precio amarillo y
 * la foto o, sin foto, las miniaturas de sus productos. El checkout en línea aún no acepta
 * combos, así que la acción es pedirlo por WhatsApp (si la tienda lo tiene) o verlo en tienda.
 */
const props = defineProps<{
    promotion: Promotion;
    whatsapp: string | null;
}>();

const imageFailed = ref(false);
const visibleItems = 3;

const orderLink = () =>
    whatsappLink(
        props.whatsapp,
        `Hola, quiero pedir el combo "${props.promotion.name_promotion}".`,
    );
</script>

<template>
    <article
        class="grid h-full min-h-56 grid-cols-[minmax(0,1fr)_9rem] overflow-hidden rounded-2xl bg-rail text-rail-foreground sm:grid-cols-[minmax(0,1fr)_12rem] dark:ring-1 dark:ring-border"
    >
        <div class="flex min-w-0 flex-col gap-3 p-5">
            <span
                class="plate-title self-start rounded-sm bg-brand px-2 py-1 text-xs text-brand-foreground"
                >Combo · {{ promotion.items_count }}
                {{
                    promotion.items_count === 1 ? 'producto' : 'productos'
                }}</span
            >
            <h3 class="plate-title line-clamp-2 text-2xl leading-[0.95]">
                {{ promotion.name_promotion }}
            </h3>
            <p class="line-clamp-2 text-sm text-rail-muted">
                {{
                    promotion.items
                        .slice(0, visibleItems)
                        .map((item) => item.name)
                        .join(' + ')
                }}<template v-if="promotion.items.length > visibleItems">
                    y {{ promotion.items.length - visibleItems }} más</template
                >
            </p>
            <div class="mt-auto flex flex-wrap items-center gap-3">
                <p
                    class="inline-flex items-baseline gap-0.5 rounded-md bg-now px-2.5 pt-1.5 pb-1 leading-none text-now-foreground"
                >
                    <span class="sr-only">Precio del combo</span>
                    <span class="text-sm font-bold">S/</span>
                    <span class="figure-poster text-[2rem]">{{
                        amount(promotion.price)
                    }}</span>
                </p>
                <a
                    v-if="orderLink()"
                    :href="orderLink()!"
                    target="_blank"
                    rel="noopener"
                    class="inline-flex h-11 items-center gap-1.5 rounded-full bg-rail-foreground px-4 text-sm font-bold text-rail transition-transform hover:scale-[1.03]"
                >
                    <MessageCircle class="size-4" aria-hidden="true" />
                    Pedir
                    <span class="sr-only">
                        {{ promotion.name_promotion }} por WhatsApp</span
                    >
                </a>
                <span
                    v-else
                    class="inline-flex items-center gap-1.5 text-sm font-semibold text-rail-muted"
                >
                    <Store class="size-4" aria-hidden="true" />
                    Solo en tienda
                </span>
            </div>
        </div>

        <div class="relative bg-rail-foreground/8">
            <img
                v-if="promotion.image && !imageFailed"
                :src="promotion.image"
                :alt="promotion.name_promotion"
                loading="lazy"
                decoding="async"
                class="absolute inset-0 h-full w-full object-cover"
                @error="imageFailed = true"
            />
            <div
                v-else
                class="flex h-full items-center justify-center text-rail-muted"
                aria-hidden="true"
            >
                <Package class="size-16" :stroke-width="1.25" />
            </div>
        </div>
    </article>
</template>
