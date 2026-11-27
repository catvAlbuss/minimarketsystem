<script setup lang="ts">
import { MessageCircle, Package } from 'lucide-vue-next';
import { ref } from 'vue';
import type { Promotion } from '@/composables/useStorefront';
import { amount, whatsappLink } from './format';

/**
 * Tarjeta de combo para la góndola "Combos". El checkout en línea aún no acepta combos,
 * así que la acción es pedirlo por WhatsApp (si la tienda lo tiene) o verlo en la tienda.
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
        class="flex h-full overflow-hidden rounded-lg border border-border bg-card text-card-foreground"
    >
        <div
            class="relative w-28 shrink-0 bg-secondary sm:w-32 dark:bg-foreground/90"
        >
            <img
                v-if="promotion.image && !imageFailed"
                :src="promotion.image"
                :alt="promotion.name_promotion"
                loading="lazy"
                decoding="async"
                class="h-full w-full object-cover"
                @error="imageFailed = true"
            />
            <div
                v-else
                class="flex h-full items-center justify-center text-muted-foreground dark:text-background/70"
            >
                <Package class="size-8" aria-hidden="true" />
            </div>
        </div>

        <div class="flex min-w-0 flex-1 flex-col gap-2 p-3">
            <h3 class="line-clamp-2 text-base leading-tight font-semibold">
                {{ promotion.name_promotion }}
            </h3>
            <p class="text-xs text-muted-foreground">
                {{ promotion.items_count }}
                {{ promotion.items_count === 1 ? 'producto' : 'productos' }}:
                {{
                    promotion.items
                        .slice(0, visibleItems)
                        .map((item) => item.name)
                        .join(', ')
                }}<template v-if="promotion.items.length > visibleItems">
                    y {{ promotion.items.length - visibleItems }} más</template
                >
            </p>
            <div class="mt-auto flex items-end justify-between gap-2">
                <p class="flex items-baseline gap-1 leading-none">
                    <span class="text-sm font-semibold">S/</span>
                    <span class="figure-poster text-[1.75rem]">{{
                        amount(promotion.price)
                    }}</span>
                </p>
                <a
                    v-if="orderLink()"
                    :href="orderLink()!"
                    target="_blank"
                    rel="noopener"
                    class="inline-flex h-11 items-center gap-1.5 rounded-md border-2 border-brand px-3 text-sm font-semibold transition-colors hover:bg-secondary"
                >
                    <MessageCircle class="size-4" aria-hidden="true" />
                    Pedir
                    <span class="sr-only">
                        {{ promotion.name_promotion }} por WhatsApp</span
                    >
                </a>
                <span v-else class="text-xs text-muted-foreground"
                    >En tienda</span
                >
            </div>
        </div>
    </article>
</template>
