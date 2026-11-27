<script setup lang="ts">
import { CircleAlert, PackageX } from 'lucide-vue-next';
import { computed } from 'vue';
import StateBadge from './StateBadge.vue';

/**
 * Stock de una sucursal: agotado (0) y bajo (hasta 5, el mismo umbral que usa Compras para reponer)
 * se marcan con color, icono y texto.
 */
const props = withDefaults(
    defineProps<{ stock: number | string; lowAt?: number }>(),
    { lowAt: 5 },
);

const quantity = computed(() => Number(props.stock) || 0);
</script>

<template>
    <StateBadge
        v-if="quantity <= 0"
        tone="danger"
        :icon="PackageX"
        label="Agotado"
    />
    <span v-else class="inline-flex items-center gap-2 tabular-nums">
        <span class="font-semibold text-foreground">{{ quantity }}</span>
        <StateBadge
            v-if="quantity <= lowAt"
            tone="warn"
            :icon="CircleAlert"
            label="Bajo"
        />
    </span>
</template>
