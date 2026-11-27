<script setup lang="ts">
import { computed } from 'vue';
import { saleStatus } from '@/components/people/saleStatus';

/**
 * Estado de una venta: punto + texto. Los estados anulados se estampan (sello girado, como un boleto
 * marcado) en lugar de esconderse.
 */
const props = defineProps<{ status: string }>();

const info = computed(() => saleStatus(props.status));
</script>

<template>
    <span
        v-if="info.stamp"
        class="plate-title inline-block -rotate-3 rounded border-2 border-destructive px-1.5 py-0.5 text-sm text-destructive"
        >{{ info.stamp }}</span
    >
    <span
        v-else
        class="inline-flex items-center gap-1.5 rounded-md px-2 py-1 text-sm font-semibold"
        :class="{
            'bg-success/12 text-foreground': info.tone === 'done',
            'bg-now text-now-foreground': info.tone === 'now',
            'bg-secondary text-secondary-foreground': info.tone === 'moving',
        }"
    >
        <span
            aria-hidden="true"
            class="size-2 rounded-full"
            :class="{
                'bg-success': info.tone === 'done',
                'bg-now-foreground': info.tone === 'now',
                'bg-brand': info.tone === 'moving',
            }"
        />
        {{ info.label }}
    </span>
</template>
