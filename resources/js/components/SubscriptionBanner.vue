<script setup lang="ts">
import { usePage } from '@inertiajs/vue3';
import { CircleAlert, Clock, Lock } from 'lucide-vue-next';
import type { Component } from 'vue';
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

type Tone = 'error' | 'warning' | 'info';

/** Aviso según el estado: prueba por vencer, en gracia o en solo lectura. */
const notice = computed<{ tone: Tone; text: string } | null>(() => {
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
    ) {
        const days = Math.max(daysLeft.value, 0);

        return {
            tone: 'info',
            text:
                days === 0
                    ? 'Tu prueba gratuita termina hoy.'
                    : `Tu prueba gratuita termina en ${days} ${days === 1 ? 'día' : 'días'}.`,
        };
    }
    return null;
});

// Solo lectura en rojo; pago pendiente en el amarillo "atención"; prueba en neutro.
const tones: Record<Tone, string> = {
    error: 'border-destructive/30 bg-destructive/10 text-foreground',
    warning: 'border-now/60 bg-now text-now-foreground',
    info: 'border-border bg-muted text-foreground',
};
const icons: Record<Tone, Component> = {
    error: Lock,
    warning: CircleAlert,
    info: Clock,
};
</script>

<template>
    <p
        v-if="notice"
        :role="notice.tone === 'error' ? 'alert' : 'status'"
        class="flex items-start justify-center gap-2 border-b px-4 py-2.5 text-sm font-medium sm:items-center"
        :class="tones[notice.tone]"
    >
        <component
            :is="icons[notice.tone]"
            class="mt-0.5 size-4 shrink-0 sm:mt-0"
            :class="notice.tone === 'error' ? 'text-destructive' : ''"
            aria-hidden="true"
        />
        <span>{{ notice.text }}</span>
    </p>
</template>
