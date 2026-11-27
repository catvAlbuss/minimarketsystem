<script setup lang="ts">
/**
 * Franja de cifras del área: una sola pieza con divisiones, no tarjetas sueltas. La primera cifra es
 * la principal y va más grande (se lee a dos metros).
 */
export type Figure = {
    label: string;
    value: string;
    note?: string;
    tone?: 'default' | 'success' | 'attention';
};

defineProps<{ figures: Figure[] }>();
</script>

<template>
    <dl
        class="grid overflow-hidden rounded-lg border border-border bg-card sm:auto-cols-fr sm:grid-flow-col"
    >
        <div
            v-for="(figure, index) in figures"
            :key="figure.label"
            class="flex items-baseline justify-between gap-3 border-border px-4 py-3 sm:block sm:px-5 sm:py-4"
            :class="index > 0 ? 'border-t sm:border-t-0 sm:border-l' : ''"
        >
            <dt class="text-sm font-medium text-muted-foreground">
                {{ figure.label }}
            </dt>
            <dd class="text-right sm:mt-1.5 sm:text-left">
                <span
                    class="figure-poster inline-flex items-center gap-2 text-foreground"
                    :class="
                        index === 0
                            ? 'text-3xl sm:text-5xl'
                            : 'text-2xl sm:text-4xl'
                    "
                >
                    <span
                        v-if="figure.tone === 'attention'"
                        aria-hidden="true"
                        class="size-3 rounded-full bg-now ring-4 ring-now/30"
                    />
                    <span
                        v-else-if="figure.tone === 'success'"
                        aria-hidden="true"
                        class="size-3 rounded-full bg-success"
                    />
                    {{ figure.value }}
                </span>
                <span
                    v-if="figure.note"
                    class="mt-1 block text-sm text-muted-foreground"
                    >{{ figure.note }}</span
                >
            </dd>
        </div>
    </dl>
</template>
