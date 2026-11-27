<script setup lang="ts">
import { ChevronDown, MapPin } from 'lucide-vue-next';

/** Disparador de "¿Dónde recibes?": en la cabecera (PC) y como franja bajo ella (celular). */
defineProps<{
    branchName: string | null;
    loading: boolean;
    variant: 'header' | 'bar';
}>();

const emit = defineEmits<{ open: [] }>();
</script>

<template>
    <button
        type="button"
        aria-haspopup="dialog"
        :disabled="loading"
        class="flex min-h-11 items-center gap-2 text-left transition-colors"
        :class="
            variant === 'header'
                ? 'max-w-52 rounded-lg px-2 hover:bg-secondary'
                : 'w-full'
        "
        @click="emit('open')"
    >
        <MapPin class="size-5 shrink-0" aria-hidden="true" />
        <span class="min-w-0 flex-1 leading-tight">
            <span class="block text-xs text-muted-foreground"
                >¿Dónde recibes?</span
            >
            <span
                v-if="loading"
                class="mt-0.5 block h-4 w-28 animate-pulse rounded-sm bg-muted"
            />
            <span v-else class="block truncate text-sm font-bold">{{
                branchName ?? 'Elige tu sede'
            }}</span>
        </span>
        <ChevronDown
            class="size-4 shrink-0 text-muted-foreground"
            aria-hidden="true"
        />
    </button>
</template>
