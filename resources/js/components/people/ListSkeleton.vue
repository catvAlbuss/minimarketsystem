<script setup lang="ts">
/** Filas de espera mientras el servidor responde (buscar, filtrar, cambiar de página). */
withDefaults(defineProps<{ rows?: number }>(), { rows: 6 });
</script>

<template>
    <ul class="divide-y divide-border" aria-hidden="true">
        <li
            v-for="row in rows"
            :key="row"
            class="flex items-center gap-4 px-4 py-4"
        >
            <span
                class="size-10 shrink-0 animate-pulse rounded-full bg-muted"
            />
            <span class="grid flex-1 gap-2">
                <span
                    class="h-4 animate-pulse rounded bg-muted"
                    :style="{ width: `${40 + ((row * 17) % 40)}%` }"
                />
                <span class="h-3 w-1/4 animate-pulse rounded bg-muted" />
            </span>
            <span
                class="hidden h-4 w-20 animate-pulse rounded bg-muted sm:block"
            />
        </li>
    </ul>
</template>
