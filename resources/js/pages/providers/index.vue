<script setup lang="ts">
import { Head, useForm } from '@inertiajs/vue3';
import {
    Building2,
    Eye,
    Mail,
    MapPin,
    Pencil,
    Phone,
    Plus,
    SearchX,
    Trash2,
    Truck,
} from 'lucide-vue-next';
import { computed, ref, watch } from 'vue';
import ProviderController from '@/actions/App/Http/Controllers/ProviderController';
import RoutePlate from '@/components/hyper/RoutePlate.vue';
import {
    controlClass,
    dangerRowActionClass,
    primaryButtonClass,
    rowActionClass,
    secondaryButtonClass,
    textareaClass,
} from '@/components/people/controls';
import EmptyRows from '@/components/people/EmptyRows.vue';
import FigureStrip from '@/components/people/FigureStrip.vue';
import FormField from '@/components/people/FormField.vue';
import FormSheet from '@/components/people/FormSheet.vue';
import Initials from '@/components/people/Initials.vue';
import SearchBox from '@/components/people/SearchBox.vue';
import StatePill from '@/components/people/StatePill.vue';
import ProductPicker from '@/components/ProductPicker.vue';
import {
    Sheet,
    SheetContent,
    SheetDescription,
    SheetHeader,
    SheetTitle,
} from '@/components/ui/sheet';
import { useAlerts } from '@/composables/useAlerts';
import type { LookupProduct } from '@/composables/useProductLookup';
import AppLayout from '@/layouts/AppLayout.vue';
import { formatInteger } from '@/lib/format';
import { type BreadcrumbItem } from '@/types';

type Provider = {
    id: number;
    id_products: number;
    ruc: string;
    company_name: string;
    contact_person: string;
    phone: number;
    address: string;
    email: string;
    category: string;
    description_products: string;
    status: string;
};

type Props = {
    providers: Provider[];
};

const props = defineProps<Props>();
const providers = computed(() => props.providers);
const alerts = useAlerts();

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Proveedores', href: ProviderController.index.url() },
];

const CATEGORIES: Record<string, string> = {
    wholesaler: 'Mayorista',
    retailer: 'Minorista',
    distributor: 'Distribuidor',
    manufacturer: 'Fabricante',
};
const categoryLabel = (category: string) => CATEGORIES[category] ?? category;

// ── Cifras ──
const figures = computed(() => [
    { label: 'Proveedores', value: formatInteger(providers.value.length) },
    {
        label: 'Activos',
        value: formatInteger(
            providers.value.filter((p) => p.status === 'active').length,
        ),
        tone: 'success' as const,
    },
    {
        label: 'Productos que te surten',
        value: formatInteger(
            new Set(providers.value.map((p) => p.id_products)).size,
        ),
    },
]);

// ── Búsqueda (la lista completa ya está en la página) ──
const searchQuery = ref('');
const filtered = computed(() => {
    const q = searchQuery.value.trim().toLowerCase();
    if (!q) {
        return providers.value;
    }

    return providers.value.filter(
        (p) =>
            p.company_name.toLowerCase().includes(q) ||
            p.ruc.toLowerCase().includes(q) ||
            String(p.phone).includes(q) ||
            (p.contact_person ?? '').toLowerCase().includes(q),
    );
});
const rangeLabel = computed(() =>
    searchQuery.value
        ? `${filtered.value.length} de ${providers.value.length} proveedores`
        : `Mostrando los ${providers.value.length} proveedores`,
);

// ── Formulario en panel lateral ──
const sheetOpen = ref(false);
const editingId = ref<number | null>(null);
const isEditing = computed(() => editingId.value !== null);

const form = useForm({
    id_products: '' as number | '',
    ruc: '',
    company_name: '',
    contact_person: '',
    phone: '' as number | '',
    address: '',
    email: '',
    category: '',
    description_products: '',
    status: 'active',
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

const startEdit = (provider: Provider): void => {
    viewOpen.value = false;
    editingId.value = provider.id;
    form.clearErrors();
    form.company_name = provider.company_name;
    form.contact_person = provider.contact_person;
    form.ruc = provider.ruc;
    form.phone = provider.phone || '';
    form.address = provider.address;
    form.email = provider.email;
    form.category = provider.category;
    form.id_products = provider.id_products || '';
    form.description_products = provider.description_products;
    form.status = provider.status;
    sheetOpen.value = true;
};

const submit = (): void => {
    const wasEditing = isEditing.value;
    const options = {
        preserveScroll: true,
        onSuccess: () => {
            sheetOpen.value = false;
            alerts.toast(
                wasEditing ? 'Proveedor actualizado' : 'Proveedor creado',
            );
        },
    };
    if (isEditing.value && editingId.value !== null) {
        form.put(ProviderController.update.url(editingId.value), options);
        return;
    }
    form.post(ProviderController.store.url(), options);
};

const autocompleteDescription = (selected: LookupProduct): void => {
    form.description_products = selected.description ?? '';
};

const remove = async (provider: Provider): Promise<void> => {
    const confirmed = await alerts.confirm(
        `¿Eliminar a ${provider.company_name}?`,
        'Las compras que ya registraste con este proveedor se conservan.',
        { confirmText: 'Sí, eliminar', danger: true },
    );
    if (!confirmed) {
        return;
    }
    viewOpen.value = false;
    deleteForm.delete(ProviderController.destroy.url(provider.id), {
        preserveScroll: true,
        onSuccess: () => alerts.toast('Proveedor eliminado'),
    });
};

// ── Ficha del proveedor ──
const viewOpen = ref(false);
const selected = ref<Provider | null>(null);
const openView = (provider: Provider): void => {
    selected.value = provider;
    viewOpen.value = true;
};

// ── Pedido rápido (nota para llamar o escribir al proveedor) ──
const orderOpen = ref(false);
const orderProvider = ref<Provider | null>(null);
const orderProduct = ref('');
const orderQuantity = ref(1);
const orderNotes = ref('');

const openOrder = (provider: Provider): void => {
    viewOpen.value = false;
    orderProvider.value = provider;
    orderProduct.value = provider.description_products;
    orderQuantity.value = 1;
    orderNotes.value = '';
    orderOpen.value = true;
};

const confirmOrder = (): void => {
    if (!orderProvider.value || orderQuantity.value < 1) {
        return;
    }
    orderOpen.value = false;
    alerts.success(
        'Pedido anotado',
        `${orderProvider.value.company_name}: ${orderQuantity.value} unidades de ${orderProduct.value || 'producto'}. Llama o escribe al ${orderProvider.value.phone} para confirmarlo.`,
    );
};
</script>

<template>
    <Head title="Proveedores" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <div class="space-y-6">
            <RoutePlate
                as="h1"
                title="Proveedores"
                subtitle="Quién te surte cada producto y cómo contactarlo."
            >
                <button
                    type="button"
                    :class="primaryButtonClass"
                    @click="startCreate"
                >
                    <Plus class="size-5" aria-hidden="true" />
                    Nuevo proveedor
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
                aria-labelledby="providers-list-title"
                class="animate-rise overflow-hidden rounded-lg border border-border bg-card"
            >
                <div
                    class="flex flex-col gap-3 border-b border-border p-4 sm:flex-row sm:items-center sm:justify-between"
                >
                    <SearchBox
                        v-model="searchQuery"
                        label="Buscar proveedor"
                        placeholder="Empresa, RUC, contacto o celular"
                    />
                    <h2
                        id="providers-list-title"
                        class="text-sm text-muted-foreground tabular-nums"
                        aria-live="polite"
                    >
                        {{ rangeLabel }}
                    </h2>
                </div>

                <EmptyRows
                    v-if="providers.length === 0"
                    :icon="Building2"
                    title="Aún no hay proveedores"
                    text="Registra a quien te surte para saber a quién pedir cuando falte stock."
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

                <EmptyRows
                    v-else-if="filtered.length === 0"
                    :icon="SearchX"
                    title="Ningún proveedor coincide"
                    text="Prueba con el RUC o solo una parte del nombre."
                >
                    <button
                        type="button"
                        :class="secondaryButtonClass"
                        @click="searchQuery = ''"
                    >
                        Ver todos
                    </button>
                </EmptyRows>

                <template v-else>
                    <table class="hidden w-full text-base md:table">
                        <thead
                            class="border-b border-border bg-muted/50 text-left text-sm text-muted-foreground"
                        >
                            <tr>
                                <th scope="col" class="px-4 py-3 font-semibold">
                                    Proveedor
                                </th>
                                <th
                                    scope="col"
                                    class="hidden px-4 py-3 font-semibold lg:table-cell"
                                >
                                    Contacto
                                </th>
                                <th scope="col" class="px-4 py-3 font-semibold">
                                    Te surte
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
                                v-for="prov in filtered"
                                :key="prov.id"
                                class="hover:bg-muted/40"
                            >
                                <td class="px-4 py-2.5">
                                    <div class="flex items-center gap-3">
                                        <Initials :name="prov.company_name" />
                                        <div class="min-w-0">
                                            <p
                                                class="truncate font-semibold text-foreground"
                                            >
                                                {{ prov.company_name }}
                                            </p>
                                            <p
                                                class="text-sm text-muted-foreground tabular-nums"
                                            >
                                                RUC {{ prov.ruc }} ·
                                                {{
                                                    categoryLabel(prov.category)
                                                }}
                                            </p>
                                        </div>
                                    </div>
                                </td>
                                <td
                                    class="hidden px-4 py-2.5 text-sm lg:table-cell"
                                >
                                    <span class="block text-foreground">{{
                                        prov.contact_person || '—'
                                    }}</span>
                                    <a
                                        :href="`tel:${prov.phone}`"
                                        class="text-muted-foreground tabular-nums hover:underline"
                                        >{{ prov.phone }}</a
                                    >
                                </td>
                                <td
                                    class="max-w-64 truncate px-4 py-2.5 text-sm text-muted-foreground"
                                >
                                    {{ prov.description_products || '—' }}
                                </td>
                                <td class="px-4 py-2.5">
                                    <StatePill :state="prov.status" />
                                </td>
                                <td class="px-2 py-1.5">
                                    <div class="flex justify-end gap-1">
                                        <button
                                            type="button"
                                            :class="rowActionClass"
                                            @click="openOrder(prov)"
                                        >
                                            <Truck
                                                class="size-4"
                                                aria-hidden="true"
                                            />
                                            Pedir
                                        </button>
                                        <button
                                            type="button"
                                            :class="rowActionClass"
                                            @click="openView(prov)"
                                        >
                                            <Eye
                                                class="size-4"
                                                aria-hidden="true"
                                            />
                                            Ver
                                            <span class="sr-only">{{
                                                prov.company_name
                                            }}</span>
                                        </button>
                                        <button
                                            type="button"
                                            :class="rowActionClass"
                                            @click="startEdit(prov)"
                                        >
                                            <Pencil
                                                class="size-4"
                                                aria-hidden="true"
                                            />
                                            <span class="sr-only"
                                                >Editar
                                                {{ prov.company_name }}</span
                                            >
                                        </button>
                                        <button
                                            type="button"
                                            :class="dangerRowActionClass"
                                            :disabled="deleteForm.processing"
                                            @click="remove(prov)"
                                        >
                                            <Trash2
                                                class="size-4"
                                                aria-hidden="true"
                                            />
                                            <span class="sr-only"
                                                >Eliminar
                                                {{ prov.company_name }}</span
                                            >
                                        </button>
                                    </div>
                                </td>
                            </tr>
                        </tbody>
                    </table>

                    <ul class="divide-y divide-border md:hidden">
                        <li v-for="prov in filtered" :key="prov.id" class="p-4">
                            <button
                                type="button"
                                class="-m-2 flex w-[calc(100%+1rem)] items-start gap-3 rounded-md p-2 text-left hover:bg-muted/40"
                                @click="openView(prov)"
                            >
                                <Initials :name="prov.company_name" />
                                <span class="min-w-0 flex-1">
                                    <span
                                        class="block font-semibold break-words text-foreground"
                                        >{{ prov.company_name }}</span
                                    >
                                    <span
                                        class="block text-sm text-muted-foreground tabular-nums"
                                        >RUC {{ prov.ruc }} ·
                                        {{ categoryLabel(prov.category) }}</span
                                    >
                                    <span
                                        class="mt-1 block truncate text-sm text-muted-foreground"
                                        >{{ prov.description_products }}</span
                                    >
                                </span>
                                <StatePill :state="prov.status" />
                            </button>
                            <div class="mt-3 grid grid-cols-3 gap-2">
                                <button
                                    type="button"
                                    class="justify-center bg-brand text-brand-foreground hover:bg-brand/90"
                                    :class="rowActionClass"
                                    @click="openOrder(prov)"
                                >
                                    <Truck class="size-4" aria-hidden="true" />
                                    Pedir
                                </button>
                                <a
                                    :href="`tel:${prov.phone}`"
                                    class="justify-center border border-input"
                                    :class="rowActionClass"
                                >
                                    <Phone class="size-4" aria-hidden="true" />
                                    Llamar
                                </a>
                                <button
                                    type="button"
                                    class="justify-center border border-input"
                                    :class="rowActionClass"
                                    @click="startEdit(prov)"
                                >
                                    <Pencil class="size-4" aria-hidden="true" />
                                    Editar
                                </button>
                            </div>
                        </li>
                    </ul>
                </template>
            </section>
        </div>

        <!-- Ficha del proveedor -->
        <Sheet v-model:open="viewOpen">
            <SheetContent
                side="right"
                class="w-full gap-0 overflow-y-auto bg-card p-0 sm:max-w-lg"
            >
                <template v-if="selected">
                    <SheetHeader
                        class="flex-row items-center gap-3 border-b border-border px-5 pt-5 pr-14 pb-4"
                    >
                        <Initials :name="selected.company_name" />
                        <div class="min-w-0">
                            <SheetTitle
                                class="plate-title text-2xl break-words text-foreground"
                            >
                                {{ selected.company_name }}
                            </SheetTitle>
                            <SheetDescription
                                class="text-sm text-muted-foreground tabular-nums"
                            >
                                RUC {{ selected.ruc }} ·
                                {{ categoryLabel(selected.category) }}
                            </SheetDescription>
                        </div>
                    </SheetHeader>
                    <dl class="divide-y divide-border px-5">
                        <div class="grid gap-1 py-3">
                            <dt class="text-sm text-muted-foreground">
                                Estado
                            </dt>
                            <dd><StatePill :state="selected.status" /></dd>
                        </div>
                        <div class="grid gap-1 py-3">
                            <dt class="text-sm text-muted-foreground">
                                Te surte
                            </dt>
                            <dd class="text-base font-semibold text-foreground">
                                {{ selected.description_products || '—' }}
                            </dd>
                        </div>
                        <div class="grid gap-1 py-3">
                            <dt class="text-sm text-muted-foreground">
                                Persona de contacto
                            </dt>
                            <dd class="text-base text-foreground">
                                {{ selected.contact_person || '—' }}
                            </dd>
                        </div>
                        <div class="grid gap-1 py-3">
                            <dt class="text-sm text-muted-foreground">
                                Celular
                            </dt>
                            <dd>
                                <a
                                    :href="`tel:${selected.phone}`"
                                    class="inline-flex min-h-11 items-center gap-2 text-base font-semibold text-foreground tabular-nums underline"
                                >
                                    <Phone class="size-4" aria-hidden="true" />
                                    {{ selected.phone }}
                                </a>
                            </dd>
                        </div>
                        <div class="grid gap-1 py-3">
                            <dt class="text-sm text-muted-foreground">
                                Correo
                            </dt>
                            <dd>
                                <a
                                    v-if="selected.email"
                                    :href="`mailto:${selected.email}`"
                                    class="inline-flex min-h-11 items-center gap-2 text-base break-all text-foreground underline"
                                >
                                    <Mail
                                        class="size-4 shrink-0"
                                        aria-hidden="true"
                                    />
                                    {{ selected.email }}
                                </a>
                                <span v-else>—</span>
                            </dd>
                        </div>
                        <div class="grid gap-1 py-3">
                            <dt class="text-sm text-muted-foreground">
                                Dirección
                            </dt>
                            <dd
                                class="flex items-start gap-2 text-base text-foreground"
                            >
                                <MapPin
                                    class="mt-1 size-4 shrink-0 text-muted-foreground"
                                    aria-hidden="true"
                                />
                                {{ selected.address || '—' }}
                            </dd>
                        </div>
                    </dl>
                    <div
                        class="mt-auto grid gap-2 border-t border-border px-5 py-4 sm:grid-cols-3"
                    >
                        <button
                            type="button"
                            :class="primaryButtonClass"
                            @click="openOrder(selected)"
                        >
                            <Truck class="size-5" aria-hidden="true" />
                            Pedir
                        </button>
                        <button
                            type="button"
                            :class="secondaryButtonClass"
                            @click="startEdit(selected)"
                        >
                            <Pencil class="size-5" aria-hidden="true" />
                            Editar
                        </button>
                        <button
                            type="button"
                            :class="secondaryButtonClass"
                            class="text-destructive"
                            :disabled="deleteForm.processing"
                            @click="remove(selected)"
                        >
                            <Trash2 class="size-5" aria-hidden="true" />
                            Eliminar
                        </button>
                    </div>
                </template>
            </SheetContent>
        </Sheet>

        <!-- Alta y edición -->
        <FormSheet
            v-model:open="sheetOpen"
            wide
            :title="isEditing ? 'Editar proveedor' : 'Nuevo proveedor'"
            description="Elige el producto que te surte: así sabrás a quién pedirle cuando se acabe."
            :submit-label="isEditing ? 'Guardar cambios' : 'Crear proveedor'"
            :processing="form.processing"
            @submit="submit"
        >
            <div class="grid gap-4 sm:grid-cols-2">
                <FormField
                    id="p-company"
                    class="sm:col-span-2"
                    label="Razón social o nombre comercial"
                    :error="form.errors.company_name"
                >
                    <input
                        id="p-company"
                        v-model="form.company_name"
                        type="text"
                        required
                        placeholder="Ej.: Distribuidora Andina S.A.C."
                        :class="controlClass"
                        :aria-invalid="!!form.errors.company_name || undefined"
                    />
                </FormField>
                <FormField
                    id="p-ruc"
                    label="RUC"
                    hint="11 dígitos"
                    :error="form.errors.ruc"
                >
                    <input
                        id="p-ruc"
                        v-model="form.ruc"
                        type="text"
                        inputmode="numeric"
                        maxlength="11"
                        required
                        placeholder="20123456789"
                        :class="[controlClass, 'tabular-nums']"
                        :aria-invalid="!!form.errors.ruc || undefined"
                    />
                </FormField>
                <FormField
                    id="p-category"
                    label="Tipo de proveedor"
                    :error="form.errors.category"
                >
                    <select
                        id="p-category"
                        v-model="form.category"
                        required
                        :class="controlClass"
                        :aria-invalid="!!form.errors.category || undefined"
                    >
                        <option value="" disabled>Elige uno</option>
                        <option
                            v-for="(label, value) in CATEGORIES"
                            :key="value"
                            :value="value"
                        >
                            {{ label }}
                        </option>
                    </select>
                </FormField>
                <FormField
                    id="p-contact"
                    label="Persona de contacto"
                    :error="form.errors.contact_person"
                >
                    <input
                        id="p-contact"
                        v-model="form.contact_person"
                        type="text"
                        required
                        placeholder="Ej.: Luis Huamán"
                        :class="controlClass"
                        :aria-invalid="
                            !!form.errors.contact_person || undefined
                        "
                    />
                </FormField>
                <FormField
                    id="p-phone"
                    label="Celular"
                    hint="9 dígitos"
                    :error="form.errors.phone"
                >
                    <input
                        id="p-phone"
                        v-model="form.phone"
                        type="tel"
                        inputmode="numeric"
                        maxlength="9"
                        required
                        placeholder="987654321"
                        :class="[controlClass, 'tabular-nums']"
                        :aria-invalid="!!form.errors.phone || undefined"
                    />
                </FormField>
                <FormField
                    id="p-email"
                    class="sm:col-span-2"
                    label="Correo"
                    :error="form.errors.email"
                >
                    <input
                        id="p-email"
                        v-model="form.email"
                        type="email"
                        required
                        placeholder="ventas@proveedor.pe"
                        :class="controlClass"
                        :aria-invalid="!!form.errors.email || undefined"
                    />
                </FormField>
                <FormField
                    id="p-address"
                    class="sm:col-span-2"
                    label="Dirección"
                    :error="form.errors.address"
                >
                    <input
                        id="p-address"
                        v-model="form.address"
                        type="text"
                        required
                        placeholder="Ej.: Av. Argentina 1520, Lima"
                        :class="controlClass"
                        :aria-invalid="!!form.errors.address || undefined"
                    />
                </FormField>
                <div class="grid content-start gap-1.5 sm:col-span-2">
                    <span class="text-sm font-semibold text-foreground"
                        >Producto que te surte</span
                    >
                    <ProductPicker
                        v-model="form.id_products"
                        :invalid="!!form.errors.id_products"
                        @pick="autocompleteDescription"
                    />
                    <p
                        v-if="!form.id_products && form.isDirty"
                        class="text-sm text-muted-foreground"
                    >
                        Busca y elige un producto de tu catálogo.
                    </p>
                    <p
                        v-if="form.errors.id_products"
                        role="alert"
                        class="text-sm font-medium text-destructive"
                    >
                        {{ form.errors.id_products }}
                    </p>
                </div>
                <FormField
                    id="p-description"
                    class="sm:col-span-2"
                    label="Descripción del producto"
                    hint="Se llena sola al elegir el producto."
                    :locked="isEditing"
                    :error="form.errors.description_products"
                >
                    <input
                        id="p-description"
                        v-model="form.description_products"
                        type="text"
                        :disabled="isEditing"
                        placeholder="Ej.: Arroz extra 5 kg"
                        :class="controlClass"
                        :aria-invalid="
                            !!form.errors.description_products || undefined
                        "
                    />
                </FormField>
                <FormField
                    id="p-status"
                    label="Estado"
                    :error="form.errors.status"
                >
                    <select
                        id="p-status"
                        v-model="form.status"
                        required
                        :class="controlClass"
                    >
                        <option value="active">Activo</option>
                        <option value="inactive">Inactivo</option>
                    </select>
                </FormField>
            </div>
        </FormSheet>

        <!-- Pedido rápido -->
        <FormSheet
            v-model:open="orderOpen"
            :title="`Pedir a ${orderProvider?.company_name ?? 'proveedor'}`"
            description="Anota cuánto necesitas; luego confírmalo con el proveedor por teléfono."
            submit-label="Anotar pedido"
            @submit="confirmOrder"
        >
            <div class="grid gap-4">
                <div class="rounded-md bg-muted px-4 py-3">
                    <p class="text-sm text-muted-foreground">Producto</p>
                    <p class="text-base font-semibold text-foreground">
                        {{ orderProduct || '—' }}
                    </p>
                </div>
                <FormField id="o-quantity" label="Cantidad (unidades)">
                    <input
                        id="o-quantity"
                        v-model.number="orderQuantity"
                        type="number"
                        min="1"
                        required
                        :class="[controlClass, 'text-right tabular-nums']"
                    />
                </FormField>
                <FormField id="o-notes" label="Notas" optional>
                    <textarea
                        id="o-notes"
                        v-model="orderNotes"
                        rows="3"
                        placeholder="Ej.: entregar el lunes en la mañana"
                        :class="textareaClass"
                    />
                </FormField>
            </div>
        </FormSheet>
    </AppLayout>
</template>
