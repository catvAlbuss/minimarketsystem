<script setup lang="ts">
import { Head, useForm } from '@inertiajs/vue3';
import { ref, computed } from 'vue';
import UserController from '@/actions/App/Http/Controllers/UserController';

import InputError from '@/components/InputError.vue';
import AppLayout from '@/layouts/AppLayout.vue';
import { type BreadcrumbItem } from '@/types';

type Users = {
    id: number;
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
    users: Users[];
};

const props = defineProps<Props>();
const users = computed(() => props.users);

const breadcrumbs: BreadcrumbItem[] = [{ title: 'Usuarios', href: '/' }];

// ── Estado UI ──
const editingId = ref<number | null>(null);
const showModal = ref(false);
const searchQuery = ref('');
const isEditing = computed(() => editingId.value !== null);

const usuariosFiltrados = computed(() => {
    const q = searchQuery.value.toLowerCase();
    if (!q) return users.value;
    return users.value.filter(
        (u) =>
            u.name.toLowerCase().includes(q) ||
            u.lastname.toLowerCase().includes(q) ||
            u.email.toLowerCase().includes(q) ||
            String(u.dni).includes(q),
    );
});

// ── KPIs ──
const totalUsuarios = computed(() => users.value.length);
const usuariosActivos = computed(
    () => users.value.filter((u) => u.state === 'active').length,
);
const admins = computed(
    () =>
        users.value.filter((u) =>
            [
                'root',
                'managment',
                'administrator_general',
                'administrator',
            ].includes(u.role),
        ).length,
);

// ── Formulario ──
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
    state: '',
    email: '',
    password: '',
    password_confirmation: '',
});

const deleteForm = useForm({});

const resetForm = (): void => {
    editingId.value = null;
    form.reset();
    showModal.value = false;
};

const submit = (): void => {
    const option = {
        preserveScroll: true,
        onSuccess: () => resetForm(),
    };
    if (isEditing.value && editingId.value !== null) {
        form.put(UserController.update.url(editingId.value), option);
        return;
    }
    form.post(UserController.store.url(), option);
};

const prepararNuevo = (): void => {
    editingId.value = null;
    form.reset();
    showModal.value = true;
};

const startEdit = (user: Users): void => {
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
    showModal.value = true;
};

const remove = (user: Users): void => {
    if (!confirm(`¿Eliminar al usuario "${user.name} ${user.lastname}"?`))
        return;
    deleteForm.delete(UserController.destroy.url(user.id), {
        preserveScroll: true,
    });
};

const roleLabel = (role: string) =>
    ({
        root: 'Root',
        managment: 'Gerencia',
        administrator_general: 'Admin. General',
        logistic_general: 'Logística General',
        administrator: 'Administrador',
        logistic: 'Logística',
        cashier: 'Cajero',
        asistente: 'Asistente',
        cliente: 'Cliente',
    })[role] ?? role;

const roleBadgeClass = (role: string) => {
    const map: Record<string, string> = {
        root: 'bg-purple-100 dark:bg-purple-900/30 text-purple-700 dark:text-purple-400',
        managment:
            'bg-blue-100 dark:bg-blue-900/30 text-blue-700 dark:text-blue-400',
        administrator_general:
            'bg-indigo-100 dark:bg-indigo-900/30 text-indigo-700 dark:text-indigo-400',
        logistic_general:
            'bg-cyan-100 dark:bg-cyan-900/30 text-cyan-700 dark:text-cyan-400',
        administrator:
            'bg-sky-100 dark:bg-sky-900/30 text-sky-700 dark:text-sky-400',
        logistic:
            'bg-teal-100 dark:bg-teal-900/30 text-teal-700 dark:text-teal-400',
        cashier:
            'bg-green-100 dark:bg-green-900/30 text-green-700 dark:text-green-400',
        asistente:
            'bg-gray-100 dark:bg-gray-700 text-gray-600 dark:text-gray-400',
    };
    return (
        map[role] ??
        'bg-gray-100 dark:bg-gray-700 text-gray-600 dark:text-gray-400'
    );
};
</script>

<template>
    <Head title="Usuarios" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <div
            class="min-h-screen space-y-6 bg-gray-50 p-6 md:p-8 dark:bg-gray-900"
        >
            <div class="space-y-6 p-4">
                <!-- (Código comentado original) -->
                <!-- <section
                    class="rounded-xl border border-sidebar-border/70 bg-background p-4"
                >
                    <h1 class="text-xl font-semibold">
                        {{ isEditing ? 'Editar usuario' : 'Nuevo usuario' }}
                    </h1>
                    <p class="mt-1 text-sm text-muted-foreground">
                        Gestiona usuarios, rol y personal desde esta misma
                        vista.
                    </p>
                    <form
                        class="mt-4 grid gap-4 md:grid-cols-2"
                        @submit.prevent="submit"
                    >
                        <div class="grid gap-2">
                            <Label for="name">Nombre</Label>
                            <Input
                                id="name"
                                class="text-white"
                                v-model="form.name"
                                type="text"
                                required
                                placeholder="Ej: Jorge"
                            />
                            <InputError :message="form.errors.name" />
                        </div>
                        <div class="grid gap-2">
                            <Label for="lastname">Apellido</Label>
                            <Input
                                id="lastname"
                                v-model="form.lastname"
                                type="text"
                                required
                                placeholder="Ej: Almeida"
                            />

                            <InputError :message="form.errors.name" />
                        </div>
                        <div class="grid gap-2">
                            <Label for="dni">DNI</Label>
                            <Input
                                id="dni"
                                v-model="form.dni"
                                type="text"
                                required
                            />
                            <InputError :message="form.errors.name" />

                            <InputError :message="form.errors.lastname" />
                        </div>
                        <div class="grid gap-2">
                            <Label for="dni">DNI</Label>
                            <Input
                                :disabled="isEditing"
                                id="dni"
                                v-model="form.dni"
                                type="text"
                                required
                            />
                            <InputError :message="form.errors.dni" />
                        </div>
                        <div class="grid gap-2">
                            <Label for="phone">Celular</Label>
                            <Input
                                id="phone"
                                v-model="form.phone"
                                type="text"
                                required
                            />

                            <InputError :message="form.errors.name" />

                            <InputError :message="form.errors.phone" />
                        </div>
                        <div class="grid gap-2">
                            <Label for="address">Direccion</Label>
                            <Input
                                id="address"
                                v-model="form.address"
                                type="text"
                                required
                                placeholder="Ej: Jr. 28 Julio"
                            />
                            <InputError :message="form.errors.address" />
                        </div>
                        <div class="grid gap-2">
                            <Label for="email">Correo</Label>

                            <Input
                                id="email"
                                v-model="form.email"
                                type="email"
                                required
                                placeholder="Ej: example@gmail.com"
                            />

                            <Input
                                :disabled="isEditing"
                                id="email"
                                v-model="form.email"
                                type="email"
                                required
                                placeholder="Ej: example@gmail.com"
                            />

                            <InputError :message="form.errors.email" />
                        </div>
                    </form>
                </section> -->
                <!-- ── Header ── -->
                <div
                    class="flex flex-col justify-between gap-4 rounded-xl border border-gray-200 bg-white px-6 py-5 shadow-sm sm:flex-row sm:items-center dark:border-gray-700 dark:bg-gray-800"
                >
                    <div>
                        <h1
                            class="text-2xl font-bold tracking-tight text-gray-900 dark:text-white"
                        >
                            Gestión de Usuarios
                        </h1>
                        <p
                            class="mt-0.5 text-sm text-gray-500 dark:text-gray-400"
                        >
                            Administra roles, accesos y personal del sistema
                        </p>
                    </div>
                    <button
                        @click="prepararNuevo"
                        class="inline-flex items-center gap-2 rounded-lg bg-blue-600 px-5 py-2.5 text-sm font-semibold text-white shadow-lg shadow-blue-600/30 transition-all hover:scale-105 hover:bg-blue-700 hover:shadow-blue-600/50 focus:ring-2 focus:ring-blue-500/50 focus:outline-none dark:bg-blue-500 dark:shadow-blue-500/30 dark:hover:bg-blue-600 dark:hover:shadow-blue-500/50"
                    >
                        <svg
                            class="h-4 w-4"
                            fill="none"
                            viewBox="0 0 24 24"
                            stroke-width="2.5"
                            stroke="currentColor"
                        >
                            <path
                                stroke-linecap="round"
                                stroke-linejoin="round"
                                d="M12 4.5v15m7.5-7.5h-15"
                            />
                        </svg>
                        Nuevo Usuario
                    </button>
                </div>

                <!-- ── KPIs ── -->
                <div class="grid grid-cols-1 gap-4 sm:grid-cols-3">
                    <div
                        class="flex items-center gap-4 rounded-xl border border-gray-200 bg-white p-5 shadow-sm dark:border-gray-700 dark:bg-gray-800"
                    >
                        <div
                            class="flex h-12 w-12 shrink-0 items-center justify-center rounded-xl bg-blue-50 dark:bg-blue-900/30"
                        >
                            <svg
                                class="h-6 w-6 text-blue-600 dark:text-blue-400"
                                fill="none"
                                viewBox="0 0 24 24"
                                stroke-width="1.8"
                                stroke="currentColor"
                            >
                                <path
                                    stroke-linecap="round"
                                    stroke-linejoin="round"
                                    d="M15 19.128a9.38 9.38 0 0 0 2.625.372 9.337 9.337 0 0 0 4.121-.952 4.125 4.125 0 0 0-7.533-2.493M15 19.128v-.003c0-1.113-.285-2.16-.786-3.07M15 19.128v.106A12.318 12.318 0 0 1 8.624 21c-2.331 0-4.512-.645-6.374-1.766l-.001-.109a6.375 6.375 0 0 1 11.964-3.07M12 6.375a3.375 3.375 0 1 1-6.75 0 3.375 3.375 0 0 1 6.75 0Zm8.25 2.25a2.625 2.625 0 1 1-5.25 0 2.625 2.625 0 0 1 5.25 0Z"
                                />
                            </svg>
                        </div>
                        <div>
                            <p
                                class="text-xs font-medium tracking-wide text-gray-500 uppercase dark:text-gray-400"
                            >
                                Total Usuarios
                            </p>
                            <p
                                class="mt-0.5 text-3xl font-bold text-gray-900 dark:text-white"
                            >
                                {{ totalUsuarios }}
                            </p>
                        </div>
                    </div>
                    <div
                        class="flex items-center gap-4 rounded-xl border border-gray-200 bg-white p-5 shadow-sm dark:border-gray-700 dark:bg-gray-800"
                    >
                        <div
                            class="flex h-12 w-12 shrink-0 items-center justify-center rounded-xl bg-green-50 dark:bg-green-900/30"
                        >
                            <svg
                                class="h-6 w-6 text-green-600 dark:text-green-400"
                                fill="none"
                                viewBox="0 0 24 24"
                                stroke-width="1.8"
                                stroke="currentColor"
                            >
                                <path
                                    stroke-linecap="round"
                                    stroke-linejoin="round"
                                    d="M9 12.75 11.25 15 15 9.75M21 12a9 9 0 1 1-18 0 9 9 0 0 1 18 0Z"
                                />
                            </svg>
                        </div>
                        <div>
                            <p
                                class="text-xs font-medium tracking-wide text-gray-500 uppercase dark:text-gray-400"
                            >
                                Activos
                            </p>
                            <p
                                class="mt-0.5 text-3xl font-bold text-green-600 dark:text-green-400"
                            >
                                {{ usuariosActivos }}
                            </p>
                        </div>
                    </div>
                    <div
                        class="flex items-center gap-4 rounded-xl border border-gray-200 bg-white p-5 shadow-sm dark:border-gray-700 dark:bg-gray-800"
                    >
                        <div
                            class="flex h-12 w-12 shrink-0 items-center justify-center rounded-xl bg-indigo-50 dark:bg-indigo-900/30"
                        >
                            <svg
                                class="h-6 w-6 text-indigo-600 dark:text-indigo-400"
                                fill="none"
                                viewBox="0 0 24 24"
                                stroke-width="1.8"
                                stroke="currentColor"
                            >
                                <path
                                    stroke-linecap="round"
                                    stroke-linejoin="round"
                                    d="M9 12.75 11.25 15 15 9.75m-3-7.036A11.959 11.959 0 0 1 3.598 6 11.99 11.99 0 0 0 3 9.749c0 5.592 3.824 10.29 9 11.623 5.176-1.332 9-6.03 9-11.622 0-1.31-.21-2.571-.598-3.751h-.152c-3.196 0-6.1-1.248-8.25-3.285Z"
                                />
                            </svg>
                        </div>
                        <div>
                            <p
                                class="text-xs font-medium tracking-wide text-gray-500 uppercase dark:text-gray-400"
                            >
                                Administradores
                            </p>
                            <p
                                class="mt-0.5 text-3xl font-bold text-indigo-600 dark:text-indigo-400"
                            >
                                {{ admins }}
                            </p>
                        </div>
                    </div>
                </div>

                <!-- ── Búsqueda + Tabla ── -->
                <div
                    class="overflow-hidden rounded-xl border border-gray-200 bg-white shadow-sm dark:border-gray-700 dark:bg-gray-800"
                >
                    <!-- Barra de búsqueda -->
                    <div
                        class="border-b border-gray-200 px-6 py-4 dark:border-gray-700"
                    >
                        <div class="relative max-w-sm">
                            <svg
                                class="pointer-events-none absolute top-1/2 left-3 h-4 w-4 -translate-y-1/2 text-gray-400 dark:text-gray-500"
                                fill="none"
                                viewBox="0 0 24 24"
                                stroke-width="2"
                                stroke="currentColor"
                            >
                                <path
                                    stroke-linecap="round"
                                    stroke-linejoin="round"
                                    d="m21 21-4.35-4.35M17 11A6 6 0 1 1 5 11a6 6 0 0 1 12 0Z"
                                />
                            </svg>
                            <input
                                v-model="searchQuery"
                                type="text"
                                placeholder="Buscar por nombre, email o DNI..."
                                class="w-full rounded-lg border border-gray-300 bg-gray-50 py-2 pr-8 pl-9 text-sm text-gray-900 placeholder-gray-400 transition-all focus:border-blue-500 focus:bg-white focus:ring-2 focus:ring-blue-500/20 focus:outline-none dark:border-gray-600 dark:bg-gray-900 dark:text-white dark:placeholder-gray-500 dark:focus:border-blue-400 dark:focus:bg-gray-800 dark:focus:ring-blue-400/20"
                            />
                            <button
                                v-if="searchQuery"
                                @click="searchQuery = ''"
                                class="absolute top-1/2 right-2.5 -translate-y-1/2 text-gray-400 hover:text-gray-600 dark:text-gray-500 dark:hover:text-gray-300"
                            >
                                <svg
                                    class="h-3.5 w-3.5"
                                    fill="none"
                                    viewBox="0 0 24 24"
                                    stroke-width="2.5"
                                    stroke="currentColor"
                                >
                                    <path
                                        stroke-linecap="round"
                                        stroke-linejoin="round"
                                        d="M6 18 18 6M6 6l12 12"
                                    />
                                </svg>
                            </button>
                        </div>
                        <!-- mensaje del Search -->
                        <p
                            class="mt-1.5 text-xs text-gray-500 dark:text-gray-400"
                        >
                            <template v-if="searchQuery">
                                <span
                                    class="font-medium text-blue-600 dark:text-blue-400"
                                    >{{ usuariosFiltrados.length }}</span
                                >
                                resultado{{
                                    usuariosFiltrados.length !== 1 ? 's' : ''
                                }}
                                para "<span
                                    class="font-medium text-gray-700 dark:text-gray-300"
                                    >{{ searchQuery }}</span
                                >"
                            </template>
                            <template v-else>
                                {{ users.length }} usuario{{
                                    users.length !== 1 ? 's' : ''
                                }}
                                registrado{{ users.length !== 1 ? 's' : '' }}
                            </template>
                        </p>
                    </div>

                    <!-- Tabla -->
                    <div class="overflow-x-auto">
                        <table class="w-full text-sm">
                            <thead
                                class="border-b border-gray-200 bg-gray-50 dark:border-gray-700 dark:bg-gray-900/50"
                            >
                                <tr>
                                    <th
                                        class="px-5 py-3 text-left text-xs font-semibold tracking-wide text-gray-600 uppercase dark:text-gray-400"
                                    >
                                        Usuario
                                    </th>
                                    <th
                                        class="px-5 py-3 text-left text-xs font-semibold tracking-wide text-gray-600 uppercase dark:text-gray-400"
                                    >
                                        Correo
                                    </th>
                                    <th
                                        class="px-5 py-3 text-left text-xs font-semibold tracking-wide text-gray-600 uppercase dark:text-gray-400"
                                    >
                                        DNI
                                    </th>
                                    <th
                                        class="px-5 py-3 text-left text-xs font-semibold tracking-wide text-gray-600 uppercase dark:text-gray-400"
                                    >
                                        Teléfono
                                    </th>
                                    <th
                                        class="px-5 py-3 text-left text-xs font-semibold tracking-wide text-gray-600 uppercase dark:text-gray-400"
                                    >
                                        Rol
                                    </th>
                                    <th
                                        class="px-5 py-3 text-left text-xs font-semibold tracking-wide text-gray-600 uppercase dark:text-gray-400"
                                    >
                                        Estado
                                    </th>
                                    <th
                                        class="px-5 py-3 text-left text-xs font-semibold tracking-wide text-gray-600 uppercase dark:text-gray-400"
                                    >
                                        Acciones
                                    </th>
                                </tr>
                            </thead>
                            <tbody
                                class="divide-y divide-gray-100 dark:divide-gray-700"
                            >
                                <tr v-if="usuariosFiltrados.length === 0">
                                    <td
                                        colspan="7"
                                        class="px-5 py-10 text-center text-gray-500 dark:text-gray-400"
                                    >
                                        <svg
                                            class="mx-auto mb-2 h-10 w-10 text-gray-300 dark:text-gray-600"
                                            fill="none"
                                            viewBox="0 0 24 24"
                                            stroke-width="1.5"
                                            stroke="currentColor"
                                        >
                                            <path
                                                stroke-linecap="round"
                                                stroke-linejoin="round"
                                                d="M15.75 6a3.75 3.75 0 1 1-7.5 0 3.75 3.75 0 0 1 7.5 0ZM4.501 20.118a7.5 7.5 0 0 1 14.998 0A17.933 17.933 0 0 1 12 21.75c-2.676 0-5.216-.584-7.499-1.632Z"
                                            />
                                        </svg>
                                        <p class="text-sm font-medium">
                                            No hay usuarios registrados
                                        </p>
                                    </td>
                                </tr>
                                <tr
                                    v-for="user in usuariosFiltrados"
                                    :key="user.id"
                                    class="group transition-colors hover:bg-blue-50/30 dark:hover:bg-blue-900/20"
                                >
                                    <td class="px-5 py-3.5">
                                        <div class="flex items-center gap-3">
                                            <div
                                                class="flex h-8 w-8 shrink-0 items-center justify-center rounded-full bg-blue-600 text-xs font-bold text-white dark:bg-blue-500"
                                            >
                                                {{
                                                    user.name
                                                        .charAt(0)
                                                        .toUpperCase()
                                                }}{{
                                                    user.lastname
                                                        .charAt(0)
                                                        .toUpperCase()
                                                }}
                                            </div>
                                            <div>
                                                <p
                                                    class="text-sm leading-tight font-semibold text-gray-900 dark:text-white"
                                                >
                                                    {{ user.name }}
                                                    {{ user.lastname }}
                                                </p>
                                                <p
                                                    class="mt-0.5 text-xs text-gray-500 dark:text-gray-400"
                                                >
                                                    ID #{{ user.id }}
                                                </p>
                                            </div>
                                        </div>
                                    </td>
                                    <td
                                        class="px-5 py-3.5 text-sm text-gray-600 dark:text-gray-400"
                                    >
                                        {{ user.email }}
                                    </td>
                                    <td
                                        class="px-5 py-3.5 font-mono text-sm text-gray-600 dark:text-gray-400"
                                    >
                                        {{ user.dni }}
                                    </td>
                                    <td
                                        class="px-5 py-3.5 text-sm text-gray-600 dark:text-gray-400"
                                    >
                                        {{ user.phone }}
                                    </td>
                                    <td class="px-5 py-3.5">
                                        <span
                                            class="inline-flex items-center rounded-full px-2.5 py-0.5 text-xs font-semibold"
                                            :class="roleBadgeClass(user.role)"
                                        >
                                            {{ roleLabel(user.role) }}
                                        </span>
                                    </td>
                                    <td class="px-5 py-3.5">
                                        <span
                                            class="inline-flex items-center gap-1.5 rounded-full px-2.5 py-0.5 text-xs font-semibold"
                                            :class="
                                                user.state === 'active'
                                                    ? 'bg-green-100 text-green-700 dark:bg-green-900/30 dark:text-green-400'
                                                    : 'bg-gray-100 text-gray-500 dark:bg-gray-700 dark:text-gray-400'
                                            "
                                        >
                                            <span
                                                class="h-1.5 w-1.5 rounded-full"
                                                :class="
                                                    user.state === 'active'
                                                        ? 'bg-green-500 dark:bg-green-400'
                                                        : 'bg-gray-400 dark:bg-gray-500'
                                                "
                                            ></span>
                                            {{
                                                user.state === 'active'
                                                    ? 'Activo'
                                                    : 'Inactivo'
                                            }}
                                        </span>
                                    </td>
                                    <td class="px-5 py-3.5">
                                        <div
                                            class="flex items-center gap-2 opacity-70 transition-opacity group-hover:opacity-100"
                                        >
                                            <button
                                                @click="startEdit(user)"
                                                :disabled="
                                                    form.processing ||
                                                    deleteForm.processing
                                                "
                                                class="flex items-center gap-1.5 rounded-lg border border-gray-300 bg-white px-3 py-1.5 text-xs font-medium text-gray-700 transition-all hover:bg-gray-50 disabled:opacity-50 dark:border-gray-600 dark:bg-gray-800 dark:text-gray-300 dark:hover:bg-gray-700"
                                            >
                                                <svg
                                                    class="h-3.5 w-3.5"
                                                    fill="none"
                                                    viewBox="0 0 24 24"
                                                    stroke-width="2"
                                                    stroke="currentColor"
                                                >
                                                    <path
                                                        stroke-linecap="round"
                                                        stroke-linejoin="round"
                                                        d="m16.862 4.487 1.687-1.688a1.875 1.875 0 1 1 2.652 2.652L10.582 16.07a4.5 4.5 0 0 1-1.897 1.13L6 18l.8-2.685a4.5 4.5 0 0 1 1.13-1.897l8.932-8.931Zm0 0L19.5 7.125"
                                                    />
                                                </svg>
                                                Editar
                                            </button>
                                            <button
                                                @click="remove(user)"
                                                :disabled="
                                                    form.processing ||
                                                    deleteForm.processing
                                                "
                                                class="flex items-center gap-1.5 rounded-lg bg-red-50 px-3 py-1.5 text-xs font-medium text-red-600 transition-all hover:bg-red-100 disabled:opacity-50 dark:bg-red-900/30 dark:text-red-400 dark:hover:bg-red-900/50"
                                            >
                                                <svg
                                                    class="h-3.5 w-3.5"
                                                    fill="none"
                                                    viewBox="0 0 24 24"
                                                    stroke-width="2"
                                                    stroke="currentColor"
                                                >
                                                    <path
                                                        stroke-linecap="round"
                                                        stroke-linejoin="round"
                                                        d="m14.74 9-.346 9m-4.788 0L9.26 9m9.968-3.21c.342.052.682.107 1.022.166m-1.022-.165L18.16 19.673a2.25 2.25 0 0 1-2.244 2.077H8.084a2.25 2.25 0 0 1-2.244-2.077L4.772 5.79m14.456 0a48.108 48.108 0 0 0-3.478-.397m-12 .562c.34-.059.68-.114 1.022-.165m0 0a48.11 48.11 0 0 1 3.478-.397m7.5 0v-.916c0-1.18-.91-2.164-2.09-2.201a51.964 51.964 0 0 0-3.32 0c-1.18.037-2.09 1.022-2.09 2.201v.916m7.5 0a48.667 48.667 0 0 0-7.5 0"
                                                    />
                                                </svg>
                                                Eliminar
                                            </button>
                                        </div>
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    </AppLayout>

    <!-- ══════════════════════════════════════════════════
         MODAL: Nuevo / Editar Usuario
    ══════════════════════════════════════════════════ -->
    <Teleport to="body">
        <div
            v-if="showModal"
            class="fixed inset-0 z-[70] flex items-center justify-center p-4"
        >
            <!-- Backdrop -->
            <div
                class="absolute inset-0 bg-gray-900/60 backdrop-blur-sm dark:bg-gray-950/80"
                @click="resetForm"
            ></div>

            <!-- Panel -->
            <div
                class="relative z-10 flex max-h-[92vh] w-full max-w-4xl flex-col rounded-2xl bg-white shadow-2xl dark:bg-gray-800"
            >
                <!-- Header -->
                <div
                    class="flex shrink-0 items-center justify-between border-b border-gray-200 px-7 py-5 dark:border-gray-700"
                >
                    <div>
                        <h3
                            class="text-xl font-bold text-gray-900 dark:text-white"
                        >
                            {{
                                isEditing
                                    ? 'Editar Usuario'
                                    : 'Registrar Nuevo Usuario'
                            }}
                        </h3>
                        <p
                            class="mt-0.5 text-sm text-gray-500 dark:text-gray-400"
                        >
                            {{
                                isEditing
                                    ? 'Modifica los datos del usuario seleccionado'
                                    : 'Completa los campos para crear un nuevo acceso al sistema'
                            }}
                        </p>
                    </div>
                    <button
                        @click="resetForm"
                        class="rounded-lg p-2 text-gray-400 transition-colors hover:bg-gray-100 hover:text-gray-600 dark:text-gray-500 dark:hover:bg-gray-700 dark:hover:text-gray-300"
                    >
                        <svg
                            class="h-5 w-5"
                            fill="none"
                            viewBox="0 0 24 24"
                            stroke-width="2"
                            stroke="currentColor"
                        >
                            <path
                                stroke-linecap="round"
                                stroke-linejoin="round"
                                d="M6 18 18 6M6 6l12 12"
                            />
                        </svg>
                    </button>
                </div>

                <!-- Body -->
                <form
                    @submit.prevent="submit"
                    class="space-y-6 overflow-y-auto px-7 py-6"
                >
                    <!-- Sección: Datos Personales -->
                    <div>
                        <div class="mb-4 flex items-center gap-2">
                            <div
                                class="h-5 w-1 rounded-full bg-blue-600 dark:bg-blue-500"
                            ></div>
                            <h4
                                class="text-sm font-bold tracking-wide text-gray-700 uppercase dark:text-gray-300"
                            >
                                Datos Personales
                            </h4>
                        </div>
                        <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                            <div>
                                <label
                                    class="mb-1.5 block text-sm font-medium text-gray-700 dark:text-gray-300"
                                    >Nombre *</label
                                >
                                <input
                                    v-model="form.name"
                                    type="text"
                                    required
                                    placeholder="Ej: Jorge"
                                    class="w-full rounded-lg border border-gray-300 bg-white px-3 py-2.5 text-sm text-gray-900 placeholder-gray-400 transition-all focus:border-blue-500 focus:ring-2 focus:ring-blue-500/20 focus:outline-none dark:border-gray-600 dark:bg-gray-900 dark:text-white dark:placeholder-gray-500 dark:focus:border-blue-400 dark:focus:ring-blue-400/20"
                                />
                                <InputError :message="form.errors.name" />
                            </div>
                            <div>
                                <label
                                    class="mb-1.5 block text-sm font-medium text-gray-700 dark:text-gray-300"
                                    >Apellido *</label
                                >
                                <input
                                    v-model="form.lastname"
                                    type="text"
                                    required
                                    placeholder="Ej: Almeida"
                                    class="w-full rounded-lg border border-gray-300 bg-white px-3 py-2.5 text-sm text-gray-900 placeholder-gray-400 transition-all focus:border-blue-500 focus:ring-2 focus:ring-blue-500/20 focus:outline-none dark:border-gray-600 dark:bg-gray-900 dark:text-white dark:placeholder-gray-500 dark:focus:border-blue-400 dark:focus:ring-blue-400/20"
                                />
                                <InputError :message="form.errors.lastname" />
                            </div>
                            <div>
                                <label
                                    class="mb-1.5 block text-sm font-medium text-gray-700 dark:text-gray-300"
                                >
                                    DNI *
                                    <span
                                        v-if="isEditing"
                                        class="ml-1 text-xs font-normal text-gray-500 dark:text-gray-400"
                                        >(no editable)</span
                                    >
                                </label>
                                <input
                                    v-model="form.dni"
                                    type="text"
                                    :disabled="isEditing"
                                    required
                                    class="w-full rounded-lg border border-gray-300 bg-white px-3 py-2.5 text-sm text-gray-900 placeholder-gray-400 transition-all focus:border-blue-500 focus:ring-2 focus:ring-blue-500/20 focus:outline-none disabled:cursor-not-allowed disabled:bg-gray-100 disabled:text-gray-500 dark:border-gray-600 dark:bg-gray-900 dark:text-white dark:placeholder-gray-500 dark:focus:border-blue-400 dark:focus:ring-blue-400/20 dark:disabled:bg-gray-800 dark:disabled:text-gray-400"
                                    placeholder="12345678"
                                />
                                <InputError :message="form.errors.dni" />
                            </div>
                            <div>
                                <label
                                    class="mb-1.5 block text-sm font-medium text-gray-700 dark:text-gray-300"
                                    >Celular *</label
                                >
                                <input
                                    v-model="form.phone"
                                    type="text"
                                    required
                                    placeholder="987654321"
                                    class="w-full rounded-lg border border-gray-300 bg-white px-3 py-2.5 text-sm text-gray-900 placeholder-gray-400 transition-all focus:border-blue-500 focus:ring-2 focus:ring-blue-500/20 focus:outline-none dark:border-gray-600 dark:bg-gray-900 dark:text-white dark:placeholder-gray-500 dark:focus:border-blue-400 dark:focus:ring-blue-400/20"
                                />
                                <InputError :message="form.errors.phone" />
                            </div>
                            <div class="sm:col-span-2">
                                <label
                                    class="mb-1.5 block text-sm font-medium text-gray-700 dark:text-gray-300"
                                    >Dirección *</label
                                >
                                <input
                                    v-model="form.address"
                                    type="text"
                                    required
                                    placeholder="Ej: Jr. 28 de Julio 123"
                                    class="w-full rounded-lg border border-gray-300 bg-white px-3 py-2.5 text-sm text-gray-900 placeholder-gray-400 transition-all focus:border-blue-500 focus:ring-2 focus:ring-blue-500/20 focus:outline-none dark:border-gray-600 dark:bg-gray-900 dark:text-white dark:placeholder-gray-500 dark:focus:border-blue-400 dark:focus:ring-blue-400/20"
                                />
                                <InputError :message="form.errors.address" />
                            </div>
                            <div>
                                <label
                                    class="mb-1.5 block text-sm font-medium text-gray-700 dark:text-gray-300"
                                    >N° de Hijos</label
                                >
                                <input
                                    v-model="form.children"
                                    type="number"
                                    min="0"
                                    placeholder="0"
                                    class="w-full rounded-lg border border-gray-300 bg-white px-3 py-2.5 text-sm text-gray-900 placeholder-gray-400 transition-all focus:border-blue-500 focus:ring-2 focus:ring-blue-500/20 focus:outline-none dark:border-gray-600 dark:bg-gray-900 dark:text-white dark:placeholder-gray-500 dark:focus:border-blue-400 dark:focus:ring-blue-400/20"
                                />
                                <InputError :message="form.errors.children" />
                            </div>
                        </div>
                    </div>

                    <!-- Divider -->
                    <hr class="border-gray-200 dark:border-gray-700" />

                    <!-- Sección: Datos Laborales -->
                    <div>
                        <div class="mb-4 flex items-center gap-2">
                            <div
                                class="h-5 w-1 rounded-full bg-indigo-500 dark:bg-indigo-400"
                            ></div>
                            <h4
                                class="text-sm font-bold tracking-wide text-gray-700 uppercase dark:text-gray-300"
                            >
                                Datos Laborales
                            </h4>
                        </div>
                        <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                            <div>
                                <label
                                    class="mb-1.5 block text-sm font-medium text-gray-700 dark:text-gray-300"
                                    >Afiliado *</label
                                >
                                <select
                                    v-model="form.affiliate"
                                    required
                                    class="w-full rounded-lg border border-gray-300 bg-white px-3 py-2.5 text-sm text-gray-900 transition-all focus:border-blue-500 focus:ring-2 focus:ring-blue-500/20 focus:outline-none dark:border-gray-600 dark:bg-gray-900 dark:text-white dark:focus:border-blue-400 dark:focus:ring-blue-400/20"
                                >
                                    <option value="" disabled>
                                        Seleccionar...
                                    </option>
                                    <option value="ONP">ONP</option>
                                    <option value="AFP">AFP</option>
                                </select>
                                <InputError :message="form.errors.affiliate" />
                            </div>
                            <div>
                                <label
                                    class="mb-1.5 block text-sm font-medium text-gray-700 dark:text-gray-300"
                                    >Asegurado *</label
                                >
                                <select
                                    v-model="form.insured"
                                    required
                                    class="w-full rounded-lg border border-gray-300 bg-white px-3 py-2.5 text-sm text-gray-900 transition-all focus:border-blue-500 focus:ring-2 focus:ring-blue-500/20 focus:outline-none dark:border-gray-600 dark:bg-gray-900 dark:text-white dark:focus:border-blue-400 dark:focus:ring-blue-400/20"
                                >
                                    <option value="" disabled>
                                        Seleccionar...
                                    </option>
                                    <option value="EsSalud">EsSalud</option>
                                    <option value="SIS">SIS</option>
                                </select>
                                <InputError :message="form.errors.insured" />
                            </div>
                            <div>
                                <label
                                    class="mb-1.5 block text-sm font-medium text-gray-700 dark:text-gray-300"
                                    >Modalidad de Trabajo *</label
                                >
                                <select
                                    v-model="form.work_modality"
                                    required
                                    class="w-full rounded-lg border border-gray-300 bg-white px-3 py-2.5 text-sm text-gray-900 transition-all focus:border-blue-500 focus:ring-2 focus:ring-blue-500/20 focus:outline-none dark:border-gray-600 dark:bg-gray-900 dark:text-white dark:focus:border-blue-400 dark:focus:ring-blue-400/20"
                                >
                                    <option value="" disabled>
                                        Seleccionar...
                                    </option>
                                    <option value="fullTime">Full Time</option>
                                    <option value="partTime">Part Time</option>
                                </select>
                                <InputError
                                    :message="form.errors.work_modality"
                                />
                            </div>
                            <div>
                                <label
                                    class="mb-1.5 block text-sm font-medium text-gray-700 dark:text-gray-300"
                                >
                                    Fecha de Ingreso
                                    <span
                                        v-if="isEditing"
                                        class="ml-1 text-xs font-normal text-gray-500 dark:text-gray-400"
                                        >(opcional)</span
                                    >
                                </label>
                                <input
                                    v-model="form.entry_date"
                                    type="date"
                                    :required="!isEditing"
                                    class="w-full rounded-lg border border-gray-300 bg-white px-3 py-2.5 text-sm text-gray-900 transition-all focus:border-blue-500 focus:ring-2 focus:ring-blue-500/20 focus:outline-none dark:border-gray-600 dark:bg-gray-900 dark:text-white dark:focus:border-blue-400 dark:focus:ring-blue-400/20"
                                />
                                <InputError :message="form.errors.entry_date" />
                            </div>
                            <div>
                                <label
                                    class="mb-1.5 block text-sm font-medium text-gray-700 dark:text-gray-300"
                                    >Retención *</label
                                >
                                <select
                                    v-model="form.retention"
                                    required
                                    class="w-full rounded-lg border border-gray-300 bg-white px-3 py-2.5 text-sm text-gray-900 transition-all focus:border-blue-500 focus:ring-2 focus:ring-blue-500/20 focus:outline-none dark:border-gray-600 dark:bg-gray-900 dark:text-white dark:focus:border-blue-400 dark:focus:ring-blue-400/20"
                                >
                                    <option value="" disabled>
                                        Seleccionar...
                                    </option>
                                    <option value="yes">Sí</option>
                                    <option value="no">No</option>
                                </select>
                                <InputError :message="form.errors.retention" />
                            </div>
                            <div>
                                <label
                                    class="mb-1.5 block text-sm font-medium text-gray-700 dark:text-gray-300"
                                    >Ingreso a Planilla *</label
                                >
                                <select
                                    v-model="form.entry_to_payroll"
                                    required
                                    class="w-full rounded-lg border border-gray-300 bg-white px-3 py-2.5 text-sm text-gray-900 transition-all focus:border-blue-500 focus:ring-2 focus:ring-blue-500/20 focus:outline-none dark:border-gray-600 dark:bg-gray-900 dark:text-white dark:focus:border-blue-400 dark:focus:ring-blue-400/20"
                                >
                                    <option value="" disabled>
                                        Seleccionar...
                                    </option>
                                    <option value="yes">Sí</option>
                                    <option value="no">No</option>
                                </select>
                                <InputError
                                    :message="form.errors.entry_to_payroll"
                                />
                            </div>
                        </div>
                    </div>

                    <!-- Divider -->
                    <hr class="border-gray-200 dark:border-gray-700" />

                    <!-- Sección: Acceso al Sistema -->
                    <div>
                        <div class="mb-4 flex items-center gap-2">
                            <div
                                class="h-5 w-1 rounded-full bg-green-500 dark:bg-green-400"
                            ></div>
                            <h4
                                class="text-sm font-bold tracking-wide text-gray-700 uppercase dark:text-gray-300"
                            >
                                Acceso al Sistema
                            </h4>
                        </div>
                        <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                            <div class="sm:col-span-2">
                                <label
                                    class="mb-1.5 block text-sm font-medium text-gray-700 dark:text-gray-300"
                                >
                                    Correo Electrónico *
                                    <span
                                        v-if="isEditing"
                                        class="ml-1 text-xs font-normal text-gray-500 dark:text-gray-400"
                                        >(no editable)</span
                                    >
                                </label>
                                <input
                                    v-model="form.email"
                                    type="email"
                                    :disabled="isEditing"
                                    required
                                    placeholder="Ej: usuario@empresa.com"
                                    class="w-full rounded-lg border border-gray-300 bg-white px-3 py-2.5 text-sm text-gray-900 placeholder-gray-400 transition-all focus:border-blue-500 focus:ring-2 focus:ring-blue-500/20 focus:outline-none disabled:cursor-not-allowed disabled:bg-gray-100 disabled:text-gray-500 dark:border-gray-600 dark:bg-gray-900 dark:text-white dark:placeholder-gray-500 dark:focus:border-blue-400 dark:focus:ring-blue-400/20 dark:disabled:bg-gray-800 dark:disabled:text-gray-400"
                                />
                                <InputError :message="form.errors.email" />
                            </div>
                            <div>
                                <label
                                    class="mb-1.5 block text-sm font-medium text-gray-700 dark:text-gray-300"
                                    >Rol *</label
                                >
                                <select
                                    v-model="form.role"
                                    required
                                    class="w-full rounded-lg border border-gray-300 bg-white px-3 py-2.5 text-sm text-gray-900 transition-all focus:border-blue-500 focus:ring-2 focus:ring-blue-500/20 focus:outline-none dark:border-gray-600 dark:bg-gray-900 dark:text-white dark:focus:border-blue-400 dark:focus:ring-blue-400/20"
                                >
                                    <option value="" disabled>
                                        Seleccionar rol...
                                    </option>
                                    <option value="root">Root</option>
                                    <option value="managment">Gerencia</option>
                                    <option value="administrator_general">
                                        Administrador General
                                    </option>
                                    <option value="logistic_general">
                                        Logística General
                                    </option>
                                    <option value="administrator">
                                        Administrador
                                    </option>
                                    <option value="logistic">Logística</option>
                                    <option value="cashier">Cajero</option>
                                    <option value="asistente">Asistente</option>
                                    <option value="cliente">Cliente</option>
                                </select>
                                <InputError :message="form.errors.role" />
                            </div>
                            <div>
                                <label
                                    class="mb-1.5 block text-sm font-medium text-gray-700 dark:text-gray-300"
                                    >Estado *</label
                                >
                                <select
                                    v-model="form.state"
                                    required
                                    class="w-full rounded-lg border border-gray-300 bg-white px-3 py-2.5 text-sm text-gray-900 transition-all focus:border-blue-500 focus:ring-2 focus:ring-blue-500/20 focus:outline-none dark:border-gray-600 dark:bg-gray-900 dark:text-white dark:focus:border-blue-400 dark:focus:ring-blue-400/20"
                                >
                                    <option value="" disabled>
                                        Seleccionar estado...
                                    </option>
                                    <option value="active">Activo</option>
                                    <option value="inactive">Inactivo</option>
                                </select>
                                <InputError :message="form.errors.state" />
                            </div>
                            <div>
                                <label
                                    class="mb-1.5 block text-sm font-medium text-gray-700 dark:text-gray-300"
                                >
                                    Contraseña
                                    <span
                                        v-if="isEditing"
                                        class="ml-1 text-xs font-normal text-gray-500 dark:text-gray-400"
                                        >(opcional en edición)</span
                                    >
                                    <span
                                        v-else
                                        class="ml-0.5 text-red-500 dark:text-red-400"
                                        >*</span
                                    >
                                </label>
                                <input
                                    v-model="form.password"
                                    type="password"
                                    :required="!isEditing"
                                    placeholder="Mínimo 8 caracteres"
                                    class="w-full rounded-lg border border-gray-300 bg-white px-3 py-2.5 text-sm text-gray-900 placeholder-gray-400 transition-all focus:border-blue-500 focus:ring-2 focus:ring-blue-500/20 focus:outline-none dark:border-gray-600 dark:bg-gray-900 dark:text-white dark:placeholder-gray-500 dark:focus:border-blue-400 dark:focus:ring-blue-400/20"
                                />
                                <InputError :message="form.errors.password" />
                            </div>
                            <div>
                                <label
                                    class="mb-1.5 block text-sm font-medium text-gray-700 dark:text-gray-300"
                                >
                                    Confirmar Contraseña
                                    <span
                                        v-if="!isEditing"
                                        class="ml-0.5 text-red-500 dark:text-red-400"
                                        >*</span
                                    >
                                </label>
                                <input
                                    v-model="form.password_confirmation"
                                    type="password"
                                    :required="!isEditing"
                                    placeholder="Repite la contraseña"
                                    class="w-full rounded-lg border border-gray-300 bg-white px-3 py-2.5 text-sm text-gray-900 placeholder-gray-400 transition-all focus:border-blue-500 focus:ring-2 focus:ring-blue-500/20 focus:outline-none dark:border-gray-600 dark:bg-gray-900 dark:text-white dark:placeholder-gray-500 dark:focus:border-blue-400 dark:focus:ring-blue-400/20"
                                />
                            </div>
                        </div>
                    </div>
                </form>

                <!-- Footer -->
                <div
                    class="flex shrink-0 flex-col gap-3 rounded-b-2xl border-t border-gray-200 bg-gray-50 px-7 py-5 sm:flex-row-reverse dark:border-gray-700 dark:bg-gray-900"
                >
                    <button
                        type="button"
                        @click="submit"
                        :disabled="form.processing || deleteForm.processing"
                        class="flex w-full items-center justify-center gap-2 rounded-lg bg-blue-600 px-6 py-2.5 text-sm font-semibold text-white shadow-lg shadow-blue-600/30 transition-all hover:scale-105 hover:bg-blue-700 hover:shadow-blue-600/50 focus:ring-2 focus:ring-blue-500/50 focus:outline-none disabled:opacity-50 sm:w-auto dark:bg-blue-500 dark:shadow-blue-500/30 dark:hover:bg-blue-600 dark:hover:shadow-blue-500/50"
                    >
                        <svg
                            v-if="form.processing"
                            class="h-4 w-4 animate-spin"
                            fill="none"
                            viewBox="0 0 24 24"
                        >
                            <circle
                                class="opacity-25"
                                cx="12"
                                cy="12"
                                r="10"
                                stroke="currentColor"
                                stroke-width="4"
                            />
                            <path
                                class="opacity-75"
                                fill="currentColor"
                                d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4z"
                            />
                        </svg>
                        {{ isEditing ? 'Actualizar Usuario' : 'Crear Usuario' }}
                    </button>
                    <button
                        type="button"
                        @click="resetForm"
                        class="w-full rounded-lg border border-gray-300 bg-white px-6 py-2.5 text-sm font-semibold text-gray-700 transition-all hover:bg-gray-50 sm:w-auto dark:border-gray-600 dark:bg-gray-800 dark:text-gray-300 dark:hover:bg-gray-700"
                    >
                        Cancelar
                    </button>
                </div>
            </div>
        </div>
    </Teleport>
</template>
