<script setup lang="ts">
import { RotateCw, WifiOff } from 'lucide-vue-next';
import { Button } from '@/components/ui/button';

/** Aviso de lista que no se pudo actualizar (sin conexión), con la acción para reintentar. */
defineEmits<{ retry: [] }>();
</script>

<template>
    <div
        role="alert"
        class="flex flex-wrap items-center gap-3 rounded-md bg-destructive/10 px-4 py-3 text-sm text-foreground ring-1 ring-destructive/30 ring-inset"
    >
        <WifiOff aria-hidden="true" class="size-5 shrink-0 text-destructive" />
        <p class="min-w-0 flex-1">
            No se pudo actualizar la lista. Revisa tu conexión a internet.
        </p>
        <Button
            type="button"
            variant="outline"
            class="h-11"
            @click="$emit('retry')"
        >
            <RotateCw aria-hidden="true" />
            Reintentar
        </Button>
    </div>
</template>
