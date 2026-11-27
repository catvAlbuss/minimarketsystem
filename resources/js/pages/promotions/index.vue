<script setup lang="ts">
import { Head, router, useForm } from '@inertiajs/vue3';
import { Pencil, Plus, SearchX, Tags, Trash2, X } from 'lucide-vue-next';
import { computed, onMounted, ref } from 'vue';
import PromotionController from '@/actions/App/Http/Controllers/PromotionController';
import EmptyBlock from '@/components/catalog/EmptyBlock.vue';
import FieldBlock from '@/components/catalog/FieldBlock.vue';
import {
    afterSheetClose,
    fieldClass,
    labelClass,
    touchButton,
} from '@/components/catalog/fields';
import FormSheet from '@/components/catalog/FormSheet.vue';
import ImageField from '@/components/catalog/ImageField.vue';
import ImageThumb from '@/components/catalog/ImageThumb.vue';
import SearchField from '@/components/catalog/SearchField.vue';
import StateBadge from '@/components/catalog/StateBadge.vue';
import { useCan } from '@/components/catalog/useCan';
import BranchChip from '@/components/hyper/BranchChip.vue';
import RoutePlate from '@/components/hyper/RoutePlate.vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { useAlerts } from '@/composables/useAlerts';
import {
    type LookupProduct,
    useProductLookup,
} from '@/composables/useProductLookup';
import AppLayout from '@/layouts/AppLayout.vue';
import { formatMoney } from '@/lib/format';
import { routeInk } from '@/lib/routeColors';
import { index as promotionsIndex } from '@/routes/promotions';
import { type BreadcrumbItem } from '@/types';

type Promotion = {
    id: number;
    branch_id: number | null;
    id_products: number;
    name_promotion: string;
    price: number | string;
    state: string;
    image: string | null;
    product?: { id: number; name: string } | null;
    branch?: { id: number; name: string } | null;
};

type AddProducts = {
    id: number;
    name: string;
    unit_price: number;
    promotion_discount: number;
    price_discount: number;
};

type Props = {
    promotions: Promotion[];
    // Sucursales en las que el usuario puede crear promociones (cada promoción es de una).
    branches: { id: number; name: string }[];
};

const props = defineProps<Props>();
const can = useCan();
const alerts = useAlerts();

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Promociones', href: promotionsIndex().url },
];

const branchIds = computed(() => props.branches.map((b) => b.id));
const inkOf = (branchId: number | null) =>
    branchId ? routeInk(branchId, branchIds.value) : 'var(--brand)';

// Cada fila del servidor es un producto de una promoción: se agrupan por nombre y sucursal.
type Combo = {
    key: string;
    first: Promotion;
    rows: Promotion[];
};
const combos = computed<Combo[]>(() => {
    const groups = new Map<string, Combo>();
    for (const row of props.promotions) {
        const key = `${row.branch_id ?? 0}|${row.name_promotion}`;
        const group = groups.get(key);
        if (group) {
            group.rows.push(row);
        } else {
            groups.set(key, { key, first: row, rows: [row] });
        }
    }

    return [...groups.values()];
});
const activeCount = computed(
    () => combos.value.filter((c) => c.first.state === 'active').length,
);

const listSearch = ref('');
const visibleCombos = computed(() => {
    const term = listSearch.value.trim().toLocaleLowerCase('es');

    return term === ''
        ? combos.value
        : combos.value.filter((c) =>
              [c.first.name_promotion, ...c.rows.map((r) => r.product?.name)]
                  .join(' ')
                  .toLocaleLowerCase('es')
                  .includes(term),
          );
});

// ── Armado del combo ──────────────────────────────────────────────────────
const AddProduct = ref<AddProducts[]>([]);

const form = useForm({
    name_promotion: '',
    state: 'active',
});

const sheetOpen = ref(false);
const imageFile = ref<File | null>(null);
const branchId = ref<number | null>(props.branches[0]?.id ?? null);
const currentImage = ref<string | null>(null);
const sending = ref(false);

// Productos desde el servidor (búsqueda con tope): antes llegaba el catálogo completo en las props.
const productLookup = useProductLookup();
const productSearch = productLookup.query;
const product = productLookup.results;
const searching = productLookup.loading;
onMounted(productLookup.search);

const editingId = ref<number | null>(null);
const isEditing = computed(() => editingId.value !== null);
const errors = computed(
    () => form.errors as Record<string, string | undefined>,
);

const total = computed(() =>
    AddProduct.value.reduce(
        (suma, item) => suma + (item.unit_price - item.price_discount),
        0,
    ),
);
const listPrice = computed(() =>
    AddProduct.value.reduce((suma, item) => suma + item.unit_price, 0),
);

const addProduct = (product: LookupProduct) => {
    const unitPrice = Number(product.unit_price);
    const calculateDiscount =
        unitPrice * (Number(product.promotion_discount) / 100);

    AddProduct.value.push({
        id: product.id,
        name: product.name,
        unit_price: unitPrice,
        promotion_discount: Number(product.promotion_discount),
        price_discount: Number(calculateDiscount.toFixed(2)),
    });
    form.clearErrors('item' as never);
};

const removeProduct = (index: number) => {
    AddProduct.value.splice(index, 1);
};

const selectedIds = computed(
    () => new Set(AddProduct.value.map((item) => item.id)),
);

const resetData = () => {
    editingId.value = null;
    branchId.value = props.branches[0]?.id ?? null;
    form.reset();
    form.clearErrors();
    AddProduct.value = [];
    imageFile.value = null;
    currentImage.value = null;
    productSearch.value = '';
};

const openCreate = () => {
    resetData();
    sheetOpen.value = true;
};

const crearPromotion = () => {
    form.clearErrors();
    if (AddProduct.value.length === 0) {
        form.setError('item' as never, 'Agrega al menos un producto al combo.');
        return;
    }
    if (!form.name_promotion.trim()) {
        form.setError('name_promotion', 'Escribe un nombre para la promoción.');
        return;
    }

    const formData = new FormData();
    formData.append('name_promotion', form.name_promotion);
    formData.append('price', String(total.value));
    formData.append('state', form.state);
    if (branchId.value) {
        formData.append('branch_id', String(branchId.value));
    }
    if (imageFile.value) {
        formData.append('image', imageFile.value);
    }
    AddProduct.value.forEach((item, index) => {
        formData.append(`item[${index}][id]`, String(item.id));
    });

    const wasEditing = isEditing.value;
    const options = {
        preserveScroll: true,
        forceFormData: true,
        onStart: () => (sending.value = true),
        onFinish: () => (sending.value = false),
        onSuccess: () => {
            sheetOpen.value = false;
            resetData();
            alerts.toast(
                wasEditing ? 'Promoción actualizada' : 'Promoción creada',
            );
        },
        onError: (errs: Record<string, string>) => form.setError(errs),
    };

    if (isEditing.value && editingId.value !== null) {
        formData.append('_method', 'PUT');
        router.post(
            PromotionController.update.url(editingId.value),
            formData,
            options,
        );
    } else {
        router.post(PromotionController.store.url(), formData, options);
    }
};

const startEdit = async (prom: Promotion): Promise<void> => {
    resetData();
    editingId.value = prom.id;
    branchId.value = prom.branch_id;
    form.name_promotion = prom.name_promotion;
    form.state = prom.state;
    currentImage.value = prom.image ?? null;
    sheetOpen.value = true;

    const productInCombo = props.promotions.filter(
        (p) =>
            p.name_promotion === prom.name_promotion &&
            p.branch_id === prom.branch_id,
    );

    const comboProducts = await productLookup.findByIds(
        productInCombo.map((item) => item.id_products),
    );
    productInCombo.forEach((item) => {
        const prodData = comboProducts.find((p) => p.id === item.id_products);
        if (prodData) {
            addProduct(prodData);
        }
    });
};

const remove = async (prom: Promotion): Promise<void> => {
    const confirmed = await alerts.confirm(
        `¿Eliminar «${prom.name_promotion}»?`,
        'Se quita la promoción con todos sus productos. Los productos siguen en el catálogo.',
        { danger: true, confirmText: 'Sí, eliminar' },
    );
    if (!confirmed) {
        return;
    }

    router.delete(PromotionController.destroy.url(prom.id), {
        preserveScroll: true,
        onSuccess: () => {
            if (editingId.value === prom.id) {
                resetData();
            }
            alerts.toast('Promoción eliminada');
        },
        onError: (errs) =>
            alerts.error(
                'No se pudo eliminar',
                (errs as Record<string, string>).delete ??
                    'Inténtalo de nuevo en un momento.',
            ),
    });
};

const removeEditing = async (): Promise<void> => {
    const current = props.promotions.find((p) => p.id === editingId.value);
    if (!current) {
        return;
    }
    sheetOpen.value = false;
    await afterSheetClose();
    await remove(current);
};
</script>

<template>
    <Head title="Promociones" />
    <AppLayout :breadcrumbs="breadcrumbs">
        <div class="space-y-5">
            <RoutePlate
                as="h1"
                title="Promociones"
                :subtitle="
                    combos.length === 0
                        ? 'Junta productos en un combo con un precio especial.'
                        : `${activeCount} activas de ${combos.length}.`
                "
            >
                <Button
                    v-if="can('create promotions')"
                    type="button"
                    :class="touchButton"
                    @click="openCreate"
                >
                    <Plus aria-hidden="true" class="size-5" />
                    Nueva promoción
                </Button>
            </RoutePlate>

            <div v-if="combos.length > 0" class="max-w-xl">
                <SearchField
                    v-model="listSearch"
                    label="Buscar promoción o producto"
                />
            </div>

            <section
                aria-label="Lista de promociones"
                class="overflow-hidden rounded-lg border bg-card"
            >
                <EmptyBlock
                    v-if="combos.length === 0"
                    :icon="Tags"
                    title="Aún no hay promociones"
                    text="Arma un combo (por ejemplo, gaseosa + galleta) y véndelo a un precio especial."
                >
                    <Button
                        v-if="can('create promotions')"
                        type="button"
                        :class="touchButton"
                        @click="openCreate"
                    >
                        <Plus aria-hidden="true" /> Crear la primera
                    </Button>
                </EmptyBlock>
                <EmptyBlock
                    v-else-if="visibleCombos.length === 0"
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
                                <th scope="col" class="px-4 py-3">Promoción</th>
                                <th scope="col" class="px-4 py-3">Productos</th>
                                <th
                                    v-if="props.branches.length > 1"
                                    scope="col"
                                    class="px-4 py-3"
                                >
                                    Sucursal
                                </th>
                                <th scope="col" class="px-4 py-3 text-right">
                                    Precio
                                </th>
                                <th scope="col" class="px-4 py-3">Estado</th>
                                <th scope="col" class="px-4 py-3">
                                    <span class="sr-only">Acciones</span>
                                </th>
                            </tr>
                        </thead>
                        <tbody class="divide-y">
                            <tr
                                v-for="combo in visibleCombos"
                                :key="combo.key"
                                class="transition-colors hover:bg-accent/50"
                            >
                                <td class="px-4 py-2.5">
                                    <div class="flex items-center gap-3">
                                        <ImageThumb
                                            :src="combo.first.image"
                                            :alt="combo.first.name_promotion"
                                            size="sm"
                                        />
                                        <span
                                            class="font-semibold text-foreground"
                                        >
                                            {{ combo.first.name_promotion }}
                                        </span>
                                    </div>
                                </td>
                                <td
                                    class="max-w-md px-4 py-2.5 text-muted-foreground"
                                >
                                    <p class="line-clamp-2">
                                        {{
                                            combo.rows
                                                .map(
                                                    (r) =>
                                                        r.product?.name ??
                                                        `Producto ${r.id_products}`,
                                                )
                                                .join(' + ')
                                        }}
                                    </p>
                                </td>
                                <td
                                    v-if="props.branches.length > 1"
                                    class="px-4 py-2.5"
                                >
                                    <BranchChip
                                        v-if="combo.first.branch"
                                        :name="combo.first.branch.name"
                                        :ink="inkOf(combo.first.branch_id)"
                                    />
                                </td>
                                <td
                                    class="px-4 py-2.5 text-right font-semibold whitespace-nowrap tabular-nums"
                                >
                                    {{ formatMoney(combo.first.price) }}
                                </td>
                                <td class="px-4 py-2.5">
                                    <StateBadge
                                        :tone="
                                            combo.first.state === 'active'
                                                ? 'ok'
                                                : 'muted'
                                        "
                                        :label="
                                            combo.first.state === 'active'
                                                ? 'Activa'
                                                : 'Pausada'
                                        "
                                    />
                                </td>
                                <td class="px-4 py-2">
                                    <div class="flex justify-end gap-1">
                                        <Button
                                            v-if="can('edit promotions')"
                                            type="button"
                                            variant="outline"
                                            class="h-11"
                                            @click="startEdit(combo.first)"
                                        >
                                            <Pencil aria-hidden="true" />
                                            Editar
                                        </Button>
                                        <Button
                                            v-if="can('delete promotions')"
                                            type="button"
                                            variant="ghost"
                                            class="size-11 text-destructive hover:bg-destructive/10 hover:text-destructive"
                                            :aria-label="`Eliminar ${combo.first.name_promotion}`"
                                            :title="`Eliminar ${combo.first.name_promotion}`"
                                            @click="remove(combo.first)"
                                        >
                                            <Trash2 aria-hidden="true" />
                                        </Button>
                                    </div>
                                </td>
                            </tr>
                        </tbody>
                    </table>

                    <ul class="divide-y md:hidden">
                        <li v-for="combo in visibleCombos" :key="combo.key">
                            <component
                                :is="can('edit promotions') ? 'button' : 'div'"
                                :type="
                                    can('edit promotions')
                                        ? 'button'
                                        : undefined
                                "
                                class="flex w-full items-center gap-3 px-4 py-3 text-left"
                                :class="
                                    can('edit promotions')
                                        ? 'active:bg-accent'
                                        : ''
                                "
                                @click="
                                    can('edit promotions') &&
                                    startEdit(combo.first)
                                "
                            >
                                <ImageThumb
                                    :src="combo.first.image"
                                    :alt="combo.first.name_promotion"
                                />
                                <span class="min-w-0 flex-1">
                                    <span
                                        class="block truncate font-semibold"
                                        >{{ combo.first.name_promotion }}</span
                                    >
                                    <span
                                        class="block truncate text-sm text-muted-foreground"
                                        >{{ combo.rows.length }} productos</span
                                    >
                                    <StateBadge
                                        v-if="combo.first.state !== 'active'"
                                        class="mt-1"
                                        label="Pausada"
                                    />
                                </span>
                                <span
                                    class="shrink-0 text-base font-bold tabular-nums"
                                    >{{ formatMoney(combo.first.price) }}</span
                                >
                            </component>
                        </li>
                    </ul>
                </template>
            </section>
        </div>

        <FormSheet
            v-model:open="sheetOpen"
            wide
            :title="isEditing ? 'Editar promoción' : 'Nueva promoción'"
            description="Busca los productos, agrégalos al combo y ponle nombre."
        >
            <form
                id="promotion-form"
                class="space-y-7"
                novalidate
                @submit.prevent="crearPromotion"
            >
                <!-- 1. Productos -->
                <fieldset class="space-y-3">
                    <legend class="plate-title mb-1 text-lg">
                        Productos del combo
                    </legend>
                    <SearchField
                        v-model="productSearch"
                        label="Buscar producto por nombre o código"
                        :loading="searching"
                    />
                    <ul
                        class="max-h-64 divide-y overflow-y-auto rounded-md border"
                        aria-label="Resultados de la búsqueda"
                        :aria-busy="searching"
                    >
                        <template v-if="searching && product.length === 0">
                            <li
                                v-for="n in 3"
                                :key="`s${n}`"
                                aria-hidden="true"
                                class="flex items-center justify-between gap-3 px-3 py-3"
                            >
                                <span
                                    class="h-4 w-1/2 animate-pulse rounded bg-muted"
                                />
                                <span
                                    class="h-8 w-20 animate-pulse rounded bg-muted"
                                />
                            </li>
                        </template>
                        <li
                            v-else-if="product.length === 0"
                            class="px-3 py-4 text-sm text-muted-foreground"
                        >
                            {{
                                productSearch
                                    ? 'Ningún producto coincide. Prueba con otra palabra.'
                                    : 'No hay productos en esta sucursal.'
                            }}
                        </li>
                        <li
                            v-for="prod in product"
                            :key="prod.id"
                            class="flex items-center gap-3 px-3 py-2"
                        >
                            <span class="min-w-0 flex-1">
                                <span
                                    class="block truncate text-sm font-medium"
                                    >{{ prod.name }}</span
                                >
                                <span
                                    class="block text-xs text-muted-foreground tabular-nums"
                                    >{{ prod.code }} ·
                                    {{ formatMoney(prod.unit_price) }}
                                    <template
                                        v-if="
                                            Number(prod.promotion_discount) > 0
                                        "
                                    >
                                        · −{{
                                            prod.promotion_discount
                                        }}
                                        %</template
                                    ></span
                                >
                            </span>
                            <Button
                                type="button"
                                :variant="
                                    selectedIds.has(prod.id)
                                        ? 'secondary'
                                        : 'outline'
                                "
                                class="h-11 shrink-0"
                                :disabled="selectedIds.has(prod.id)"
                                @click="addProduct(prod)"
                            >
                                <template v-if="selectedIds.has(prod.id)"
                                    >En el combo</template
                                >
                                <template v-else>
                                    <Plus aria-hidden="true" /> Agregar
                                </template>
                            </Button>
                        </li>
                    </ul>

                    <div class="rounded-md border">
                        <p
                            class="border-b bg-muted/60 px-3 py-2 text-xs font-semibold text-muted-foreground"
                        >
                            En el combo ({{ AddProduct.length }})
                        </p>
                        <p
                            v-if="AddProduct.length === 0"
                            class="px-3 py-4 text-sm text-muted-foreground"
                        >
                            Todavía no agregas productos.
                        </p>
                        <ul v-else class="divide-y">
                            <li
                                v-for="(item, index) in AddProduct"
                                :key="item.id"
                                class="flex items-center gap-3 px-3 py-1.5"
                            >
                                <span
                                    class="min-w-0 flex-1 truncate text-sm font-medium"
                                    >{{ item.name }}</span
                                >
                                <span class="text-right text-sm tabular-nums">
                                    {{
                                        formatMoney(
                                            item.unit_price -
                                                item.price_discount,
                                        )
                                    }}
                                    <span
                                        v-if="item.promotion_discount > 0"
                                        class="block text-xs text-muted-foreground"
                                        ><s>{{
                                            formatMoney(item.unit_price)
                                        }}</s></span
                                    >
                                </span>
                                <Button
                                    type="button"
                                    variant="ghost"
                                    class="size-11 shrink-0 text-destructive hover:bg-destructive/10 hover:text-destructive"
                                    :aria-label="`Quitar ${item.name} del combo`"
                                    @click="removeProduct(index)"
                                >
                                    <X aria-hidden="true" />
                                </Button>
                            </li>
                        </ul>
                        <div
                            class="flex items-end justify-between gap-3 border-t px-3 py-3"
                        >
                            <span class="text-sm text-muted-foreground">
                                Precio del combo
                                <span
                                    v-if="listPrice > total"
                                    class="block text-xs"
                                    >Suelto: {{ formatMoney(listPrice) }}</span
                                >
                            </span>
                            <span class="figure-poster text-3xl">{{
                                formatMoney(total)
                            }}</span>
                        </div>
                    </div>
                    <InputError :message="errors.item ?? errors.price" />
                </fieldset>

                <!-- 2. Datos -->
                <fieldset class="grid gap-4 sm:grid-cols-2">
                    <legend class="plate-title mb-3 text-lg">Datos</legend>
                    <FieldBlock
                        label="Nombre de la promoción"
                        for="name_promotion"
                        :error="form.errors.name_promotion"
                        class="sm:col-span-2"
                    >
                        <input
                            id="name_promotion"
                            v-model="form.name_promotion"
                            type="text"
                            maxlength="255"
                            placeholder="Ej.: Combo lonchera"
                            :aria-invalid="
                                !!form.errors.name_promotion || undefined
                            "
                            :class="fieldClass"
                        />
                    </FieldBlock>
                    <FieldBlock
                        v-if="props.branches.length > 1"
                        label="Sucursal"
                        for="promotion_branch"
                        :hint="
                            isEditing
                                ? 'La sucursal no se cambia al editar.'
                                : ''
                        "
                        :error="errors.branch_id"
                    >
                        <select
                            id="promotion_branch"
                            v-model="branchId"
                            :disabled="isEditing"
                            :class="fieldClass"
                        >
                            <option
                                v-for="branch in props.branches"
                                :key="branch.id"
                                :value="branch.id"
                            >
                                {{ branch.name }}
                            </option>
                        </select>
                    </FieldBlock>
                    <div class="grid content-start gap-1.5">
                        <span id="promo-state-label" :class="labelClass"
                            >Estado</span
                        >
                        <div
                            role="radiogroup"
                            aria-labelledby="promo-state-label"
                            class="grid grid-cols-2 gap-1 rounded-md bg-muted p-1"
                        >
                            <label
                                v-for="option in [
                                    { value: 'active', label: 'Activa' },
                                    { value: 'inactive', label: 'Pausada' },
                                ]"
                                :key="option.value"
                                class="flex h-11 cursor-pointer items-center justify-center rounded text-sm font-semibold transition-colors has-[:checked]:bg-card has-[:checked]:shadow-sm has-[:focus-visible]:outline-2 has-[:focus-visible]:outline-ring"
                            >
                                <input
                                    v-model="form.state"
                                    type="radio"
                                    name="promo-state"
                                    :value="option.value"
                                    class="sr-only"
                                />
                                {{ option.label }}
                            </label>
                        </div>
                        <InputError :message="form.errors.state" />
                    </div>
                    <FieldBlock
                        label="Imagen del combo"
                        for="promo_image"
                        optional
                        :error="errors.image"
                        class="sm:col-span-2"
                    >
                        <ImageField
                            id="promo_image"
                            v-model="imageFile"
                            :current="currentImage"
                            :editing="isEditing"
                        />
                    </FieldBlock>
                </fieldset>
            </form>

            <template #footer>
                <Button
                    v-if="isEditing && can('delete promotions')"
                    type="button"
                    variant="ghost"
                    class="mr-auto h-11 text-destructive hover:bg-destructive/10 hover:text-destructive"
                    :disabled="sending"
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
                    form="promotion-form"
                    :class="touchButton"
                    :disabled="sending"
                >
                    <span
                        v-if="sending"
                        aria-hidden="true"
                        class="size-4 animate-spin rounded-full border-2 border-current border-t-transparent"
                    />
                    {{ isEditing ? 'Guardar cambios' : 'Crear promoción' }}
                </Button>
            </template>
        </FormSheet>
    </AppLayout>
</template>
