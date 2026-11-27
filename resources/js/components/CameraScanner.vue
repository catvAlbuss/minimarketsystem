<script setup lang="ts">
import { onBeforeUnmount, ref } from 'vue';

/**
 * Escáner por cámara (docs/04 §3) con la API nativa BarcodeDetector: Chrome y Edge en Android y en
 * escritorio, sin dependencias. En navegadores sin soporte (Safari/iOS, Firefox) el botón no aparece;
 * el respaldo con @zxing/browser es una dependencia nueva pendiente de aprobación.
 * Requiere HTTPS o localhost (*.hyper.localhost en desarrollo).
 */
const emit = defineEmits<{ scan: [code: string] }>();

type Detector = {
    detect: (source: HTMLVideoElement) => Promise<{ rawValue: string }[]>;
};
type DetectorConstructor = new (options: { formats: string[] }) => Detector;

const DetectorApi = (
    window as unknown as { BarcodeDetector?: DetectorConstructor }
).BarcodeDetector;
const supported = DetectorApi !== undefined && !!navigator.mediaDevices;

const open = ref(false);
const error = ref('');
const video = ref<HTMLVideoElement | null>(null);
let stream: MediaStream | null = null;
let timer: ReturnType<typeof setInterval> | undefined;
let lastCode = '';
let lastAt = 0;

const stop = () => {
    clearInterval(timer);
    stream?.getTracks().forEach((track) => track.stop());
    stream = null;
    open.value = false;
};

const start = async () => {
    if (!DetectorApi) return;
    error.value = '';
    open.value = true;
    try {
        stream = await navigator.mediaDevices.getUserMedia({
            video: { facingMode: 'environment' },
        });
        if (video.value) {
            video.value.srcObject = stream;
            await video.value.play();
        }
        const detector = new DetectorApi({
            formats: [
                'ean_13',
                'ean_8',
                'upc_a',
                'upc_e',
                'code_128',
                'qr_code',
            ],
        });
        timer = setInterval(async () => {
            if (!video.value || video.value.readyState < 2) return;
            const [found] = await detector.detect(video.value);
            const now = Date.now();
            // Modo continuo: el mismo código no se repite antes de 1,5 s.
            if (found && (found.rawValue !== lastCode || now - lastAt > 1500)) {
                lastCode = found.rawValue;
                lastAt = now;
                emit('scan', found.rawValue);
            }
        }, 300);
    } catch {
        error.value =
            'No se pudo usar la cámara. Revisa el permiso del navegador o usa el lector.';
        stop();
        open.value = true;
    }
};

onBeforeUnmount(stop);
</script>

<template>
    <div v-if="supported">
        <button
            type="button"
            class="h-16 rounded-lg border-2 px-4 text-base font-semibold transition-colors"
            :class="
                open
                    ? 'border-foreground bg-foreground text-background hover:opacity-90'
                    : 'border-input bg-card text-foreground hover:border-foreground/40 hover:bg-accent'
            "
            @click="open ? stop() : start()"
        >
            {{ open ? 'Cerrar cámara' : 'Cámara' }}
        </button>
        <div
            v-if="open"
            class="fixed inset-x-3 bottom-[max(0.75rem,env(safe-area-inset-bottom))] z-50 mx-auto max-w-md animate-rise overflow-hidden rounded-xl border border-sidebar-border bg-rail p-2 text-rail-foreground shadow-[0_24px_48px_-16px_color-mix(in_oklch,var(--rail)_60%,transparent)]"
            role="dialog"
            aria-label="Escanear con la cámara"
        >
            <video
                ref="video"
                class="aspect-video w-full rounded-lg bg-sidebar-accent object-cover outline-2 outline-offset-[-6px] outline-now/70 outline-dashed"
                muted
                playsinline
            />
            <p
                v-if="error"
                role="alert"
                class="p-2 text-sm font-medium text-now"
            >
                {{ error }}
            </p>
            <p v-else class="p-2 text-center text-sm text-rail-muted">
                Encuadra el código de barras; cada lectura se suma al ticket.
            </p>
        </div>
    </div>
</template>
