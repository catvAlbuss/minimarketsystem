<script setup lang="ts">
import { usePage } from '@inertiajs/vue3';
import { computed } from 'vue';

type SubscriptionState = {
    status: string;
    current_period_end: string;
    grace_ends_at: string | null;
} | null;

const page = usePage();
const subscription = computed(
    () => page.props.subscription as SubscriptionState,
);

const formatDate = (value: string) =>
    new Date(value).toLocaleDateString('es-PE', {
        day: 'numeric',
        month: 'long',
    });

const daysLeft = computed(() =>
    subscription.value
        ? Math.ceil(
              (new Date(subscription.value.current_period_end).getTime() -
                  Date.now()) /
                  86_400_000,
          )
        : null,
);

/** Aviso según el estado: prueba por vencer, en gracia o en solo lectura. */
const notice = computed<{ tone: string; text: string } | null>(() => {
    const s = subscription.value;
    if (!s)
        return {
            tone: 'error',
            text: 'Esta tienda no tiene una suscripción activa: está en solo lectura. Comunícate con Hyper.',
        };
    if (s.status === 'suspended' || s.status === 'cancelled')
        return {
            tone: 'error',
            text: 'Suscripción suspendida: la tienda está en solo lectura. Regulariza el pago con Hyper para volver a vender.',
        };
    if (s.status === 'past_due')
        return {
            tone: 'warning',
            text: `Tu suscripción venció. Tienes hasta el ${formatDate(s.grace_ends_at ?? s.current_period_end)} para pagar antes de quedar en solo lectura.`,
        };
    if (
        s.status === 'trialing' &&
        daysLeft.value !== null &&
        daysLeft.value <= 5
    )
        return {
            tone: 'info',
            text: `Tu prueba gratuita termina en ${Math.max(daysLeft.value, 0)} día(s).`,
        };
    return null;
});

const tones: Record<string, string> = {
    error: 'border-red-200 bg-red-50 text-red-800 dark:border-red-900 dark:bg-red-950 dark:text-red-200',
    warning:
        'border-amber-200 bg-amber-50 text-amber-900 dark:border-amber-900 dark:bg-amber-950 dark:text-amber-200',
    info: 'border-sky-200 bg-sky-50 text-sky-900 dark:border-sky-900 dark:bg-sky-950 dark:text-sky-200',
};
</script>

<template>
    <p
        v-if="notice"
        :role="notice.tone === 'error' ? 'alert' : 'status'"
        class="border-b px-4 py-2 text-center text-sm font-medium"
        :class="tones[notice.tone]"
    >
        {{ notice.text }}
    </p>
</template>
