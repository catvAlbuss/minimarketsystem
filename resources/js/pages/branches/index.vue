<script setup lang="ts">
import { Head, useForm } from '@inertiajs/vue3';
import {
    Clock,
    LoaderCircle,
    LocateFixed,
    MapPin,
    MapPinOff,
    Pencil,
    Plus,
    Store,
    Trash2,
} from 'lucide-vue-next';
import { computed, ref, watch } from 'vue';
import BranchController from '@/actions/App/Http/Controllers/BranchController';
import RoutePlate from '@/components/hyper/RoutePlate.vue';
import {
    controlClass,
    dangerRowActionClass,
    primaryButtonClass,
    rowActionClass,
    secondaryButtonClass,
} from '@/components/people/controls';
import EmptyRows from '@/components/people/EmptyRows.vue';
import FigureStrip from '@/components/people/FigureStrip.vue';
import FormField from '@/components/people/FormField.vue';
import FormSheet from '@/components/people/FormSheet.vue';
import StatePill from '@/components/people/StatePill.vue';
import { useAlerts } from '@/composables/useAlerts';
import AppLayout from '@/layouts/AppLayout.vue';
import { formatInteger } from '@/lib/format';
import { routeInk } from '@/lib/routeColors';
import { type BreadcrumbItem } from '@/types';

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Sedes', href: BranchController.index.url() },
];

type StaffOption = { id: number; name: string };

type Branch = {
    id: number;
    id_users: number | null;
    name: string;
    address: string;
    opening_time: string;
    closing_time: string;
    state: string;
    lat: number | null;
    lng: number | null;
    user?: { id: number; name: string; lastname: string | null } | null;
};

type Props = {
    branches: Branch[];
    users: StaffOption[];
};

const props = defineProps<Props>();
const branches = computed(() => props.branches);
const alerts = useAlerts();

const branchIds = computed(() => props.branches.map((b) => b.id));
const inkOf = (id: number) => routeInk(id, branchIds.value);
/** "09:00:00" → "09:00". */
const hour = (value: string | null) => (value ? value.slice(0, 5) : '—');

const figures = computed(() => [
    { label: 'Sedes', value: formatInteger(branches.value.length) },
    {
        label: 'Abiertas al público',
        value: formatInteger(
            branches.value.filter((b) => b.state === 'active').length,
        ),
        tone: 'success' as const,
    },
    {
        label: 'Sin ubicación para delivery',
        value: formatInteger(
            branches.value.filter((b) => b.lat === null || b.lng === null)
                .length,
        ),
        tone: branches.value.some((b) => b.lat === null || b.lng === null)
            ? ('attention' as const)
            : undefined,
    },
]);

// ── Formulario en panel lateral ──
const sheetOpen = ref(false);
const editingId = ref<number | null>(null);
const isEditing = computed(() => editingId.value !== null);

const form = useForm({
    id_users: props.users?.[0]?.id ?? '',
    address: '',
    name: '',
    opening_time: '',
    closing_time: '',
    state: 'active',
    // Ubicación: permite calcular la distancia de delivery en el servidor.
    lat: null as number | null,
    lng: null as number | null,
});

const locating = ref(false);
const locationError = ref('');

/** Toma la ubicación del dispositivo (pensado para registrarla estando en la tienda). */
const useCurrentLocation = (): void => {
    locationError.value = '';
    if (!('geolocation' in navigator)) {
        locationError.value =
            'Este navegador no da la ubicación. Escribe las coordenadas.';
        return;
    }
    locating.value = true;
    navigator.geolocation.getCurrentPosition(
        (position) => {
            form.lat = Number(position.coords.latitude.toFixed(7));
            form.lng = Number(position.coords.longitude.toFixed(7));
            locating.value = false;
        },
        () => {
            locationError.value =
                'No se pudo obtener la ubicación. Revisa el permiso del navegador o escribe las coordenadas.';
            locating.value = false;
        },
        { enableHighAccuracy: true, timeout: 10000 },
    );
};

const deleteForm = useForm({});
const deleteError = computed(
    () => (deleteForm.errors as Record<string, string | undefined>).delete,
);

const resetForm = (): void => {
    editingId.value = null;
    form.reset();
    form.clearErrors();
    form.id_users = props.users?.[0]?.id ?? '';
    locationError.value = '';
};

watch(sheetOpen, (open) => {
    if (!open) {
        resetForm();
    }
});

const startCreate = (): void => {
    resetForm();
    sheetOpen.value = true;
};

const startEdit = (branch: Branch): void => {
    editingId.value = branch.id;
    form.clearErrors();
    form.id_users = branch.id_users ?? props.users?.[0]?.id ?? '';
    form.name = branch.name;
    form.address = branch.address;
    form.opening_time = hour(branch.opening_time);
    form.closing_time = hour(branch.closing_time);
    form.state = branch.state;
    form.lat = branch.lat;
    form.lng = branch.lng;
    sheetOpen.value = true;
};

const submit = (): void => {
    const wasEditing = isEditing.value;
    const options = {
        preserveScroll: true,
        onSuccess: () => {
            sheetOpen.value = false;
            alerts.toast(wasEditing ? 'Sede actualizada' : 'Sede creada');
        },
    };
    if (isEditing.value && editingId.value !== null) {
        form.put(BranchController.update.url(editingId.value), options);
        return;
    }
    form.post(BranchController.store.url(), options);
};

const remove = async (branch: Branch): Promise<void> => {
    const confirmed = await alerts.confirm(
        `¿Eliminar la sede ${branch.name}?`,
        'Esta acción no se puede deshacer.',
        { confirmText: 'Sí, eliminar', danger: true },
    );
    if (!confirmed) {
        return;
    }

    deleteForm.delete(BranchController.destroy.url(branch.id), {
        preserveScroll: true,
        onSuccess: () => alerts.toast('Sede eliminada'),
    });
};

const managerName = (branch: Branch) =>
    branch.user
        ? `${branch.user.name} ${branch.user.lastname ?? ''}`.trim()
        : (props.users.find((u) => u.id === branch.id_users)?.name ??
          'Sin encargado');
</script>

<template>
    <Head title="Sedes" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <div class="space-y-6">
            <RoutePlate
                as="h1"
                title="Sedes"
                subtitle="Cada sede tiene su color: lo verás igual en ventas, stock y transferencias."
            >
                <button
                    type="button"
                    :class="primaryButtonClass"
                    @click="startCreate"
                >
                    <Plus class="size-5" aria-hidden="true" />
                    Nueva sede
                </button>
            </RoutePlate>

            <FigureStrip :figures="figures" />

            <p
                v-if="deleteError"
                role="alert"
                class="rounded-md border border-destructive/30 bg-destructive/10 px-4 py-3 text-base font-medium text-destructive"
            >
                {{ deleteError }}
            </p>

            <section
                aria-labelledby="branches-list-title"
                class="animate-rise overflow-hidden rounded-lg border border-border bg-card"
            >
                <h2
                    id="branches-list-title"
                    class="border-b border-border px-4 py-3 text-sm text-muted-foreground tabular-nums"
                >
                    Mostrando las {{ branches.length }} sedes
                </h2>

                <EmptyRows
                    v-if="branches.length === 0"
                    :icon="Store"
                    title="Aún no hay sedes"
                    text="Crea tu primera sede con su dirección y horario."
                >
                    <button
                        type="button"
                        :class="primaryButtonClass"
                        @click="startCreate"
                    >
                        <Plus class="size-5" aria-hidden="true" />
                        Crear la primera sede
                    </button>
                </EmptyRows>

                <template v-else>
                    <table class="hidden w-full text-base md:table">
                        <thead
                            class="border-b border-border bg-muted/50 text-left text-sm text-muted-foreground"
                        >
                            <tr>
                                <th scope="col" class="px-4 py-3 font-semibold">
                                    Sede
                                </th>
                                <th scope="col" class="px-4 py-3 font-semibold">
                                    Horario
                                </th>
                                <th
                                    scope="col"
                                    class="hidden px-4 py-3 font-semibold lg:table-cell"
                                >
                                    Encargado
                                </th>
                                <th scope="col" class="px-4 py-3 font-semibold">
                                    Delivery
                                </th>
                                <th scope="col" class="px-4 py-3 font-semibold">
                                    Estado
                                </th>
                                <th scope="col" class="px-4 py-3">
                                    <span class="sr-only">Acciones</span>
                                </th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-border">
                            <tr
                                v-for="branch in branches"
                                :key="branch.id"
                                class="hover:bg-muted/40"
                            >
                                <td class="px-4 py-2.5">
                                    <div class="flex items-center gap-3">
                                        <span
                                            aria-hidden="true"
                                            class="h-10 w-1.5 shrink-0 rounded-full"
                                            :style="{
                                                background: inkOf(branch.id),
                                            }"
                                        />
                                        <div class="min-w-0">
                                            <p
                                                class="plate-title truncate text-lg text-foreground"
                                            >
                                                {{ branch.name }}
                                            </p>
                                            <p
                                                class="max-w-80 truncate text-sm text-muted-foreground"
                                            >
                                                {{ branch.address }}
                                            </p>
                                        </div>
                                    </div>
                                </td>
                                <td
                                    class="px-4 py-2.5 text-sm whitespace-nowrap tabular-nums"
                                >
                                    {{ hour(branch.opening_time) }} –
                                    {{ hour(branch.closing_time) }}
                                </td>
                                <td
                                    class="hidden px-4 py-2.5 text-sm lg:table-cell"
                                >
                                    {{ managerName(branch) }}
                                </td>
                                <td class="px-4 py-2.5 text-sm">
                                    <span
                                        v-if="
                                            branch.lat !== null &&
                                            branch.lng !== null
                                        "
                                        class="inline-flex items-center gap-1.5"
                                    >
                                        <MapPin
                                            class="size-4 text-success"
                                            aria-hidden="true"
                                        />
                                        Con ubicación
                                    </span>
                                    <span
                                        v-else
                                        class="inline-flex items-center gap-1.5 rounded-md bg-now px-2 py-0.5 font-semibold text-now-foreground"
                                    >
                                        <MapPinOff
                                            class="size-4"
                                            aria-hidden="true"
                                        />
                                        Falta ubicación
                                    </span>
                                </td>
                                <td class="px-4 py-2.5">
                                    <StatePill :state="branch.state" />
                                </td>
                                <td class="px-2 py-1.5">
                                    <div class="flex justify-end gap-1">
                                        <button
                                            type="button"
                                            :class="rowActionClass"
                                            :disabled="deleteForm.processing"
                                            @click="startEdit(branch)"
                                        >
                                            <Pencil
                                                class="size-4"
                                                aria-hidden="true"
                                            />
                                            Editar
                                            <span class="sr-only">{{
                                                branch.name
                                            }}</span>
                                        </button>
                                        <button
                                            type="button"
                                            :class="dangerRowActionClass"
                                            :disabled="deleteForm.processing"
                                            @click="remove(branch)"
                                        >
                                            <Trash2
                                                class="size-4"
                                                aria-hidden="true"
                                            />
                                            <span class="sr-only"
                                                >Eliminar
                                                {{ branch.name }}</span
                                            >
                                        </button>
                                    </div>
                                </td>
                            </tr>
                        </tbody>
                    </table>

                    <ul class="divide-y divide-border md:hidden">
                        <li
                            v-for="branch in branches"
                            :key="branch.id"
                            class="p-4"
                        >
                            <div class="flex items-start gap-3">
                                <span
                                    aria-hidden="true"
                                    class="mt-0.5 h-12 w-1.5 shrink-0 rounded-full"
                                    :style="{ background: inkOf(branch.id) }"
                                />
                                <div class="min-w-0 flex-1">
                                    <p
                                        class="plate-title text-xl break-words text-foreground"
                                    >
                                        {{ branch.name }}
                                    </p>
                                    <p class="text-sm text-muted-foreground">
                                        {{ branch.address }}
                                    </p>
                                    <p
                                        class="mt-1 inline-flex items-center gap-1.5 text-sm tabular-nums"
                                    >
                                        <Clock
                                            class="size-4 text-muted-foreground"
                                            aria-hidden="true"
                                        />
                                        {{ hour(branch.opening_time) }} –
                                        {{ hour(branch.closing_time) }}
                                    </p>
                                    <div
                                        class="mt-1.5 flex flex-wrap items-center gap-x-3 gap-y-1.5"
                                    >
                                        <StatePill :state="branch.state" />
                                        <span
                                            v-if="
                                                branch.lat === null ||
                                                branch.lng === null
                                            "
                                            class="inline-flex items-center gap-1.5 rounded-md bg-now px-2 py-0.5 text-sm font-semibold text-now-foreground"
                                        >
                                            <MapPinOff
                                                class="size-4"
                                                aria-hidden="true"
                                            />
                                            Falta ubicación
                                        </span>
                                    </div>
                                </div>
                            </div>
                            <div class="mt-3 grid grid-cols-2 gap-2">
                                <button
                                    type="button"
                                    class="justify-center border border-input"
                                    :class="rowActionClass"
                                    @click="startEdit(branch)"
                                >
                                    <Pencil class="size-4" aria-hidden="true" />
                                    Editar
                                </button>
                                <button
                                    type="button"
                                    class="justify-center border border-destructive/30"
                                    :class="dangerRowActionClass"
                                    :disabled="deleteForm.processing"
                                    @click="remove(branch)"
                                >
                                    <Trash2 class="size-4" aria-hidden="true" />
                                    Eliminar
                                </button>
                            </div>
                        </li>
                    </ul>
                </template>
            </section>
        </div>

        <FormSheet
            v-model:open="sheetOpen"
            :title="isEditing ? 'Editar sede' : 'Nueva sede'"
            description="La ubicación sirve para calcular el costo del delivery."
            :submit-label="isEditing ? 'Guardar cambios' : 'Crear sede'"
            :processing="form.processing"
            @submit="submit"
        >
            <div class="grid gap-4 sm:grid-cols-2">
                <FormField
                    id="b-name"
                    class="sm:col-span-2"
                    label="Nombre de la sede"
                    :error="form.errors.name"
                >
                    <input
                        id="b-name"
                        v-model="form.name"
                        type="text"
                        required
                        placeholder="Ej.: Sede Centro"
                        :class="controlClass"
                        :aria-invalid="!!form.errors.name || undefined"
                    />
                </FormField>
                <FormField
                    id="b-address"
                    class="sm:col-span-2"
                    label="Dirección"
                    :error="form.errors.address"
                >
                    <input
                        id="b-address"
                        v-model="form.address"
                        type="text"
                        required
                        placeholder="Ej.: Av. Grau 450, Piura"
                        :class="controlClass"
                        :aria-invalid="!!form.errors.address || undefined"
                    />
                </FormField>
                <FormField
                    id="b-manager"
                    class="sm:col-span-2"
                    label="Encargado"
                    :error="form.errors.id_users"
                >
                    <select
                        id="b-manager"
                        v-model="form.id_users"
                        required
                        :class="controlClass"
                    >
                        <option value="" disabled>Elige a una persona</option>
                        <option
                            v-for="user in users"
                            :key="user.id"
                            :value="user.id"
                        >
                            {{ user.name }}
                        </option>
                    </select>
                </FormField>
                <FormField
                    id="b-open"
                    label="Abre a las"
                    :error="form.errors.opening_time"
                >
                    <input
                        id="b-open"
                        v-model="form.opening_time"
                        type="time"
                        required
                        :class="[controlClass, 'tabular-nums']"
                    />
                </FormField>
                <FormField
                    id="b-close"
                    label="Cierra a las"
                    :error="form.errors.closing_time"
                >
                    <input
                        id="b-close"
                        v-model="form.closing_time"
                        type="time"
                        required
                        :class="[controlClass, 'tabular-nums']"
                    />
                </FormField>
                <FormField
                    id="b-state"
                    label="Estado"
                    :error="form.errors.state"
                >
                    <select
                        id="b-state"
                        v-model="form.state"
                        required
                        :class="controlClass"
                    >
                        <option value="active">Abierta (activa)</option>
                        <option value="inactive">Cerrada (inactiva)</option>
                    </select>
                </FormField>
            </div>

            <fieldset class="grid gap-3 rounded-md border border-border p-4">
                <legend class="px-1 text-sm font-semibold text-foreground">
                    Ubicación para delivery
                    <span class="font-normal text-muted-foreground"
                        >(opcional)</span
                    >
                </legend>
                <button
                    type="button"
                    :class="secondaryButtonClass"
                    :disabled="locating"
                    @click="useCurrentLocation"
                >
                    <LoaderCircle
                        v-if="locating"
                        class="size-5 animate-spin"
                        aria-hidden="true"
                    />
                    <LocateFixed v-else class="size-5" aria-hidden="true" />
                    {{
                        locating
                            ? 'Buscando ubicación…'
                            : 'Usar mi ubicación actual'
                    }}
                </button>
                <p class="text-sm text-muted-foreground">
                    Hazlo estando dentro de la tienda, o copia las coordenadas
                    desde Google Maps.
                </p>
                <div class="grid grid-cols-2 gap-3">
                    <FormField
                        id="b-lat"
                        label="Latitud"
                        :error="form.errors.lat"
                    >
                        <input
                            id="b-lat"
                            v-model.number="form.lat"
                            type="number"
                            step="any"
                            placeholder="-12.0464"
                            :class="[controlClass, 'tabular-nums']"
                        />
                    </FormField>
                    <FormField
                        id="b-lng"
                        label="Longitud"
                        :error="form.errors.lng"
                    >
                        <input
                            id="b-lng"
                            v-model.number="form.lng"
                            type="number"
                            step="any"
                            placeholder="-77.0428"
                            :class="[controlClass, 'tabular-nums']"
                        />
                    </FormField>
                </div>
                <p
                    v-if="locationError"
                    role="alert"
                    class="text-sm font-medium text-destructive"
                >
                    {{ locationError }}
                </p>
            </fieldset>
        </FormSheet>
    </AppLayout>
</template>
