<script setup lang="ts">
import { Head, useForm } from '@inertiajs/vue3';
import {
    FolderOpen,
    Lock,
    Pencil,
    Plus,
    SearchX,
    Trash2,
} from 'lucide-vue-next';
import { computed, ref } from 'vue';
import CategoryController from '@/actions/App/Http/Controllers/CategoryController';
import EmptyBlock from '@/components/catalog/EmptyBlock.vue';
import FieldBlock from '@/components/catalog/FieldBlock.vue';
import {
    afterSheetClose,
    fieldClass,
    touchButton,
} from '@/components/catalog/fields';
import FormSheet from '@/components/catalog/FormSheet.vue';
import SearchField from '@/components/catalog/SearchField.vue';
import RoutePlate from '@/components/hyper/RoutePlate.vue';
import { Button } from '@/components/ui/button';
import { useAlerts } from '@/composables/useAlerts';
import AppLayout from '@/layouts/AppLayout.vue';
import { formatInteger } from '@/lib/format';
import { index as categoriesIndex } from '@/routes/categories';
import { type BreadcrumbItem } from '@/types';

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Categorías', href: categoriesIndex().url },
];

type Category = {
    id: number;
    name: string;
    description: string;
    products_count: number;
};

// Categorías del catálogo del minimarket, compartidas por todas las sucursales (ADR-010).
type props = {
    categories: Category[];
    // Editar o borrar afecta a todas las sucursales: solo la administración general.
    canManage: boolean;
};

const props = defineProps<props>();
const alerts = useAlerts();

// Lista corta y completa en las props: se filtra aquí mismo.
const search = ref('');
const categories = computed(() => {
    const term = search.value.trim().toLocaleLowerCase('es');

    return term === ''
        ? props.categories
        : props.categories.filter((c) =>
              `${c.name} ${c.description}`
                  .toLocaleLowerCase('es')
                  .includes(term),
          );
});
const totalProducts = computed(() =>
    props.categories.reduce((sum, c) => sum + Number(c.products_count ?? 0), 0),
);

const sheetOpen = ref(false);
const editingId = ref<number | null>(null);

const form = useForm({
    name: '',
    description: '',
});

const deleteForm = useForm({});
const isEditing = computed(() => editingId.value !== null);

const resetForm = (): void => {
    editingId.value = null;
    form.reset();
    form.clearErrors();
};

const openCreate = (): void => {
    resetForm();
    sheetOpen.value = true;
};

const startEdit = (categories: Category): void => {
    editingId.value = categories.id;
    form.clearErrors();
    form.name = categories.name;
    form.description = categories.description;
    sheetOpen.value = true;
};

const submit = (): void => {
    const wasEditing = isEditing.value;
    const options = {
        preserveScroll: true,
        onSuccess: () => {
            sheetOpen.value = false;
            resetForm();
            alerts.toast(
                wasEditing ? 'Categoría actualizada' : 'Categoría creada',
            );
        },
    };
    if (isEditing.value && editingId.value !== null) {
        form.put(CategoryController.update.url(editingId.value), options);
        return;
    }
    form.post(CategoryController.store.url(), options);
};

const remove = async (categories: Category): Promise<void> => {
    if (Number(categories.products_count) > 0) {
        await alerts.notice(
            `«${categories.name}» tiene productos`,
            'Muévelos a otra categoría o desactívalos antes de eliminarla.',
        );
        return;
    }
    const confirmed = await alerts.confirm(
        `¿Eliminar «${categories.name}»?`,
        'Desaparece del catálogo de todas las sucursales.',
        { danger: true, confirmText: 'Sí, eliminar' },
    );
    if (!confirmed) {
        return;
    }

    deleteForm.delete(CategoryController.destroy.url(categories.id), {
        preserveScroll: true,
        onSuccess: () => alerts.toast('Categoría eliminada'),
        onError: (errs) =>
            alerts.error(
                'No se pudo eliminar',
                (errs as Record<string, string>).delete ??
                    'Inténtalo de nuevo en un momento.',
            ),
    });
};

const removeEditing = async (): Promise<void> => {
    const current = props.categories.find((c) => c.id === editingId.value);
    if (!current) {
        return;
    }
    sheetOpen.value = false;
    await afterSheetClose();
    await remove(current);
};
</script>

<template>
    <Head title="Categorías" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <div class="space-y-5">
            <RoutePlate
                as="h1"
                title="Categorías"
                :subtitle="`${formatInteger(props.categories.length)} categorías con ${formatInteger(totalProducts)} productos. Las comparten todas tus sucursales.`"
            >
                <Button
                    v-if="props.canManage"
                    type="button"
                    :class="touchButton"
                    @click="openCreate"
                >
                    <Plus aria-hidden="true" class="size-5" />
                    Nueva categoría
                </Button>
            </RoutePlate>

            <p
                v-if="!props.canManage"
                class="flex items-start gap-2 rounded-md bg-muted px-4 py-3 text-sm text-foreground"
            >
                <Lock
                    aria-hidden="true"
                    class="mt-0.5 size-4 shrink-0 text-muted-foreground"
                />
                Solo la administración general crea, cambia o elimina
                categorías, porque se usan en todas las sucursales.
            </p>

            <div v-if="props.categories.length > 0" class="max-w-xl">
                <SearchField v-model="search" label="Buscar categoría" />
            </div>

            <section
                aria-label="Lista de categorías"
                class="overflow-hidden rounded-lg border bg-card"
            >
                <EmptyBlock
                    v-if="props.categories.length === 0"
                    :icon="FolderOpen"
                    title="Aún no hay categorías"
                    text="Las categorías ordenan tu catálogo: Abarrotes, Bebidas, Lácteos…"
                >
                    <Button
                        v-if="props.canManage"
                        type="button"
                        :class="touchButton"
                        @click="openCreate"
                    >
                        <Plus aria-hidden="true" /> Crear la primera
                    </Button>
                </EmptyBlock>
                <EmptyBlock
                    v-else-if="categories.length === 0"
                    :icon="SearchX"
                    title="Nada coincide"
                    text="Prueba con otra palabra."
                />

                <template v-else>
                    <table class="hidden w-full text-sm md:table">
                        <thead
                            class="border-b bg-muted/60 text-left text-xs font-semibold text-muted-foreground"
                        >
                            <tr>
                                <th scope="col" class="px-4 py-3">Nombre</th>
                                <th scope="col" class="px-4 py-3">
                                    Descripción
                                </th>
                                <th scope="col" class="px-4 py-3 text-right">
                                    Productos
                                </th>
                                <th
                                    v-if="props.canManage"
                                    scope="col"
                                    class="px-4 py-3"
                                >
                                    <span class="sr-only">Acciones</span>
                                </th>
                            </tr>
                        </thead>
                        <tbody class="divide-y">
                            <tr
                                v-for="category in categories"
                                :key="category.id"
                                class="transition-colors hover:bg-accent/50"
                            >
                                <td
                                    class="px-4 py-3 font-semibold text-foreground"
                                >
                                    {{ category.name }}
                                </td>
                                <td
                                    class="max-w-xl px-4 py-3 text-muted-foreground"
                                >
                                    <p class="line-clamp-2">
                                        {{ category.description }}
                                    </p>
                                </td>
                                <td
                                    class="px-4 py-3 text-right font-semibold tabular-nums"
                                >
                                    {{ formatInteger(category.products_count) }}
                                </td>
                                <td v-if="props.canManage" class="px-4 py-2">
                                    <div class="flex justify-end gap-1">
                                        <Button
                                            type="button"
                                            variant="outline"
                                            class="h-11"
                                            :disabled="deleteForm.processing"
                                            @click="startEdit(category)"
                                        >
                                            <Pencil aria-hidden="true" />
                                            Editar
                                        </Button>
                                        <Button
                                            type="button"
                                            variant="ghost"
                                            class="size-11 text-destructive hover:bg-destructive/10 hover:text-destructive"
                                            :aria-label="`Eliminar ${category.name}`"
                                            :title="`Eliminar ${category.name}`"
                                            :disabled="deleteForm.processing"
                                            @click="remove(category)"
                                        >
                                            <Trash2 aria-hidden="true" />
                                        </Button>
                                    </div>
                                </td>
                            </tr>
                        </tbody>
                    </table>

                    <ul class="divide-y md:hidden">
                        <li
                            v-for="category in categories"
                            :key="category.id"
                            class="flex items-center gap-3 px-4 py-3"
                        >
                            <div class="min-w-0 flex-1">
                                <p class="font-semibold text-foreground">
                                    {{ category.name }}
                                </p>
                                <p
                                    class="line-clamp-1 text-sm text-muted-foreground"
                                >
                                    {{ category.description }}
                                </p>
                                <p class="mt-0.5 text-sm tabular-nums">
                                    {{ formatInteger(category.products_count) }}
                                    productos
                                </p>
                            </div>
                            <Button
                                v-if="props.canManage"
                                type="button"
                                variant="outline"
                                class="h-11"
                                @click="startEdit(category)"
                            >
                                <Pencil aria-hidden="true" /> Editar
                            </Button>
                        </li>
                    </ul>
                </template>
            </section>
        </div>

        <FormSheet
            v-model:open="sheetOpen"
            :title="isEditing ? 'Editar categoría' : 'Nueva categoría'"
            description="El cambio se ve en todas las sucursales y en la tienda online."
        >
            <form
                id="category-form"
                class="grid gap-5"
                novalidate
                @submit.prevent="submit"
            >
                <FieldBlock label="Nombre" for="name" :error="form.errors.name">
                    <input
                        id="name"
                        v-model="form.name"
                        type="text"
                        required
                        maxlength="255"
                        placeholder="Ej.: Lácteos"
                        :aria-invalid="!!form.errors.name || undefined"
                        :class="fieldClass"
                    />
                </FieldBlock>
                <FieldBlock
                    label="Descripción"
                    for="description"
                    hint="Una línea que diga qué entra aquí."
                    :error="form.errors.description"
                >
                    <textarea
                        id="description"
                        v-model="form.description"
                        rows="3"
                        required
                        maxlength="500"
                        placeholder="Ej.: Leche, queso, yogurt y mantequilla."
                        aria-describedby="description-hint"
                        :aria-invalid="!!form.errors.description || undefined"
                        :class="[fieldClass, 'h-auto py-2.5']"
                    />
                </FieldBlock>
            </form>

            <template #footer>
                <Button
                    v-if="isEditing"
                    type="button"
                    variant="ghost"
                    class="mr-auto h-11 text-destructive hover:bg-destructive/10 hover:text-destructive"
                    :disabled="deleteForm.processing || form.processing"
                    @click="removeEditing"
                >
                    <Trash2 aria-hidden="true" /> Eliminar
                </Button>
                <Button
                    type="button"
                    variant="outline"
                    :class="touchButton"
                    @click="sheetOpen = false"
                >
                    Cancelar
                </Button>
                <Button
                    type="submit"
                    form="category-form"
                    :class="touchButton"
                    :disabled="form.processing || deleteForm.processing"
                >
                    <span
                        v-if="form.processing"
                        aria-hidden="true"
                        class="size-4 animate-spin rounded-full border-2 border-current border-t-transparent"
                    />
                    {{ isEditing ? 'Guardar cambios' : 'Crear categoría' }}
                </Button>
            </template>
        </FormSheet>
    </AppLayout>
</template>
