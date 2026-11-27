<script setup lang="ts">
import { router, usePage } from '@inertiajs/vue3';
import { LogOut, ShieldCheck } from 'lucide-vue-next';
import { computed } from 'vue';
import { stop as stopImpersonation } from '@/routes/impersonation';

/** Sesión de soporte de Hyper: siempre visible en la franja del riel, con salida a un toque. */
const page = usePage();
const admin = computed(() => page.props.impersonatedBy as string | null);
const stop = () => router.post(stopImpersonation.url());
</script>

<template>
    <div
        v-if="admin"
        role="status"
        class="flex flex-wrap items-center justify-center gap-x-4 gap-y-1 border-b border-sidebar-border bg-rail px-4 py-1 text-sm text-rail-foreground"
    >
        <span class="inline-flex items-center gap-2">
            <ShieldCheck class="size-4 shrink-0 text-now" aria-hidden="true" />
            Sesión de soporte de Hyper ({{ admin }}): solo lectura.
        </span>
        <button
            type="button"
            class="inline-flex min-h-11 items-center gap-2 rounded-md px-3 font-semibold text-rail-foreground underline underline-offset-4 hover:bg-sidebar-accent"
            @click="stop"
        >
            <LogOut class="size-4" aria-hidden="true" />
            Salir del modo soporte
        </button>
    </div>
</template>
