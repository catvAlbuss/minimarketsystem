<script setup lang="ts">
import { Head, router } from '@inertiajs/vue3';
import { CalendarRange, LoaderCircle } from 'lucide-vue-next';
import { computed, ref } from 'vue';
import RoutePlate from '@/components/hyper/RoutePlate.vue';
import AppLayout from '@/layouts/AppLayout.vue';
import { formatDay } from '@/lib/format';
import { type BreadcrumbItem } from '@/types';

/**
 * Marco de un reporte: letrero con el título, filtro de período (atajos de un toque + fechas), cifras
 * del período y el contenido. Mientras el servidor responde, el contenido se atenúa y no salta.
 */
const props = defineProps<{
    title: string;
    description: string;
    href: string;
    // Rango del reporte (el servidor lo acota a un año como máximo).
    period?: { from: string; to: string };
}>();

const from = ref(props.period?.from ?? '');
const to = ref(props.period?.to ?? '');
const loading = ref(false);

const applyPeriod = () => {
    router.get(
        props.href,
        { from: from.value || undefined, to: to.value || undefined },
        {
            preserveScroll: true,
            onStart: () => (loading.value = true),
            onFinish: () => (loading.value = false),
        },
    );
};

/** Fecha local en ISO (sin desfase de zona horaria). */
const iso = (date: Date) =>
    `${date.getFullYear()}-${String(date.getMonth() + 1).padStart(2, '0')}-${String(date.getDate()).padStart(2, '0')}`;

const presets = computed(() => {
    const today = new Date();
    const daysAgo = (days: number) => {
        const d = new Date(today);
        d.setDate(d.getDate() - days);

        return iso(d);
    };

    return [
        { label: 'Hoy', from: iso(today), to: iso(today) },
        { label: '7 días', from: daysAgo(6), to: iso(today) },
        { label: '30 días', from: daysAgo(29), to: iso(today) },
        {
            label: 'Este mes',
            from: iso(new Date(today.getFullYear(), today.getMonth(), 1)),
            to: iso(today),
        },
    ];
});

const isActivePreset = (preset: { from: string; to: string }) =>
    props.period?.from === preset.from && props.period?.to === preset.to;

const choosePreset = (preset: { from: string; to: string }) => {
    from.value = preset.from;
    to.value = preset.to;
    applyPeriod();
};

const periodLabel = computed(() =>
    props.period
        ? `Del ${formatDay(props.period.from)} al ${formatDay(props.period.to)}`
        : '',
);

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Reportes', href: props.href },
    { title: props.title, href: props.href },
];

const fieldClass =
    'h-11 w-full rounded-md border border-input bg-card px-3 text-base text-foreground tabular-nums focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/35 focus-visible:outline-none';
</script>

<template>
    <Head :title="title" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <div class="space-y-6">
            <RoutePlate as="h1" :title="title" :subtitle="description" />

            <form
                v-if="period"
                class="flex flex-col gap-4 rounded-lg border border-border bg-card p-4 lg:flex-row lg:items-end lg:justify-between"
                aria-label="Período del reporte"
                @submit.prevent="applyPeriod"
            >
                <fieldset class="grid gap-1.5">
                    <legend
                        class="mb-1.5 text-sm font-semibold text-foreground"
                    >
                        Período
                    </legend>
                    <div class="flex flex-wrap gap-2">
                        <button
                            v-for="preset in presets"
                            :key="preset.label"
                            type="button"
                            class="h-11 rounded-md border px-4 text-base font-semibold transition-colors"
                            :class="
                                isActivePreset(preset)
                                    ? 'border-brand bg-brand text-brand-foreground'
                                    : 'border-input bg-card text-foreground hover:bg-accent'
                            "
                            :aria-pressed="isActivePreset(preset)"
                            :disabled="loading"
                            @click="choosePreset(preset)"
                        >
                            {{ preset.label }}
                        </button>
                    </div>
                </fieldset>

                <div class="grid grid-cols-2 items-end gap-3 sm:flex">
                    <label
                        class="grid gap-1.5 text-sm font-semibold text-foreground"
                    >
                        Desde
                        <input
                            v-model="from"
                            type="date"
                            required
                            :class="fieldClass"
                        />
                    </label>
                    <label
                        class="grid gap-1.5 text-sm font-semibold text-foreground"
                    >
                        Hasta
                        <input
                            v-model="to"
                            type="date"
                            required
                            :min="from"
                            :class="fieldClass"
                        />
                    </label>
                    <button
                        type="submit"
                        class="col-span-2 inline-flex h-11 items-center justify-center gap-2 rounded-md bg-brand px-4 text-base font-semibold text-brand-foreground hover:bg-brand/90 disabled:opacity-60"
                        :disabled="loading"
                    >
                        <LoaderCircle
                            v-if="loading"
                            class="size-5 animate-spin"
                            aria-hidden="true"
                        />
                        <CalendarRange
                            v-else
                            class="size-5"
                            aria-hidden="true"
                        />
                        Ver período
                    </button>
                </div>
            </form>

            <p
                v-if="period"
                class="text-sm text-muted-foreground"
                aria-live="polite"
            >
                {{ loading ? 'Cargando el período…' : periodLabel }}
            </p>

            <section
                v-if="$slots.stats"
                aria-label="Resumen del período"
                class="grid overflow-hidden rounded-lg border border-border bg-card transition-opacity sm:auto-cols-fr sm:grid-flow-col [&>*+*]:border-t [&>*+*]:border-border sm:[&>*+*]:border-t-0 sm:[&>*+*]:border-l"
                :class="loading ? 'opacity-50' : ''"
            >
                <slot name="stats" />
            </section>

            <section
                class="relative animate-rise overflow-hidden rounded-lg border border-border bg-card transition-opacity"
                :class="loading ? 'opacity-50' : ''"
                :aria-busy="loading"
            >
                <span
                    v-if="loading"
                    aria-hidden="true"
                    class="absolute inset-x-0 top-0 h-1 animate-pulse bg-now"
                />
                <slot />
            </section>
        </div>
    </AppLayout>
</template>
