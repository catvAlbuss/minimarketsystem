<script setup lang="ts">
/**
 * La ruta del día (gesto propio del letrero de ruta): el día de la caja como un recorrido con paradas.
 * La línea solo corre en horizontal; la parada actual va en el amarillo "ahora"; lo anulado se estampa.
 * En pantallas angostas la ruta corre en vertical, con las mismas paradas.
 */
export type RouteStop = {
    key: string;
    label: string;
    time?: string | null;
    amount?: string | null;
    state: 'done' | 'now' | 'pending' | 'void';
    note?: string | null;
};

defineProps<{ stops: RouteStop[]; ink?: string }>();
</script>

<template>
    <ol
        class="grid gap-0 sm:auto-cols-fr sm:grid-flow-col"
        :style="{ '--line': ink ?? 'var(--brand)' }"
    >
        <li
            v-for="(stop, index) in stops"
            :key="stop.key"
            class="relative flex gap-3 pb-6 sm:block sm:pr-4 sm:pb-0"
        >
            <!-- tramo de línea hacia la siguiente parada -->
            <span
                v-if="index < stops.length - 1"
                aria-hidden="true"
                class="absolute top-4 left-[0.6rem] h-full w-1 sm:top-[0.6rem] sm:left-4 sm:h-1 sm:w-full"
                :style="{
                    background:
                        stop.state === 'done' ? 'var(--line)' : 'var(--border)',
                }"
            />
            <span
                aria-hidden="true"
                class="relative z-10 mt-0.5 grid size-5 shrink-0 place-items-center rounded-full border-4 bg-card"
                :class="{
                    'border-[var(--line)]': stop.state === 'done',
                    'border-now bg-now ring-4 ring-now/30':
                        stop.state === 'now',
                    'border-border': stop.state === 'pending',
                    'border-destructive': stop.state === 'void',
                }"
            />
            <div class="min-w-0 sm:mt-3">
                <p
                    class="plate-title text-base"
                    :class="
                        stop.state === 'pending'
                            ? 'text-muted-foreground'
                            : 'text-foreground'
                    "
                >
                    {{ stop.label }}
                    <span
                        v-if="stop.state === 'void'"
                        class="ml-1 inline-block -rotate-3 rounded border-2 border-destructive px-1 text-xs text-destructive"
                        >Anulada</span
                    >
                </p>
                <p
                    v-if="stop.amount"
                    class="figure-poster mt-1 text-2xl text-foreground"
                >
                    {{ stop.amount }}
                </p>
                <p class="mt-0.5 text-sm text-muted-foreground">
                    <span v-if="stop.time">{{ stop.time }}</span>
                    <span v-if="stop.time && stop.note"> · </span>
                    <span v-if="stop.note">{{ stop.note }}</span>
                </p>
            </div>
        </li>
    </ol>
</template>
