<script setup lang="ts">
import { Head, router, useForm } from '@inertiajs/vue3';
import { Cake, Pencil, Plus, Trash2, UserRound } from 'lucide-vue-next';
import { computed, ref, watch } from 'vue';
import CustomerController from '@/actions/App/Http/Controllers/CustomerController';
import RoutePlate from '@/components/hyper/RoutePlate.vue';
import {
    controlClass,
    dangerRowActionClass,
    primaryButtonClass,
    rowActionClass,
} from '@/components/people/controls';
import EmptyRows from '@/components/people/EmptyRows.vue';
import FigureStrip from '@/components/people/FigureStrip.vue';
import FormField from '@/components/people/FormField.vue';
import FormSheet from '@/components/people/FormSheet.vue';
import Initials from '@/components/people/Initials.vue';
import ListSkeleton from '@/components/people/ListSkeleton.vue';
import SearchBox from '@/components/people/SearchBox.vue';
import StatePill from '@/components/people/StatePill.vue';
import SimplePager from '@/components/SimplePager.vue';
import { useAlerts } from '@/composables/useAlerts';
import AppLayout from '@/layouts/AppLayout.vue';
import { formatInteger } from '@/lib/format';
import { type BreadcrumbItem } from '@/types';

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Clientes', href: CustomerController.index.url() },
];

type Customer = {
    id: number;
    dni: string;
    name: string;
    last_name: string;
    birthday: string;
    email: string;
    phone: string;
    address: string;
    score: number;
    state: string;
};

type Props = {
    // Paginado por cursor en el servidor: nunca llegan todos los clientes.
    customers: {
        data: Customer[];
        prev_page_url: string | null;
        next_page_url: string | null;
    };
    stats: { total: number; active: number; birthdays_this_month: number };
    filters: { search: string };
};

const props = defineProps<Props>();
const customers = computed(() => props.customers.data);
const alerts = useAlerts();

// ── Búsqueda en el servidor (con espera de 300 ms) ──
const search = ref(props.filters.search);
const searching = ref(false);
let searchTimer: ReturnType<typeof setTimeout> | undefined;
watch(search, () => {
    clearTimeout(searchTimer);
    searchTimer = setTimeout(
        () =>
            router.get(
                CustomerController.index.url(),
                { search: search.value || undefined },
                {
                    only: ['customers', 'filters'],
                    preserveState: true,
                    preserveScroll: true,
                    replace: true,
                    onStart: () => (searching.value = true),
                    onFinish: () => (searching.value = false),
                },
            ),
        300,
    );
});

const figures = computed(() => [
    { label: 'Clientes', value: formatInteger(props.stats.total) },
    {
        label: 'Activos',
        value: formatInteger(props.stats.active),
        tone: 'success' as const,
    },
    {
        label: 'Cumplen años este mes',
        value: formatInteger(props.stats.birthdays_this_month),
        tone:
            props.stats.birthdays_this_month > 0
                ? ('attention' as const)
                : undefined,
        note:
            props.stats.birthdays_this_month > 0
                ? 'Buen momento para un saludo o un descuento'
                : undefined,
    },
]);

const rangeLabel = computed(() => {
    const count = customers.value.length;
    if (props.filters.search) {
        return `${count} ${count === 1 ? 'resultado' : 'resultados'} para “${props.filters.search}”`;
    }

    return `Mostrando ${count} de ${formatInteger(props.stats.total)} clientes`;
});

// ── Formulario en panel lateral ──
const sheetOpen = ref(false);
const editingId = ref<number | null>(null);
const isEditing = computed(() => editingId.value !== null);

const form = useForm({
    dni: '',
    name: '',
    last_name: '',
    birthday: '',
    email: '',
    phone: '',
    address: '',
    score: 0,
    state: 'active',
});

const deleteForm = useForm({});
const deleteError = computed(
    () => (deleteForm.errors as Record<string, string | undefined>).delete,
);

const resetForm = (): void => {
    editingId.value = null;
    form.reset();
    form.clearErrors();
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

const startEdit = (customer: Customer): void => {
    editingId.value = customer.id;
    form.clearErrors();
    form.dni = customer.dni;
    form.name = customer.name;
    form.last_name = customer.last_name;
    form.birthday = customer.birthday;
    form.email = customer.email;
    form.phone = customer.phone;
    form.address = customer.address;
    form.score = customer.score;
    form.state = customer.state;
    sheetOpen.value = true;
};

const submit = (): void => {
    const wasEditing = isEditing.value;
    const options = {
        preserveScroll: true,
        onSuccess: () => {
            sheetOpen.value = false;
            alerts.toast(wasEditing ? 'Cliente actualizado' : 'Cliente creado');
        },
    };
    if (isEditing.value && editingId.value !== null) {
        form.put(CustomerController.update.url(editingId.value), options);
        return;
    }
    form.post(CustomerController.store.url(), options);
};

const remove = async (customer: Customer): Promise<void> => {
    const confirmed = await alerts.confirm(
        `¿Eliminar a ${customer.name} ${customer.last_name}?`,
        'Sus ventas anteriores se conservan, pero ya no aparecerá en la lista.',
        { confirmText: 'Sí, eliminar', danger: true },
    );
    if (!confirmed) {
        return;
    }

    deleteForm.delete(CustomerController.destroy.url(customer.id), {
        preserveScroll: true,
        onSuccess: () => alerts.toast('Cliente eliminado'),
    });
};

const fullName = (customer: Customer) =>
    `${customer.name} ${customer.last_name}`.trim();
</script>

<template>
    <Head title="Clientes" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <div class="space-y-6">
            <RoutePlate
                as="h1"
                title="Clientes"
                subtitle="Las personas que te compran. Busca por nombre, DNI o celular."
            >
                <button
                    type="button"
                    :class="primaryButtonClass"
                    @click="startCreate"
                >
                    <Plus class="size-5" aria-hidden="true" />
                    Nuevo cliente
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
                aria-labelledby="customers-list-title"
                class="animate-rise overflow-hidden rounded-lg border border-border bg-card"
            >
                <div
                    class="flex flex-col gap-3 border-b border-border p-4 sm:flex-row sm:items-center sm:justify-between"
                >
                    <SearchBox
                        v-model="search"
                        label="Buscar cliente"
                        placeholder="Nombre, DNI o celular"
                        :loading="searching"
                    />
                    <h2
                        id="customers-list-title"
                        class="text-sm text-muted-foreground tabular-nums"
                        aria-live="polite"
                    >
                        {{ rangeLabel }}
                    </h2>
                </div>

                <ListSkeleton v-if="searching && customers.length === 0" />

                <EmptyRows
                    v-else-if="customers.length === 0 && filters.search"
                    :icon="UserRound"
                    title="Nadie con ese dato"
                    text="Revisa el DNI o el nombre, o registra al cliente ahora."
                >
                    <button
                        type="button"
                        :class="primaryButtonClass"
                        @click="startCreate"
                    >
                        <Plus class="size-5" aria-hidden="true" />
                        Nuevo cliente
                    </button>
                </EmptyRows>

                <EmptyRows
                    v-else-if="customers.length === 0"
                    :icon="UserRound"
                    title="Aún no hay clientes"
                    text="Registra a tus clientes frecuentes para darles puntos y saludarlos en su cumpleaños."
                >
                    <button
                        type="button"
                        :class="primaryButtonClass"
                        @click="startCreate"
                    >
                        <Plus class="size-5" aria-hidden="true" />
                        Registrar el primero
                    </button>
                </EmptyRows>

                <div
                    v-else
                    :aria-busy="searching"
                    class="transition-opacity"
                    :class="searching ? 'opacity-60' : ''"
                >
                    <!-- Escritorio y tablet: tabla -->
                    <table class="hidden w-full text-base md:table">
                        <thead
                            class="border-b border-border bg-muted/50 text-left text-sm text-muted-foreground"
                        >
                            <tr>
                                <th scope="col" class="px-4 py-3 font-semibold">
                                    Cliente
                                </th>
                                <th scope="col" class="px-4 py-3 font-semibold">
                                    DNI
                                </th>
                                <th
                                    scope="col"
                                    class="hidden px-4 py-3 font-semibold lg:table-cell"
                                >
                                    Contacto
                                </th>
                                <th
                                    scope="col"
                                    class="px-4 py-3 text-right font-semibold"
                                >
                                    Puntos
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
                                v-for="c in customers"
                                :key="c.id"
                                class="hover:bg-muted/40"
                            >
                                <td class="px-4 py-2.5">
                                    <div class="flex items-center gap-3">
                                        <Initials :name="fullName(c)" />
                                        <div class="min-w-0">
                                            <p
                                                class="truncate font-semibold text-foreground"
                                            >
                                                {{ fullName(c) }}
                                            </p>
                                            <p
                                                class="max-w-64 truncate text-sm text-muted-foreground"
                                            >
                                                {{
                                                    c.address || 'Sin dirección'
                                                }}
                                            </p>
                                        </div>
                                    </div>
                                </td>
                                <td class="px-4 py-2.5 tabular-nums">
                                    {{ c.dni }}
                                </td>
                                <td
                                    class="hidden px-4 py-2.5 text-sm lg:table-cell"
                                >
                                    <a
                                        v-if="c.phone"
                                        :href="`tel:${c.phone}`"
                                        class="block text-foreground tabular-nums hover:underline"
                                        >{{ c.phone }}</a
                                    >
                                    <span
                                        class="block max-w-56 truncate text-muted-foreground"
                                        >{{ c.email || '—' }}</span
                                    >
                                </td>
                                <td
                                    class="px-4 py-2.5 text-right font-semibold tabular-nums"
                                >
                                    {{ formatInteger(c.score || 0) }}
                                </td>
                                <td class="px-4 py-2.5">
                                    <StatePill :state="c.state" />
                                </td>
                                <td class="px-2 py-1.5">
                                    <div class="flex justify-end gap-1">
                                        <button
                                            type="button"
                                            :class="rowActionClass"
                                            :disabled="
                                                form.processing ||
                                                deleteForm.processing
                                            "
                                            @click="startEdit(c)"
                                        >
                                            <Pencil
                                                class="size-4"
                                                aria-hidden="true"
                                            />
                                            Editar
                                            <span class="sr-only">{{
                                                fullName(c)
                                            }}</span>
                                        </button>
                                        <button
                                            type="button"
                                            :class="dangerRowActionClass"
                                            :disabled="
                                                form.processing ||
                                                deleteForm.processing
                                            "
                                            @click="remove(c)"
                                        >
                                            <Trash2
                                                class="size-4"
                                                aria-hidden="true"
                                            />
                                            <span class="sr-only"
                                                >Eliminar
                                                {{ fullName(c) }}</span
                                            >
                                        </button>
                                    </div>
                                </td>
                            </tr>
                        </tbody>
                    </table>

                    <!-- Celular: lista de filas -->
                    <ul class="divide-y divide-border md:hidden">
                        <li v-for="c in customers" :key="c.id" class="p-4">
                            <div class="flex items-start gap-3">
                                <Initials :name="fullName(c)" />
                                <div class="min-w-0 flex-1">
                                    <p
                                        class="font-semibold break-words text-foreground"
                                    >
                                        {{ fullName(c) }}
                                    </p>
                                    <p
                                        class="text-sm text-muted-foreground tabular-nums"
                                    >
                                        DNI {{ c.dni }}
                                        <template v-if="c.phone">
                                            ·
                                            <a
                                                :href="`tel:${c.phone}`"
                                                class="text-foreground underline"
                                                >{{ c.phone }}</a
                                            >
                                        </template>
                                    </p>
                                    <div
                                        class="mt-1.5 flex flex-wrap items-center gap-x-4 gap-y-1"
                                    >
                                        <StatePill :state="c.state" />
                                        <span
                                            class="text-sm text-muted-foreground tabular-nums"
                                        >
                                            {{ formatInteger(c.score || 0) }}
                                            puntos
                                        </span>
                                    </div>
                                </div>
                            </div>
                            <div class="mt-3 grid grid-cols-2 gap-2">
                                <button
                                    type="button"
                                    class="justify-center border border-input"
                                    :class="rowActionClass"
                                    :disabled="
                                        form.processing || deleteForm.processing
                                    "
                                    @click="startEdit(c)"
                                >
                                    <Pencil class="size-4" aria-hidden="true" />
                                    Editar
                                </button>
                                <button
                                    type="button"
                                    class="justify-center border border-destructive/30"
                                    :class="dangerRowActionClass"
                                    :disabled="
                                        form.processing || deleteForm.processing
                                    "
                                    @click="remove(c)"
                                >
                                    <Trash2 class="size-4" aria-hidden="true" />
                                    Eliminar
                                </button>
                            </div>
                        </li>
                    </ul>
                </div>

                <SimplePager
                    class="border-t border-border"
                    :prev-url="
                        customers.length ? props.customers.prev_page_url : null
                    "
                    :next-url="
                        customers.length ? props.customers.next_page_url : null
                    "
                />
            </section>
        </div>

        <FormSheet
            v-model:open="sheetOpen"
            :title="isEditing ? 'Editar cliente' : 'Nuevo cliente'"
            :description="
                isEditing
                    ? 'Cambia lo que necesites y guarda.'
                    : 'Con el DNI y el celular basta para empezar a darle puntos.'
            "
            :submit-label="isEditing ? 'Guardar cambios' : 'Crear cliente'"
            :processing="form.processing"
            @submit="submit"
        >
            <div class="grid gap-4 sm:grid-cols-2">
                <FormField
                    id="c-name"
                    label="Nombres"
                    :error="form.errors.name"
                >
                    <input
                        id="c-name"
                        v-model="form.name"
                        type="text"
                        required
                        autocomplete="given-name"
                        placeholder="Ej.: Rosa"
                        :class="controlClass"
                        :aria-invalid="!!form.errors.name || undefined"
                    />
                </FormField>
                <FormField
                    id="c-last-name"
                    label="Apellidos"
                    :error="form.errors.last_name"
                >
                    <input
                        id="c-last-name"
                        v-model="form.last_name"
                        type="text"
                        required
                        autocomplete="family-name"
                        placeholder="Ej.: Quispe Mamani"
                        :class="controlClass"
                        :aria-invalid="!!form.errors.last_name || undefined"
                    />
                </FormField>
                <FormField
                    id="c-dni"
                    label="DNI"
                    :hint="isEditing ? undefined : '8 dígitos'"
                    :locked="isEditing"
                    :error="form.errors.dni"
                >
                    <input
                        id="c-dni"
                        v-model="form.dni"
                        type="text"
                        inputmode="numeric"
                        maxlength="8"
                        required
                        :disabled="isEditing"
                        placeholder="12345678"
                        :class="[controlClass, 'tabular-nums']"
                        :aria-invalid="!!form.errors.dni || undefined"
                    />
                </FormField>
                <FormField
                    id="c-phone"
                    label="Celular"
                    hint="9 dígitos"
                    :error="form.errors.phone"
                >
                    <input
                        id="c-phone"
                        v-model="form.phone"
                        type="tel"
                        inputmode="numeric"
                        maxlength="9"
                        required
                        autocomplete="tel"
                        placeholder="987654321"
                        :class="[controlClass, 'tabular-nums']"
                        :aria-invalid="!!form.errors.phone || undefined"
                    />
                </FormField>
                <FormField
                    id="c-email"
                    class="sm:col-span-2"
                    label="Correo"
                    :locked="isEditing"
                    :error="form.errors.email"
                >
                    <input
                        id="c-email"
                        v-model="form.email"
                        type="email"
                        required
                        :disabled="isEditing"
                        autocomplete="email"
                        placeholder="rosa@correo.com"
                        :class="controlClass"
                        :aria-invalid="!!form.errors.email || undefined"
                    />
                </FormField>
                <FormField
                    id="c-address"
                    class="sm:col-span-2"
                    label="Dirección"
                    :error="form.errors.address"
                >
                    <input
                        id="c-address"
                        v-model="form.address"
                        type="text"
                        required
                        autocomplete="street-address"
                        placeholder="Ej.: Jr. Junín 245, Huancayo"
                        :class="controlClass"
                        :aria-invalid="!!form.errors.address || undefined"
                    />
                </FormField>
                <FormField
                    id="c-birthday"
                    label="Cumpleaños"
                    :error="form.errors.birthday"
                >
                    <span class="flex items-center gap-2">
                        <Cake
                            class="size-5 shrink-0 text-muted-foreground"
                            aria-hidden="true"
                        />
                        <input
                            id="c-birthday"
                            v-model="form.birthday"
                            type="date"
                            required
                            :class="controlClass"
                            :aria-invalid="!!form.errors.birthday || undefined"
                        />
                    </span>
                </FormField>
                <FormField
                    id="c-score"
                    label="Puntos"
                    :error="form.errors.score"
                >
                    <input
                        id="c-score"
                        v-model.number="form.score"
                        type="number"
                        min="0"
                        required
                        :class="[controlClass, 'text-right tabular-nums']"
                        :aria-invalid="!!form.errors.score || undefined"
                    />
                </FormField>
                <FormField
                    id="c-state"
                    label="Estado"
                    :error="form.errors.state"
                >
                    <select
                        id="c-state"
                        v-model="form.state"
                        required
                        :class="controlClass"
                    >
                        <option value="active">Activo</option>
                        <option value="inactive">Inactivo</option>
                    </select>
                </FormField>
            </div>
        </FormSheet>
    </AppLayout>
</template>
