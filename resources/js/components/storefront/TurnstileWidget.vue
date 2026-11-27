<script setup lang="ts">
import { onBeforeUnmount, onMounted, ref } from 'vue';

/**
 * CAPTCHA de Cloudflare Turnstile para el checkout público. Solo se monta si hay clave pública
 * (TURNSTILE_SITE_KEY). Emite el token, o null cuando expira o falla.
 */
const props = defineProps<{ siteKey: string }>();
const emit = defineEmits<{ token: [value: string | null] }>();

type TurnstileApi = {
    render: (element: HTMLElement, options: Record<string, unknown>) => string;
    remove: (widgetId: string) => void;
};

declare global {
    interface Window {
        turnstile?: TurnstileApi;
    }
}

const SCRIPT_URL =
    'https://challenges.cloudflare.com/turnstile/v0/api.js?render=explicit';
let scriptLoader: Promise<void> | null = null;

const loadScript = (): Promise<void> => {
    if (window.turnstile) return Promise.resolve();
    scriptLoader ??= new Promise((resolve, reject) => {
        const script = document.createElement('script');
        script.src = SCRIPT_URL;
        script.async = true;
        script.onload = () => resolve();
        script.onerror = () => {
            scriptLoader = null;
            reject(new Error('No se pudo cargar Turnstile'));
        };
        document.head.appendChild(script);
    });

    return scriptLoader;
};

const container = ref<HTMLElement | null>(null);
const loadError = ref(false);
let widgetId: string | null = null;

onMounted(async () => {
    try {
        await loadScript();
    } catch {
        loadError.value = true;
        return;
    }
    if (!container.value || !window.turnstile) return;
    widgetId = window.turnstile.render(container.value, {
        sitekey: props.siteKey,
        language: 'es',
        callback: (token: string) => emit('token', token),
        'expired-callback': () => emit('token', null),
        'error-callback': () => emit('token', null),
    });
});

onBeforeUnmount(() => {
    if (widgetId && window.turnstile) window.turnstile.remove(widgetId);
    emit('token', null);
});
</script>

<template>
    <div>
        <div ref="container" />
        <p v-if="loadError" role="alert" class="text-xs text-red-700">
            No se pudo cargar la verificación anti-robots. Revisa tu conexión y
            recarga la página.
        </p>
    </div>
</template>
