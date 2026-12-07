<script setup lang="ts">
import { Head, useForm } from '@inertiajs/vue3';
import { Ban, Clock, Plus, Trash2, Vote, Wine } from 'lucide-vue-next';
import { ref } from 'vue';
import AlcoholSettingsController from '@/actions/App/Http/Controllers/AlcoholSettingsController';
import RoutePlate from '@/components/hyper/RoutePlate.vue';
import InputError from '@/components/InputError.vue';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { useAlerts } from '@/composables/useAlerts';
import AppLayout from '@/layouts/AppLayout.vue';
import SettingsLayout from '@/layouts/settings/Layout.vue';

/**
 * Venta de alcohol (docs/04 §12): horario que permite la ordenanza del distrito y fechas de ley seca.
 * Se aplica en la caja y en la tienda online a los productos marcados como bebida alcohólica.
 */
type DryLaw = { from: string; to: string; reason: string | null };

const props = defineProps<{
    rules: {
        hours_from: string | null;
        hours_to: string | null;
        dry_laws: DryLaw[];
    };
    blocked_now: string | null;
}>();

const alerts = useAlerts();
const limitHours = ref(
    props.rules.hours_from !== null && props.rules.hours_to !== null,
);
const form = useForm({
    hours_from: props.rules.hours_from ?? '08:00',
    hours_to: props.rules.hours_to ?? '23:00',
    dry_laws: props.rules.dry_laws.map((law) => ({
        ...law,
        reason: law.reason ?? '',
    })),
});

const electionDay = ref('');

/** Día de elecciones: la ley seca va de las 8:00 del día anterior a las 8:00 del día siguiente. */
const addElection = (): void => {
    if (!electionDay.value) {
        return;
    }
    const day = new Date(`${electionDay.value}T12:00:00`);
    const shift = (days: number): string => {
        const other = new Date(day);
        other.setDate(other.getDate() + days);

        return `${other.getFullYear()}-${String(other.getMonth() + 1).padStart(2, '0')}-${String(other.getDate()).padStart(2, '0')}T08:00`;
    };
    form.dry_laws.push({
        from: shift(-1),
        to: shift(1),
        reason: 'Elecciones',
    });
    electionDay.value = '';
};

const addCustom = (): void => {
    form.dry_laws.push({ from: '', to: '', reason: '' });
};

const errorOf = (index: number, field: keyof DryLaw): string | undefined =>
    (form.errors as Record<string, string | undefined>)[
        `dry_laws.${index}.${field}`
    ];

const save = () =>
    form
        .transform((data) => ({
            hours_from: limitHours.value ? data.hours_from : null,
            hours_to: limitHours.value ? data.hours_to : null,
            dry_laws: data.dry_laws,
        }))
        .put(AlcoholSettingsController.update.url(), {
            preserveScroll: true,
            onSuccess: () => void alerts.toast('Venta de alcohol guardada'),
        });
</script>

<template>
    <AppLayout
        :breadcrumbs="[
            { title: 'Venta de alcohol', href: '/settings/alcohol' },
        ]"
    >
        <Head title="Venta de alcohol" />

        <SettingsLayout>
            <div class="space-y-6">
                <RoutePlate
                    title="Venta de alcohol"
                    subtitle="El horario de tu distrito y la ley seca. Se aplican en la caja y en la tienda online a los productos marcados como bebida alcohólica."
                />

                <p
                    v-if="blocked_now"
                    class="flex gap-3 rounded-lg border border-destructive/40 bg-destructive/10 p-4 text-sm font-semibold"
                    role="status"
                >
                    <Ban class="size-5 shrink-0 text-destructive" />
                    Ahora mismo no se vende alcohol. {{ blocked_now }}
                </p>

                <form class="space-y-8" @submit.prevent="save">
                    <section class="space-y-4">
                        <h2
                            class="flex items-center gap-2 text-lg font-semibold"
                        >
                            <Clock class="size-5 text-brand" />
                            Horario permitido
                        </h2>
                        <label
                            class="flex min-h-11 items-center gap-3 font-semibold"
                        >
                            <input
                                v-model="limitHours"
                                type="checkbox"
                                class="size-5 accent-[var(--brand)]"
                            />
                            Mi distrito limita el horario de venta de alcohol
                        </label>
                        <div
                            v-if="limitHours"
                            class="grid max-w-md grid-cols-2 gap-4"
                        >
                            <div class="grid gap-2">
                                <Label for="hours_from">Desde</Label>
                                <Input
                                    id="hours_from"
                                    v-model="form.hours_from"
                                    type="time"
                                />
                                <InputError :message="form.errors.hours_from" />
                            </div>
                            <div class="grid gap-2">
                                <Label for="hours_to">Hasta</Label>
                                <Input
                                    id="hours_to"
                                    v-model="form.hours_to"
                                    type="time"
                                />
                                <InputError :message="form.errors.hours_to" />
                            </div>
                            <p class="col-span-2 text-sm text-muted-foreground">
                                Revisa la ordenanza de tu municipalidad. Si el
                                cierre es de madrugada (p. ej. hasta las 02:00),
                                se entiende que cruza la medianoche.
                            </p>
                        </div>
                        <p v-else class="text-sm text-muted-foreground">
                            Sin límite de horario: se vende alcohol a cualquier
                            hora (salvo ley seca).
                        </p>
                    </section>

                    <section class="space-y-4">
                        <h2
                            class="flex items-center gap-2 text-lg font-semibold"
                        >
                            <Wine class="size-5 text-brand" />
                            Ley seca
                        </h2>
                        <p class="text-sm text-muted-foreground">
                            En elecciones, la ley prohíbe vender alcohol desde
                            las 8:00 del día anterior hasta las 8:00 del día
                            siguiente. Las fechas pasadas se borran solas.
                        </p>

                        <div class="flex flex-wrap items-end gap-3">
                            <div class="grid gap-2">
                                <Label for="election_day"
                                    >Día de elecciones</Label
                                >
                                <Input
                                    id="election_day"
                                    v-model="electionDay"
                                    type="date"
                                    class="w-auto"
                                />
                            </div>
                            <button
                                type="button"
                                class="inline-flex min-h-11 items-center gap-2 rounded-lg border px-4 font-semibold disabled:opacity-60"
                                :disabled="!electionDay"
                                @click="addElection"
                            >
                                <Vote class="size-5" />
                                Agregar ley seca por elecciones
                            </button>
                            <button
                                type="button"
                                class="inline-flex min-h-11 items-center gap-2 rounded-lg px-4 font-semibold underline underline-offset-2"
                                @click="addCustom"
                            >
                                <Plus class="size-5" />
                                Otras fechas
                            </button>
                        </div>

                        <ul v-if="form.dry_laws.length" class="space-y-3">
                            <li
                                v-for="(law, index) in form.dry_laws"
                                :key="index"
                                class="grid gap-3 rounded-lg border p-3 sm:grid-cols-[1fr_1fr_1fr_auto] sm:items-end"
                            >
                                <div class="grid gap-1.5">
                                    <Label :for="`law-from-${index}`"
                                        >Desde</Label
                                    >
                                    <Input
                                        :id="`law-from-${index}`"
                                        v-model="law.from"
                                        type="datetime-local"
                                    />
                                    <InputError
                                        :message="errorOf(index, 'from')"
                                    />
                                </div>
                                <div class="grid gap-1.5">
                                    <Label :for="`law-to-${index}`"
                                        >Hasta</Label
                                    >
                                    <Input
                                        :id="`law-to-${index}`"
                                        v-model="law.to"
                                        type="datetime-local"
                                    />
                                    <InputError
                                        :message="errorOf(index, 'to')"
                                    />
                                </div>
                                <div class="grid gap-1.5">
                                    <Label :for="`law-reason-${index}`"
                                        >Motivo</Label
                                    >
                                    <Input
                                        :id="`law-reason-${index}`"
                                        v-model="law.reason"
                                        maxlength="60"
                                        placeholder="Ej.: Elecciones"
                                    />
                                </div>
                                <button
                                    type="button"
                                    class="inline-flex size-11 items-center justify-center rounded-md text-muted-foreground hover:bg-secondary hover:text-destructive"
                                    :aria-label="`Quitar la ley seca ${index + 1}`"
                                    @click="form.dry_laws.splice(index, 1)"
                                >
                                    <Trash2 class="size-5" />
                                </button>
                            </li>
                        </ul>
                        <p v-else class="text-sm text-muted-foreground">
                            No hay fechas de ley seca registradas.
                        </p>
                    </section>

                    <button
                        type="submit"
                        :disabled="form.processing"
                        class="inline-flex min-h-11 items-center rounded-lg bg-brand px-5 font-semibold text-brand-foreground disabled:opacity-60"
                    >
                        {{ form.processing ? 'Guardando…' : 'Guardar' }}
                    </button>
                </form>
            </div>
        </SettingsLayout>
    </AppLayout>
</template>
