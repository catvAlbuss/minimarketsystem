<script setup lang="ts">
import { ImagePlus } from 'lucide-vue-next';
import { onBeforeUnmount, ref } from 'vue';

/**
 * Selector de imagen con vista previa. v-model: el archivo nuevo; `current` es la imagen ya guardada
 * (al editar), que se conserva si no se elige otra.
 */
const model = defineModel<File | null>({ required: true });
const props = withDefaults(
    defineProps<{ id: string; current?: string | null; editing?: boolean }>(),
    { current: null, editing: false },
);

const localUrl = ref<string | null>(null);

const onChange = (event: Event) => {
    const file = (event.target as HTMLInputElement).files?.[0] ?? null;
    if (localUrl.value) {
        URL.revokeObjectURL(localUrl.value);
    }
    localUrl.value = file ? URL.createObjectURL(file) : null;
    model.value = file;
};

onBeforeUnmount(() => {
    if (localUrl.value) {
        URL.revokeObjectURL(localUrl.value);
    }
});

defineExpose({
    clear: () => {
        localUrl.value = null;
        model.value = null;
    },
});
</script>

<template>
    <div class="flex items-center gap-4">
        <span
            class="grid size-20 shrink-0 place-items-center overflow-hidden rounded-md border border-dashed border-input bg-muted"
        >
            <img
                v-if="localUrl || props.current"
                :src="localUrl ?? props.current ?? undefined"
                alt="Vista previa de la imagen"
                class="size-full object-cover"
            />
            <ImagePlus
                v-else
                aria-hidden="true"
                class="size-6 text-muted-foreground"
            />
        </span>
        <div class="min-w-0 flex-1">
            <input
                :id="id"
                type="file"
                accept="image/jpeg,image/png,image/webp"
                :aria-describedby="`${id}-hint`"
                class="block w-full text-sm text-muted-foreground file:mr-3 file:h-11 file:cursor-pointer file:rounded-md file:border-0 file:bg-secondary file:px-4 file:text-sm file:font-semibold file:text-secondary-foreground hover:file:bg-accent focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring"
                @change="onChange"
            />
            <p :id="`${id}-hint`" class="mt-1.5 text-sm text-muted-foreground">
                JPG, PNG o WEBP, hasta 2 MB.<template v-if="editing">
                    Si no eliges otra, se queda la actual.</template
                >
            </p>
        </div>
    </div>
</template>
