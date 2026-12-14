<script setup lang="ts">
import { Head, useForm, usePage } from '@inertiajs/vue3';
import {
    Check,
    CircleCheck,
    Clock,
    ExternalLink,
    ImagePlus,
    Info,
    LoaderCircle,
    Search,
    ShoppingCart,
    Trash2,
} from 'lucide-vue-next';
import { computed, onBeforeUnmount, ref } from 'vue';
import {
    edit,
    update,
} from '@/actions/App/Http/Controllers/BrandingController';
import AppLayout from '@/layouts/AppLayout.vue';
import { type BreadcrumbItem } from '@/types';

type Branding = {
    primary_color: string;
    logo_url: string | null;
    cover_url: string | null;
    tagline: string | null;
    whatsapp: string | null;
    opening_hours: string | null;
};

const props = defineProps<{ branding: Branding; storeName: string }>();

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Marca de la tienda', href: edit().url },
];

/**
 * Colores sugeridos: son los primitivos de marca que el dueño puede elegir (docs/03).
 * Cualquiera se ajusta en el servidor para que se lea bien en botones y enlaces.
 */
const palette = [
    { name: 'Rojo ají', hex: '#c62828' },
    { name: 'Naranja', hex: '#d9541e' },
    { name: 'Mostaza', hex: '#b7791f' },
    { name: 'Verde hoja', hex: '#2e7d32' },
    { name: 'Petróleo', hex: '#0f766e' },
    { name: 'Azul', hex: '#1f5fbf' },
    { name: 'Azul noche', hex: '#1e3a8a' },
    { name: 'Morado', hex: '#6d28d9' },
    { name: 'Vino', hex: '#8e244d' },
    { name: 'Grafito', hex: '#374151' },
] as const;

const LOGO_MAX_BYTES = 1024 * 1024;
const COVER_MAX_BYTES = 3 * 1024 * 1024;
const ACCEPTED = ['image/png', 'image/jpeg', 'image/webp'];

const form = useForm({
    name: props.storeName,
    primary_color: props.branding.primary_color,
    tagline: props.branding.tagline ?? '',
    whatsapp: props.branding.whatsapp ?? '',
    opening_hours: props.branding.opening_hours ?? '',
    logo: null as File | null,
    cover: null as File | null,
    remove_logo: false,
    remove_cover: false,
});

const page = usePage();
const flashSuccess = computed(
    () =>
        (page.props.flash as { success?: string | null } | undefined)
            ?.success ?? null,
);

// ── Color: misma regla que App\Branding\Branding (3:1 sobre blanco, texto por contraste) ──
const isHex = (value: string) => /^#[0-9a-fA-F]{6}$/.test(value);
const rgb = (hex: string): [number, number, number] => [
    parseInt(hex.slice(1, 3), 16),
    parseInt(hex.slice(3, 5), 16),
    parseInt(hex.slice(5, 7), 16),
];
const luminance = ([r, g, b]: [number, number, number]) => {
    const channel = (value: number) => {
        const c = value / 255;
        return c <= 0.03928 ? c / 12.92 : ((c + 0.055) / 1.055) ** 2.4;
    };
    return 0.2126 * channel(r) + 0.7152 * channel(g) + 0.0722 * channel(b);
};
const contrast = (a: [number, number, number], b: [number, number, number]) => {
    const [l1, l2] = [luminance(a), luminance(b)];
    return (Math.max(l1, l2) + 0.05) / (Math.min(l1, l2) + 0.05);
};
const WHITE: [number, number, number] = [255, 255, 255];
const INK: [number, number, number] = [24, 28, 38];
const toHex = ([r, g, b]: [number, number, number]) =>
    `#${[r, g, b].map((n) => n.toString(16).padStart(2, '0')).join('')}`;

const previewColors = computed(() => {
    const base = isHex(form.primary_color)
        ? form.primary_color.toLowerCase()
        : props.branding.primary_color;
    let [r, g, b] = rgb(base);
    for (let i = 0; i < 20 && contrast([r, g, b], WHITE) < 3; i++) {
        [r, g, b] = [
            Math.floor(r * 0.9),
            Math.floor(g * 0.9),
            Math.floor(b * 0.9),
        ];
    }
    const brand: [number, number, number] = [r, g, b];
    const foreground =
        contrast(brand, WHITE) >= contrast(brand, INK) ? WHITE : INK;
    return {
        brand: toHex(brand),
        foreground: toHex(foreground),
        adjusted: toHex(brand) !== base,
    };
});
const previewStyle = computed(() => ({
    '--brand': previewColors.value.brand,
    '--brand-foreground': previewColors.value.foreground,
}));
/** Tinta legible sobre cada muestra de la paleta (para la marca de seleccionado). */
const inkOn = (hex: string) =>
    toHex(contrast(rgb(hex), WHITE) >= contrast(rgb(hex), INK) ? WHITE : INK);
const isCustomColor = computed(
    () => !palette.some((c) => c.hex === form.primary_color.toLowerCase()),
);
const hexDraft = ref(form.primary_color);
const onHexInput = (value: string) => {
    const normalized = value.startsWith('#') ? value : `#${value}`;
    hexDraft.value = normalized;
    if (isHex(normalized)) form.primary_color = normalized.toLowerCase();
};
const chooseColor = (hex: string) => {
    form.primary_color = hex;
    hexDraft.value = hex;
};

// ── Imágenes con vista previa ──
const logoPreview = ref<string | null>(null);
const coverPreview = ref<string | null>(null);
const localErrors = ref<{ logo: string; cover: string }>({
    logo: '',
    cover: '',
});

const currentLogo = computed(
    () =>
        logoPreview.value ??
        (form.remove_logo ? null : props.branding.logo_url),
);
const currentCover = computed(
    () =>
        coverPreview.value ??
        (form.remove_cover ? null : props.branding.cover_url),
);

const pickFile = (kind: 'logo' | 'cover', event: Event) => {
    const input = event.target as HTMLInputElement;
    const file = input.files?.[0] ?? null;
    input.value = '';
    if (!file) return;
    const max = kind === 'logo' ? LOGO_MAX_BYTES : COVER_MAX_BYTES;
    if (!ACCEPTED.includes(file.type)) {
        localErrors.value[kind] = 'Usa una imagen PNG, JPG o WebP.';
        return;
    }
    if (file.size > max) {
        localErrors.value[kind] =
            kind === 'logo'
                ? 'El logo pesa más de 1 MB. Usa una versión más liviana.'
                : 'La portada pesa más de 3 MB. Usa una versión más liviana.';
        return;
    }
    localErrors.value[kind] = '';
    const url = URL.createObjectURL(file);
    if (kind === 'logo') {
        if (logoPreview.value) URL.revokeObjectURL(logoPreview.value);
        logoPreview.value = url;
        form.logo = file;
        form.remove_logo = false;
    } else {
        if (coverPreview.value) URL.revokeObjectURL(coverPreview.value);
        coverPreview.value = url;
        form.cover = file;
        form.remove_cover = false;
    }
};

const removeImage = (kind: 'logo' | 'cover') => {
    if (kind === 'logo') {
        if (logoPreview.value) URL.revokeObjectURL(logoPreview.value);
        logoPreview.value = null;
        form.logo = null;
        form.remove_logo = !!props.branding.logo_url;
    } else {
        if (coverPreview.value) URL.revokeObjectURL(coverPreview.value);
        coverPreview.value = null;
        form.cover = null;
        form.remove_cover = !!props.branding.cover_url;
    }
    localErrors.value[kind] = '';
};

const clearPreviews = () => {
    if (logoPreview.value) URL.revokeObjectURL(logoPreview.value);
    if (coverPreview.value) URL.revokeObjectURL(coverPreview.value);
    logoPreview.value = null;
    coverPreview.value = null;
};
onBeforeUnmount(clearPreviews);

const onWhatsappInput = (value: string) => {
    form.whatsapp = value.replace(/\D/g, '').slice(0, 9);
};

const submit = () => {
    form.post(update.url(), {
        forceFormData: true,
        preserveScroll: true,
        onSuccess: () => {
            clearPreviews();
            form.logo = null;
            form.cover = null;
            form.remove_logo = false;
            form.remove_cover = false;
            form.defaults();
        },
    });
};

/** Nombre en la vista previa: lo que se escribe o, si está vacío, el actual. */
const previewName = computed(() => form.name.trim() || props.storeName);

const field =
    'h-11 w-full rounded-md border border-input bg-background px-3 text-base text-foreground placeholder:text-muted-foreground focus-visible:border-ring focus-visible:outline-2 focus-visible:outline-offset-0 aria-invalid:border-destructive';
const label = 'mb-1.5 block font-medium';
const help = 'mt-1.5 text-sm text-muted-foreground';
const errorText =
    'mt-1.5 text-sm text-destructive dark:text-[color-mix(in_oklch,var(--destructive)_55%,white)]';
const ghostButton =
    'inline-flex h-11 items-center gap-2 rounded-md border border-border px-4 text-sm font-semibold hover:bg-secondary';
</script>

<template>
    <AppLayout :breadcrumbs="breadcrumbs">
        <Head title="Marca de la tienda" />

        <div class="mx-auto w-full max-w-6xl px-4 py-6 sm:px-6">
            <header class="mb-6 max-w-2xl">
                <h1 class="plate-title text-3xl sm:text-4xl">
                    Marca de la tienda
                </h1>
                <p class="mt-2 text-muted-foreground">
                    Así te ven tus clientes en la tienda en línea. Los cambios
                    se ven a la derecha antes de guardar.
                </p>
            </header>

            <p
                v-if="flashSuccess && !form.isDirty"
                role="status"
                class="mb-6 flex items-center gap-2 rounded-md border border-success/40 bg-success/10 px-4 py-3 text-sm font-medium"
            >
                <CircleCheck
                    class="size-5 shrink-0 text-success"
                    aria-hidden="true"
                />
                {{ flashSuccess }}
            </p>

            <form
                class="grid gap-8 lg:grid-cols-[minmax(0,1fr)_minmax(0,1.1fr)]"
                novalidate
                @submit.prevent="submit"
            >
                <!-- Vista previa: primero en el celular, fija a la derecha en la PC -->
                <aside
                    class="lg:sticky lg:top-6 lg:order-2 lg:self-start"
                    aria-label="Vista previa de la tienda"
                >
                    <p class="mb-2 text-sm font-medium text-muted-foreground">
                        Vista previa
                    </p>
                    <div
                        class="overflow-hidden rounded-lg border border-border bg-background shadow-[0_12px_32px_-16px_color-mix(in_oklch,var(--foreground)_35%,transparent)]"
                        :style="previewStyle"
                        aria-hidden="true"
                    >
                        <div
                            class="flex items-center gap-2.5 bg-brand px-3 py-2.5 text-brand-foreground transition-colors duration-300"
                        >
                            <span
                                v-if="currentLogo"
                                class="flex h-9 max-w-24 shrink-0 items-center rounded-sm bg-card p-1"
                            >
                                <img
                                    :src="currentLogo"
                                    alt=""
                                    class="h-full w-auto object-contain"
                                />
                            </span>
                            <span
                                class="plate-title truncate text-xl leading-none"
                                >{{ previewName }}</span
                            >
                            <span
                                class="ml-auto flex h-9 min-w-0 flex-1 items-center gap-2 rounded-sm bg-card px-2.5 text-sm text-muted-foreground"
                            >
                                <Search class="size-4 shrink-0" />
                                <span class="truncate"
                                    >¿Qué necesitas hoy?</span
                                >
                            </span>
                            <ShoppingCart class="size-5 shrink-0" />
                        </div>

                        <div class="p-3">
                            <img
                                v-if="currentCover"
                                :src="currentCover"
                                alt=""
                                class="aspect-[3/1] w-full rounded-md object-cover"
                            />
                            <div
                                v-else
                                class="flex min-h-40 flex-col justify-end gap-2 rounded-md bg-brand p-4 text-brand-foreground transition-colors duration-300"
                            >
                                <p
                                    class="plate-title text-[2.75rem] leading-[0.9] break-words"
                                >
                                    {{ previewName }}
                                </p>
                                <p
                                    v-if="form.tagline"
                                    class="text-sm font-medium"
                                >
                                    {{ form.tagline }}
                                </p>
                                <p
                                    v-if="form.opening_hours"
                                    class="flex items-center gap-1.5 text-xs opacity-85"
                                >
                                    <Clock class="size-3.5" />
                                    {{ form.opening_hours }}
                                </p>
                            </div>

                            <div class="mt-3 grid grid-cols-3 gap-2">
                                <div
                                    v-for="n in 3"
                                    :key="n"
                                    class="rounded-md border border-border bg-card p-2"
                                >
                                    <div
                                        class="aspect-square rounded-sm bg-secondary"
                                    />
                                    <div
                                        class="mt-2 h-2 w-4/5 rounded-full bg-muted"
                                    />
                                    <div
                                        class="mt-2 flex h-7 items-center justify-center rounded-sm bg-brand text-xs font-semibold text-brand-foreground"
                                    >
                                        Agregar
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                    <p
                        v-if="previewColors.adjusted"
                        class="mt-2 flex items-start gap-1.5 text-sm text-muted-foreground"
                    >
                        <Info
                            class="mt-0.5 size-4 shrink-0"
                            aria-hidden="true"
                        />
                        Oscurecimos un poco este color para que botones y textos
                        se lean bien.
                    </p>
                </aside>

                <div class="space-y-8 lg:order-1">
                    <div>
                        <label for="store-name" :class="label"
                            >Nombre de la tienda</label
                        >
                        <input
                            id="store-name"
                            v-model="form.name"
                            type="text"
                            required
                            maxlength="100"
                            autocomplete="organization"
                            :class="field"
                            :aria-invalid="!!form.errors.name"
                            aria-describedby="store-name-help store-name-error"
                        />
                        <p id="store-name-help" :class="help">
                            Sale en los tickets, la tienda en línea y los
                            correos. La dirección web no cambia.
                        </p>
                        <p
                            v-if="form.errors.name"
                            id="store-name-error"
                            :class="errorText"
                            role="alert"
                        >
                            {{ form.errors.name }}
                        </p>
                    </div>

                    <fieldset>
                        <legend class="mb-1 text-lg font-semibold">
                            Color de la marca
                        </legend>
                        <p class="mb-3 text-sm text-muted-foreground">
                            Se usa en el encabezado, los botones y la portada.
                        </p>
                        <div
                            class="grid grid-cols-5 gap-2 sm:max-w-sm"
                            role="radiogroup"
                            aria-label="Colores sugeridos"
                        >
                            <button
                                v-for="color in palette"
                                :key="color.hex"
                                type="button"
                                role="radio"
                                :aria-checked="
                                    form.primary_color.toLowerCase() ===
                                    color.hex
                                "
                                :aria-label="color.name"
                                :title="color.name"
                                class="relative flex aspect-square min-h-11 items-center justify-center rounded-md ring-offset-2 ring-offset-background transition-transform hover:scale-105"
                                :class="
                                    form.primary_color.toLowerCase() ===
                                    color.hex
                                        ? 'ring-2 ring-foreground'
                                        : ''
                                "
                                :style="{ backgroundColor: color.hex }"
                                @click="chooseColor(color.hex)"
                            >
                                <Check
                                    v-if="
                                        form.primary_color.toLowerCase() ===
                                        color.hex
                                    "
                                    class="size-5"
                                    :style="{ color: inkOn(color.hex) }"
                                    aria-hidden="true"
                                />
                            </button>
                        </div>

                        <div class="mt-4 flex items-end gap-3">
                            <label
                                class="relative flex size-11 shrink-0 cursor-pointer items-center justify-center overflow-hidden rounded-md border border-input focus-within:outline-2 focus-within:outline-ring"
                                :class="
                                    isCustomColor
                                        ? 'ring-2 ring-foreground ring-offset-2 ring-offset-background'
                                        : ''
                                "
                                :style="{
                                    backgroundColor: previewColors.brand,
                                }"
                            >
                                <span class="sr-only">Elegir otro color</span>
                                <input
                                    type="color"
                                    :value="form.primary_color"
                                    class="absolute inset-0 size-full cursor-pointer opacity-0"
                                    @input="
                                        chooseColor(
                                            ($event.target as HTMLInputElement)
                                                .value,
                                        )
                                    "
                                />
                            </label>
                            <div class="w-36">
                                <label
                                    for="brand-hex"
                                    class="mb-1.5 block text-sm font-medium"
                                    >Otro color</label
                                >
                                <input
                                    id="brand-hex"
                                    :value="hexDraft"
                                    type="text"
                                    maxlength="7"
                                    spellcheck="false"
                                    autocomplete="off"
                                    placeholder="#1f5fbf"
                                    :class="[field, 'font-mono uppercase']"
                                    :aria-invalid="
                                        !isHex(hexDraft) ||
                                        !!form.errors.primary_color
                                    "
                                    @input="
                                        onHexInput(
                                            ($event.target as HTMLInputElement)
                                                .value,
                                        )
                                    "
                                />
                            </div>
                        </div>
                        <p v-if="!isHex(hexDraft)" :class="errorText">
                            Escribe el color como #RRGGBB, por ejemplo #1F5FBF.
                        </p>
                        <p v-if="form.errors.primary_color" :class="errorText">
                            {{ form.errors.primary_color }}
                        </p>
                    </fieldset>

                    <fieldset class="space-y-6">
                        <legend class="mb-1 text-lg font-semibold">
                            Logo y portada
                        </legend>

                        <div>
                            <p :class="label">Logo</p>
                            <div class="flex flex-wrap items-center gap-3">
                                <span
                                    class="flex h-16 w-28 items-center justify-center overflow-hidden rounded-md border border-border bg-card p-2"
                                >
                                    <img
                                        v-if="currentLogo"
                                        :src="currentLogo"
                                        alt="Logo actual"
                                        class="max-h-full max-w-full object-contain"
                                    />
                                    <span
                                        v-else
                                        class="text-xs text-muted-foreground"
                                        >Sin logo</span
                                    >
                                </span>
                                <label
                                    :class="ghostButton"
                                    class="cursor-pointer focus-within:outline-2 focus-within:outline-ring"
                                >
                                    <ImagePlus
                                        class="size-4"
                                        aria-hidden="true"
                                    />
                                    {{
                                        currentLogo
                                            ? 'Cambiar logo'
                                            : 'Subir logo'
                                    }}
                                    <input
                                        type="file"
                                        accept="image/png,image/jpeg,image/webp"
                                        class="sr-only"
                                        aria-describedby="logo-help"
                                        @change="pickFile('logo', $event)"
                                    />
                                </label>
                                <button
                                    v-if="currentLogo"
                                    type="button"
                                    :class="ghostButton"
                                    @click="removeImage('logo')"
                                >
                                    <Trash2 class="size-4" aria-hidden="true" />
                                    Quitar
                                </button>
                            </div>
                            <p id="logo-help" :class="help">
                                PNG, JPG o WebP de hasta 1 MB. Mejor con fondo
                                transparente o blanco.
                            </p>
                            <p
                                v-if="localErrors.logo || form.errors.logo"
                                :class="errorText"
                                role="alert"
                            >
                                {{ localErrors.logo || form.errors.logo }}
                            </p>
                        </div>

                        <div>
                            <p :class="label">Portada</p>
                            <div
                                class="overflow-hidden rounded-md border border-border bg-secondary"
                            >
                                <img
                                    v-if="currentCover"
                                    :src="currentCover"
                                    alt="Portada actual"
                                    class="aspect-[3/1] w-full object-cover"
                                />
                                <p
                                    v-else
                                    class="flex aspect-[3/1] items-center justify-center px-4 text-center text-sm text-muted-foreground"
                                >
                                    Sin portada: la tienda muestra tu nombre y
                                    tu lema sobre tu color.
                                </p>
                            </div>
                            <div class="mt-3 flex flex-wrap gap-3">
                                <label
                                    :class="ghostButton"
                                    class="cursor-pointer focus-within:outline-2 focus-within:outline-ring"
                                >
                                    <ImagePlus
                                        class="size-4"
                                        aria-hidden="true"
                                    />
                                    {{
                                        currentCover
                                            ? 'Cambiar portada'
                                            : 'Subir portada'
                                    }}
                                    <input
                                        type="file"
                                        accept="image/png,image/jpeg,image/webp"
                                        class="sr-only"
                                        aria-describedby="cover-help"
                                        @change="pickFile('cover', $event)"
                                    />
                                </label>
                                <button
                                    v-if="currentCover"
                                    type="button"
                                    :class="ghostButton"
                                    @click="removeImage('cover')"
                                >
                                    <Trash2 class="size-4" aria-hidden="true" />
                                    Quitar
                                </button>
                            </div>
                            <p id="cover-help" :class="help">
                                Horizontal, 1920 × 640 px. PNG, JPG o WebP de
                                hasta 3 MB.
                            </p>
                            <p
                                v-if="localErrors.cover || form.errors.cover"
                                :class="errorText"
                                role="alert"
                            >
                                {{ localErrors.cover || form.errors.cover }}
                            </p>
                        </div>
                    </fieldset>

                    <fieldset class="space-y-5">
                        <legend class="mb-1 text-lg font-semibold">
                            Datos para tus clientes
                        </legend>

                        <div>
                            <label for="tagline" :class="label">Lema</label>
                            <input
                                id="tagline"
                                v-model="form.tagline"
                                type="text"
                                maxlength="120"
                                placeholder="Ej.: Lo de siempre, a la vuelta de tu casa"
                                :class="field"
                                :aria-invalid="!!form.errors.tagline"
                                aria-describedby="tagline-help"
                            />
                            <p
                                id="tagline-help"
                                :class="help"
                                class="flex justify-between gap-2"
                            >
                                <span>Una frase corta bajo tu nombre.</span>
                                <span class="tabular-nums"
                                    >{{ form.tagline.length }}/120</span
                                >
                            </p>
                            <p v-if="form.errors.tagline" :class="errorText">
                                {{ form.errors.tagline }}
                            </p>
                        </div>

                        <div>
                            <label for="opening-hours" :class="label"
                                >Horario de atención</label
                            >
                            <input
                                id="opening-hours"
                                v-model="form.opening_hours"
                                type="text"
                                maxlength="120"
                                placeholder="Ej.: Lun. a dom., 7:00 a. m. a 10:00 p. m."
                                :class="field"
                                :aria-invalid="!!form.errors.opening_hours"
                            />
                            <p
                                v-if="form.errors.opening_hours"
                                :class="errorText"
                            >
                                {{ form.errors.opening_hours }}
                            </p>
                        </div>

                        <div>
                            <label for="whatsapp" :class="label"
                                >WhatsApp
                                <span class="font-normal text-muted-foreground"
                                    >(opcional)</span
                                ></label
                            >
                            <input
                                id="whatsapp"
                                :value="form.whatsapp"
                                type="tel"
                                inputmode="numeric"
                                maxlength="9"
                                placeholder="9 dígitos, empieza con 9"
                                :class="[field, 'tabular-nums sm:max-w-60']"
                                :aria-invalid="!!form.errors.whatsapp"
                                aria-describedby="whatsapp-help"
                                @input="
                                    onWhatsappInput(
                                        ($event.target as HTMLInputElement)
                                            .value,
                                    )
                                "
                            />
                            <p id="whatsapp-help" :class="help">
                                Si lo llenas, la tienda muestra un botón para
                                escribirte.
                            </p>
                            <p v-if="form.errors.whatsapp" :class="errorText">
                                {{ form.errors.whatsapp }}
                            </p>
                        </div>
                    </fieldset>

                    <div
                        class="sticky bottom-0 -mx-4 flex flex-wrap items-center gap-3 border-t border-border bg-background/95 px-4 py-3 sm:static sm:mx-0 sm:border-0 sm:bg-transparent sm:px-0"
                    >
                        <button
                            type="submit"
                            class="inline-flex h-12 items-center gap-2 rounded-md bg-brand px-6 font-semibold text-brand-foreground transition-[filter] hover:brightness-95 disabled:cursor-not-allowed disabled:opacity-50"
                            :disabled="
                                form.processing ||
                                !form.isDirty ||
                                !isHex(hexDraft)
                            "
                        >
                            <LoaderCircle
                                v-if="form.processing"
                                class="size-4 animate-spin"
                                aria-hidden="true"
                            />
                            {{
                                form.processing
                                    ? 'Guardando…'
                                    : 'Guardar cambios'
                            }}
                        </button>
                        <a
                            href="/"
                            target="_blank"
                            rel="noopener"
                            class="inline-flex min-h-11 items-center gap-1.5 text-sm font-semibold underline-offset-4 hover:underline"
                        >
                            Ver mi tienda
                            <ExternalLink class="size-4" aria-hidden="true" />
                        </a>
                        <span
                            v-if="form.isDirty && !form.processing"
                            class="text-sm text-muted-foreground"
                            >Tienes cambios sin guardar.</span
                        >
                    </div>
                </div>
            </form>
        </div>
    </AppLayout>
</template>
