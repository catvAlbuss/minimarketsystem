<script setup lang="ts">
import { Head, useForm } from '@inertiajs/vue3';
import { Pencil, Plus, SearchX, Trash2, UsersRound } from 'lucide-vue-next';
import { computed, ref, watch } from 'vue';
import UserController from '@/actions/App/Http/Controllers/UserController';
import BranchChip from '@/components/hyper/BranchChip.vue';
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
import FormSection from '@/components/people/FormSection.vue';
import FormSheet from '@/components/people/FormSheet.vue';
import Initials from '@/components/people/Initials.vue';
import SearchBox from '@/components/people/SearchBox.vue';
import StatePill from '@/components/people/StatePill.vue';
import { useAlerts } from '@/composables/useAlerts';
import AppLayout from '@/layouts/AppLayout.vue';
import { formatInteger } from '@/lib/format';
import { routeInk } from '@/lib/routeColors';
import { type BreadcrumbItem } from '@/types';

type Branch = { id: number; name: string };

type StaffUser = {
    id: number;
    branch_id: number | null;
    branch: Branch | null;
    name: string;
    lastname: string;
    dni: number;
    phone: number;
    address: string;
    email: string;
    children: number;
    affiliate: string;
    insured: string;
    work_modality: string;
    entry_date: string;
    retention: string;
    entry_to_payroll: string;
    role: string;
    state: string;
};

type Props = {
    users: StaffUser[];
    branches: Branch[];
};

const props = defineProps<Props>();
const users = computed(() => props.users);
const alerts = useAlerts();

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Personal', href: UserController.index.url() },
];

const ROLES: Record<string, string> = {
    root: 'Root',
    managment: 'Gerencia',
    administrator_general: 'Administración general',
    logistic_general: 'Logística general',
    administrator: 'Administrador de sede',
    logistic: 'Logística',
    cashier: 'Cajero',
    asistente: 'Asistente',
    cliente: 'Cliente',
};
const roleLabel = (role: string) => ROLES[role] ?? role;
const ADMIN_ROLES = [
    'root',
    'managment',
    'administrator_general',
    'administrator',
];

const branchIds = computed(() => props.branches.map((b) => b.id));
const inkOf = (branchId: number | null) =>
    branchId === null
        ? 'var(--muted-foreground)'
        : routeInk(branchId, branchIds.value);

// ── Cifras ──
const figures = computed(() => [
    { label: 'Personas', value: formatInteger(users.value.length) },
    {
        label: 'Activas',
        value: formatInteger(
            users.value.filter((u) => u.state === 'active').length,
        ),
        tone: 'success' as const,
    },
    {
        label: 'Con permisos de administración',
        value: formatInteger(
            users.value.filter((u) => ADMIN_ROLES.includes(u.role)).length,
        ),
    },
]);

// ── Búsqueda y filtro por rol (la lista ya está en la página) ──
const searchQuery = ref('');
const roleFilter = ref('');
const rolesInUse = computed(() =>
    Object.keys(ROLES).filter((role) =>
        users.value.some((u) => u.role === role),
    ),
);
const filtered = computed(() => {
    const q = searchQuery.value.trim().toLowerCase();

    return users.value.filter(
        (u) =>
            (roleFilter.value === '' || u.role === roleFilter.value) &&
            (!q ||
                u.name.toLowerCase().includes(q) ||
                u.lastname.toLowerCase().includes(q) ||
                u.email.toLowerCase().includes(q) ||
                String(u.dni).includes(q)),
    );
});
const rangeLabel = computed(() =>
    filtered.value.length === users.value.length
        ? `Mostrando las ${users.value.length} personas`
        : `${filtered.value.length} de ${users.value.length} personas`,
);

// ── Formulario en panel lateral ──
const sheetOpen = ref(false);
const editingId = ref<number | null>(null);
const isEditing = computed(() => editingId.value !== null);

const form = useForm({
    name: '',
    lastname: '',
    dni: '' as number | '',
    phone: '' as number | '',
    address: '',
    children: '' as number | '',
    affiliate: '',
    insured: '',
    work_modality: '',
    entry_date: '',
    retention: '',
    entry_to_payroll: '',
    role: '',
    state: 'active',
    branch_id: (props.branches.length === 1 ? props.branches[0].id : null) as
        | number
        | null,
    email: '',
    password: '',
    password_confirmation: '',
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

const startEdit = (user: StaffUser): void => {
    editingId.value = user.id;
    form.clearErrors();
    form.name = user.name;
    form.lastname = user.lastname;
    form.dni = user.dni || '';
    form.phone = user.phone || '';
    form.address = user.address;
    form.email = user.email;
    form.password = '';
    form.password_confirmation = '';
    form.children = user.children ?? '';
    form.affiliate = user.affiliate;
    form.insured = user.insured;
    form.work_modality = user.work_modality;
    form.entry_date = user.entry_date;
    form.retention = user.retention;
    form.entry_to_payroll = user.entry_to_payroll;
    form.role = user.role;
    form.state = user.state;
    form.branch_id = user.branch_id;
    sheetOpen.value = true;
};

const submit = (): void => {
    const wasEditing = isEditing.value;
    const options = {
        preserveScroll: true,
        onSuccess: () => {
            sheetOpen.value = false;
            alerts.toast(
                wasEditing ? 'Datos actualizados' : 'Persona agregada',
            );
        },
    };
    if (isEditing.value && editingId.value !== null) {
        form.put(UserController.update.url(editingId.value), options);
        return;
    }
    form.post(UserController.store.url(), options);
};

const remove = async (user: StaffUser): Promise<void> => {
    const confirmed = await alerts.confirm(
        `¿Quitar a ${user.name} ${user.lastname}?`,
        'Ya no podrá entrar al sistema. Sus ventas registradas se conservan.',
        { confirmText: 'Sí, quitar', danger: true },
    );
    if (!confirmed) {
        return;
    }
    deleteForm.delete(UserController.destroy.url(user.id), {
        preserveScroll: true,
        onSuccess: () => alerts.toast('Persona quitada del personal'),
    });
};

const fullName = (user: StaffUser) => `${user.name} ${user.lastname}`.trim();
</script>

<template>
    <Head title="Personal" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <div class="space-y-6">
            <RoutePlate
                as="h1"
                title="Personal"
                subtitle="Quién trabaja contigo, en qué sede y qué puede hacer en el sistema."
            >
                <button
                    type="button"
                    :class="primaryButtonClass"
                    @click="startCreate"
                >
                    <Plus class="size-5" aria-hidden="true" />
                    Agregar persona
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
                aria-labelledby="users-list-title"
                class="animate-rise overflow-hidden rounded-lg border border-border bg-card"
            >
                <div
                    class="flex flex-col gap-3 border-b border-border p-4 lg:flex-row lg:items-center lg:justify-between"
                >
                    <div
                        class="flex w-full flex-col gap-3 sm:flex-row lg:max-w-2xl"
                    >
                        <SearchBox
                            v-model="searchQuery"
                            label="Buscar persona"
                            placeholder="Nombre, correo o DNI"
                        />
                        <label class="sr-only" for="role-filter"
                            >Filtrar por rol</label
                        >
                        <select
                            id="role-filter"
                            v-model="roleFilter"
                            :class="[controlClass, 'sm:w-56']"
                        >
                            <option value="">Todos los roles</option>
                            <option
                                v-for="role in rolesInUse"
                                :key="role"
                                :value="role"
                            >
                                {{ roleLabel(role) }}
                            </option>
                        </select>
                    </div>
                    <h2
                        id="users-list-title"
                        class="text-sm text-muted-foreground tabular-nums"
                        aria-live="polite"
                    >
                        {{ rangeLabel }}
                    </h2>
                </div>

                <EmptyRows
                    v-if="users.length === 0"
                    :icon="UsersRound"
                    title="Aún no hay personal"
                    text="Agrega a tus cajeros y encargados para que cada uno entre con su cuenta."
                >
                    <button
                        type="button"
                        :class="primaryButtonClass"
                        @click="startCreate"
                    >
                        <Plus class="size-5" aria-hidden="true" />
                        Agregar a la primera persona
                    </button>
                </EmptyRows>

                <EmptyRows
                    v-else-if="filtered.length === 0"
                    :icon="SearchX"
                    title="Nadie coincide"
                    text="Cambia la búsqueda o elige «Todos los roles»."
                >
                    <button
                        type="button"
                        :class="secondaryButtonClass"
                        @click="
                            searchQuery = '';
                            roleFilter = '';
                        "
                    >
                        Ver a todos
                    </button>
                </EmptyRows>

                <template v-else>
                    <table class="hidden w-full text-base md:table">
                        <thead
                            class="border-b border-border bg-muted/50 text-left text-sm text-muted-foreground"
                        >
                            <tr>
                                <th scope="col" class="px-4 py-3 font-semibold">
                                    Persona
                                </th>
                                <th scope="col" class="px-4 py-3 font-semibold">
                                    Rol
                                </th>
                                <th scope="col" class="px-4 py-3 font-semibold">
                                    Sede
                                </th>
                                <th
                                    scope="col"
                                    class="hidden px-4 py-3 font-semibold lg:table-cell"
                                >
                                    DNI · Celular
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
                                v-for="user in filtered"
                                :key="user.id"
                                class="hover:bg-muted/40"
                            >
                                <td class="px-4 py-2.5">
                                    <div class="flex items-center gap-3">
                                        <Initials
                                            :name="fullName(user)"
                                            :ink="inkOf(user.branch_id)"
                                        />
                                        <div class="min-w-0">
                                            <p
                                                class="truncate font-semibold text-foreground"
                                            >
                                                {{ fullName(user) }}
                                            </p>
                                            <p
                                                class="max-w-64 truncate text-sm text-muted-foreground"
                                            >
                                                {{ user.email }}
                                            </p>
                                        </div>
                                    </div>
                                </td>
                                <td class="px-4 py-2.5 text-sm font-medium">
                                    {{ roleLabel(user.role) }}
                                </td>
                                <td class="px-4 py-2.5">
                                    <BranchChip
                                        v-if="user.branch"
                                        :name="user.branch.name"
                                        :ink="inkOf(user.branch_id)"
                                    />
                                    <span
                                        v-else
                                        class="text-sm text-muted-foreground"
                                        >Todas las sedes</span
                                    >
                                </td>
                                <td
                                    class="hidden px-4 py-2.5 text-sm tabular-nums lg:table-cell"
                                >
                                    <span class="block">{{ user.dni }}</span>
                                    <a
                                        :href="`tel:${user.phone}`"
                                        class="text-muted-foreground hover:underline"
                                        >{{ user.phone }}</a
                                    >
                                </td>
                                <td class="px-4 py-2.5">
                                    <StatePill :state="user.state" />
                                </td>
                                <td class="px-2 py-1.5">
                                    <div class="flex justify-end gap-1">
                                        <button
                                            type="button"
                                            :class="rowActionClass"
                                            @click="startEdit(user)"
                                        >
                                            <Pencil
                                                class="size-4"
                                                aria-hidden="true"
                                            />
                                            Editar
                                            <span class="sr-only">{{
                                                fullName(user)
                                            }}</span>
                                        </button>
                                        <button
                                            type="button"
                                            :class="dangerRowActionClass"
                                            :disabled="deleteForm.processing"
                                            @click="remove(user)"
                                        >
                                            <Trash2
                                                class="size-4"
                                                aria-hidden="true"
                                            />
                                            <span class="sr-only"
                                                >Quitar
                                                {{ fullName(user) }}</span
                                            >
                                        </button>
                                    </div>
                                </td>
                            </tr>
                        </tbody>
                    </table>

                    <ul class="divide-y divide-border md:hidden">
                        <li v-for="user in filtered" :key="user.id" class="p-4">
                            <div class="flex items-start gap-3">
                                <Initials
                                    :name="fullName(user)"
                                    :ink="inkOf(user.branch_id)"
                                />
                                <div class="min-w-0 flex-1">
                                    <p
                                        class="font-semibold break-words text-foreground"
                                    >
                                        {{ fullName(user) }}
                                    </p>
                                    <p class="text-sm text-muted-foreground">
                                        {{ roleLabel(user.role) }}
                                    </p>
                                    <div
                                        class="mt-1.5 flex flex-wrap items-center gap-x-3 gap-y-1.5"
                                    >
                                        <BranchChip
                                            v-if="user.branch"
                                            :name="user.branch.name"
                                            :ink="inkOf(user.branch_id)"
                                        />
                                        <StatePill :state="user.state" />
                                    </div>
                                </div>
                            </div>
                            <div class="mt-3 grid grid-cols-2 gap-2">
                                <button
                                    type="button"
                                    class="justify-center border border-input"
                                    :class="rowActionClass"
                                    @click="startEdit(user)"
                                >
                                    <Pencil class="size-4" aria-hidden="true" />
                                    Editar
                                </button>
                                <button
                                    type="button"
                                    class="justify-center border border-destructive/30"
                                    :class="dangerRowActionClass"
                                    :disabled="deleteForm.processing"
                                    @click="remove(user)"
                                >
                                    <Trash2 class="size-4" aria-hidden="true" />
                                    Quitar
                                </button>
                            </div>
                        </li>
                    </ul>
                </template>
            </section>
        </div>

        <FormSheet
            v-model:open="sheetOpen"
            wide
            :title="isEditing ? 'Editar persona' : 'Agregar persona'"
            :description="
                isEditing
                    ? 'Deja la contraseña vacía si no quieres cambiarla.'
                    : 'Con su correo y contraseña podrá entrar al sistema.'
            "
            :submit-label="isEditing ? 'Guardar cambios' : 'Agregar persona'"
            :processing="form.processing"
            @submit="submit"
        >
            <FormSection title="Datos personales">
                <FormField
                    id="u-name"
                    label="Nombres"
                    :error="form.errors.name"
                >
                    <input
                        id="u-name"
                        v-model="form.name"
                        type="text"
                        required
                        placeholder="Ej.: Jorge"
                        :class="controlClass"
                        :aria-invalid="!!form.errors.name || undefined"
                    />
                </FormField>
                <FormField
                    id="u-lastname"
                    label="Apellidos"
                    :error="form.errors.lastname"
                >
                    <input
                        id="u-lastname"
                        v-model="form.lastname"
                        type="text"
                        required
                        placeholder="Ej.: Almeida Torres"
                        :class="controlClass"
                        :aria-invalid="!!form.errors.lastname || undefined"
                    />
                </FormField>
                <FormField
                    id="u-dni"
                    label="DNI"
                    :hint="isEditing ? undefined : '8 dígitos'"
                    :locked="isEditing"
                    :error="form.errors.dni"
                >
                    <input
                        id="u-dni"
                        v-model="form.dni"
                        type="text"
                        inputmode="numeric"
                        maxlength="8"
                        required
                        :disabled="isEditing"
                        :class="[controlClass, 'tabular-nums']"
                        :aria-invalid="!!form.errors.dni || undefined"
                    />
                </FormField>
                <FormField
                    id="u-phone"
                    label="Celular"
                    hint="9 dígitos"
                    :error="form.errors.phone"
                >
                    <input
                        id="u-phone"
                        v-model="form.phone"
                        type="tel"
                        inputmode="numeric"
                        maxlength="9"
                        required
                        :class="[controlClass, 'tabular-nums']"
                        :aria-invalid="!!form.errors.phone || undefined"
                    />
                </FormField>
                <FormField
                    id="u-address"
                    label="Dirección"
                    :error="form.errors.address"
                >
                    <input
                        id="u-address"
                        v-model="form.address"
                        type="text"
                        required
                        placeholder="Ej.: Jr. 28 de Julio 120"
                        :class="controlClass"
                        :aria-invalid="!!form.errors.address || undefined"
                    />
                </FormField>
                <FormField
                    id="u-children"
                    label="Número de hijos"
                    :error="form.errors.children"
                >
                    <input
                        id="u-children"
                        v-model="form.children"
                        type="number"
                        min="0"
                        placeholder="0"
                        :class="[controlClass, 'text-right tabular-nums']"
                        :aria-invalid="!!form.errors.children || undefined"
                    />
                </FormField>
            </FormSection>

            <FormSection title="Trabajo">
                <FormField id="u-role" label="Rol" :error="form.errors.role">
                    <select
                        id="u-role"
                        v-model="form.role"
                        required
                        :class="controlClass"
                        :aria-invalid="!!form.errors.role || undefined"
                    >
                        <option value="" disabled>Elige un rol</option>
                        <option
                            v-for="(label, value) in ROLES"
                            :key="value"
                            :value="value"
                        >
                            {{ label }}
                        </option>
                    </select>
                </FormField>
                <FormField
                    v-if="branches.length > 1"
                    id="u-branch"
                    label="Sede"
                    hint="Déjalo en «Todas» para gerencia y administración general."
                    :error="form.errors.branch_id"
                >
                    <select
                        id="u-branch"
                        v-model="form.branch_id"
                        :class="controlClass"
                    >
                        <option :value="null">Todas las sedes</option>
                        <option
                            v-for="branch in branches"
                            :key="branch.id"
                            :value="branch.id"
                        >
                            {{ branch.name }}
                        </option>
                    </select>
                </FormField>
                <FormField
                    id="u-modality"
                    label="Jornada"
                    :error="form.errors.work_modality"
                >
                    <select
                        id="u-modality"
                        v-model="form.work_modality"
                        required
                        :class="controlClass"
                    >
                        <option value="" disabled>Elige una</option>
                        <option value="fullTime">Tiempo completo</option>
                        <option value="partTime">Medio tiempo</option>
                    </select>
                </FormField>
                <FormField
                    id="u-entry"
                    label="Fecha de ingreso"
                    :optional="isEditing"
                    :error="form.errors.entry_date"
                >
                    <input
                        id="u-entry"
                        v-model="form.entry_date"
                        type="date"
                        :required="!isEditing"
                        :class="controlClass"
                    />
                </FormField>
                <FormField
                    id="u-affiliate"
                    label="Sistema de pensiones"
                    :error="form.errors.affiliate"
                >
                    <select
                        id="u-affiliate"
                        v-model="form.affiliate"
                        required
                        :class="controlClass"
                    >
                        <option value="" disabled>Elige uno</option>
                        <option value="ONP">ONP</option>
                        <option value="AFP">AFP</option>
                    </select>
                </FormField>
                <FormField
                    id="u-insured"
                    label="Seguro de salud"
                    :error="form.errors.insured"
                >
                    <select
                        id="u-insured"
                        v-model="form.insured"
                        required
                        :class="controlClass"
                    >
                        <option value="" disabled>Elige uno</option>
                        <option value="EsSalud">EsSalud</option>
                        <option value="SIS">SIS</option>
                    </select>
                </FormField>
                <FormField
                    id="u-retention"
                    label="¿Tiene retención?"
                    :error="form.errors.retention"
                >
                    <select
                        id="u-retention"
                        v-model="form.retention"
                        required
                        :class="controlClass"
                    >
                        <option value="" disabled>Elige</option>
                        <option value="yes">Sí</option>
                        <option value="no">No</option>
                    </select>
                </FormField>
                <FormField
                    id="u-payroll"
                    label="¿Está en planilla?"
                    :error="form.errors.entry_to_payroll"
                >
                    <select
                        id="u-payroll"
                        v-model="form.entry_to_payroll"
                        required
                        :class="controlClass"
                    >
                        <option value="" disabled>Elige</option>
                        <option value="yes">Sí</option>
                        <option value="no">No</option>
                    </select>
                </FormField>
                <FormField
                    id="u-state"
                    label="Estado"
                    :error="form.errors.state"
                >
                    <select
                        id="u-state"
                        v-model="form.state"
                        required
                        :class="controlClass"
                    >
                        <option value="active">Activo</option>
                        <option value="inactive">Inactivo</option>
                    </select>
                </FormField>
            </FormSection>

            <FormSection title="Acceso al sistema">
                <FormField
                    id="u-email"
                    class="sm:col-span-2"
                    label="Correo"
                    :locked="isEditing"
                    :error="form.errors.email"
                >
                    <input
                        id="u-email"
                        v-model="form.email"
                        type="email"
                        required
                        :disabled="isEditing"
                        autocomplete="off"
                        placeholder="Ej.: jorge@mitienda.pe"
                        :class="controlClass"
                        :aria-invalid="!!form.errors.email || undefined"
                    />
                </FormField>
                <FormField
                    id="u-password"
                    label="Contraseña"
                    :optional="isEditing"
                    hint="Mínimo 8 caracteres"
                    :error="form.errors.password"
                >
                    <input
                        id="u-password"
                        v-model="form.password"
                        type="password"
                        :required="!isEditing"
                        autocomplete="new-password"
                        :class="controlClass"
                        :aria-invalid="!!form.errors.password || undefined"
                    />
                </FormField>
                <FormField
                    id="u-password-confirm"
                    label="Repite la contraseña"
                    :optional="isEditing"
                >
                    <input
                        id="u-password-confirm"
                        v-model="form.password_confirmation"
                        type="password"
                        :required="!isEditing"
                        autocomplete="new-password"
                        :class="controlClass"
                    />
                </FormField>
            </FormSection>
        </FormSheet>
    </AppLayout>
</template>
