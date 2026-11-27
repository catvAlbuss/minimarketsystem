<script setup lang="ts">
import { House, LayoutGrid, Search, ShoppingCart } from 'lucide-vue-next';

/** Barra inferior fija del celular: lo que el cliente busca con el pulgar. */
defineProps<{ cartCount: number; cartBump: number }>();

const emit = defineEmits<{
    home: [];
    categories: [];
    search: [];
    cart: [];
}>();

const tab =
    'flex min-h-14 flex-1 flex-col items-center justify-center gap-0.5 text-xs font-medium text-muted-foreground transition-colors active:text-foreground';
</script>

<template>
    <nav
        class="fixed inset-x-0 bottom-0 z-40 border-t border-border bg-card pb-[env(safe-area-inset-bottom)] md:hidden"
        aria-label="Navegación de la tienda"
    >
        <div class="flex">
            <button type="button" :class="tab" @click="emit('home')">
                <House class="size-5" aria-hidden="true" />
                Inicio
            </button>
            <button type="button" :class="tab" @click="emit('categories')">
                <LayoutGrid class="size-5" aria-hidden="true" />
                Categorías
            </button>
            <button type="button" :class="tab" @click="emit('search')">
                <Search class="size-5" aria-hidden="true" />
                Buscar
            </button>
            <button
                type="button"
                :class="[tab, cartCount > 0 ? 'text-foreground' : '']"
                :aria-label="`Carrito, ${cartCount} ${cartCount === 1 ? 'producto' : 'productos'}`"
                @click="emit('cart')"
            >
                <span class="relative">
                    <ShoppingCart class="size-5" aria-hidden="true" />
                    <span
                        v-if="cartCount > 0"
                        :key="cartBump"
                        class="badge-bump absolute -top-2 -right-3 flex h-5 min-w-5 items-center justify-center rounded-full bg-brand px-1 text-[0.6875rem] font-bold text-brand-foreground tabular-nums"
                        aria-hidden="true"
                        >{{ cartCount > 99 ? '99+' : cartCount }}</span
                    >
                </span>
                Carrito
            </button>
        </div>
    </nav>
</template>

<style scoped>
.badge-bump {
    animation: bump 380ms cubic-bezier(0.16, 1, 0.3, 1);
}

@keyframes bump {
    0% {
        transform: scale(0.6);
    }
    50% {
        transform: scale(1.2);
    }
    100% {
        transform: scale(1);
    }
}
</style>
