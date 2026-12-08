<script setup lang="ts">
import axios from 'axios';
import { CheckCircle2, Mail, Printer, ScanBarcode } from 'lucide-vue-next';
import { ref, watch } from 'vue';
import SaleController from '@/actions/App/Http/Controllers/SaleController';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogTitle,
} from '@/components/ui/dialog';
import { useAlerts } from '@/composables/useAlerts';

/**
 * Venta terminada: imprimir el ticket en la ticketera, enviarlo por correo (opcional) o seguir con la
 * siguiente venta. "Imprimir siempre al cobrar" y el ancho del papel se recuerdan en este equipo.
 */
const props = defineProps<{ saleId: number | null; total: number }>();
const open = defineModel<boolean>('open', { default: false });
const emit = defineEmits<{ next: [] }>();

const alerts = useAlerts();
const autoPrint = ref(localStorage.getItem('pos.autoPrint') === '1');
const paper = ref<'80' | '58'>(
    localStorage.getItem('pos.paper') === '58' ? '58' : '80',
);
const email = ref('');
const sending = ref(false);

watch(autoPrint, (value) =>
    localStorage.setItem('pos.autoPrint', value ? '1' : '0'),
);
watch(paper, (value) => localStorage.setItem('pos.paper', value));

/**
 * Imprime en un marco oculto, sin abrir otra ventana: el navegador no lo bloquea aunque se imprima solo
 * después de cobrar. Con Chrome abierto en modo caja (--kiosk-printing, docs/15) sale directo a la
 * ticketera predeterminada, sin preguntar.
 */
const print = () => {
    if (!props.saleId) return;
    document.getElementById('pos-ticket-print')?.remove();
    const frame = document.createElement('iframe');
    frame.id = 'pos-ticket-print';
    frame.title = 'Ticket para imprimir';
    frame.setAttribute('aria-hidden', 'true');
    frame.style.cssText =
        'position:fixed;right:0;bottom:0;width:0;height:0;border:0;visibility:hidden';
    frame.src = `/sales/${props.saleId}/ticket?print=1&paper=${paper.value}`;
    document.body.appendChild(frame);
    // Se quita solo: el siguiente ticket crea el suyo.
    setTimeout(() => frame.remove(), 60_000);
};

// Al abrirse tras cobrar: si el equipo tiene "imprimir siempre", sale el ticket solo.
watch(open, (isOpen) => {
    if (isOpen) {
        email.value = '';
        if (autoPrint.value) print();
    }
});

const sendEmail = async () => {
    if (!props.saleId || !email.value) return;
    sending.value = true;
    try {
        const response = await axios.post(
            SaleController.emailTicket.url(props.saleId),
            { email: email.value },
            { headers: { Accept: 'application/json' } },
        );
        void alerts.toast(response.data.message);
        email.value = '';
    } catch (error: any) {
        void alerts.error(
            'No se pudo enviar',
            error.response?.data?.errors?.email?.[0] ??
                error.response?.data?.message ??
                'Revisa el correo e inténtalo otra vez.',
        );
    } finally {
        sending.value = false;
    }
};

const next = () => {
    open.value = false;
    emit('next');
};
</script>

<template>
    <Dialog v-model:open="open">
        <DialogContent class="max-w-md gap-5 p-6">
            <div class="flex items-center gap-3">
                <CheckCircle2 class="size-10 shrink-0 text-success" />
                <div>
                    <DialogTitle class="plate-title text-2xl"
                        >Venta registrada</DialogTitle
                    >
                    <DialogDescription
                        class="figure-poster text-3xl text-foreground"
                    >
                        S/ {{ total.toFixed(2) }}
                    </DialogDescription>
                </div>
            </div>

            <button
                type="button"
                class="inline-flex min-h-14 items-center justify-center gap-3 rounded-lg bg-brand text-lg font-semibold text-brand-foreground hover:brightness-95"
                @click="print"
            >
                <Printer class="size-6" /> Imprimir ticket
            </button>

            <form class="grid gap-2" @submit.prevent="sendEmail">
                <label for="ticket-email" class="text-sm font-semibold"
                    >Enviar ticket por correo (opcional)</label
                >
                <div class="flex gap-2">
                    <input
                        id="ticket-email"
                        v-model="email"
                        type="email"
                        inputmode="email"
                        autocomplete="off"
                        placeholder="cliente@correo.com"
                        class="h-12 min-w-0 flex-1 rounded-md border border-input bg-background px-3 text-base"
                    />
                    <button
                        type="submit"
                        :disabled="!email || sending"
                        class="inline-flex h-12 items-center gap-2 rounded-md border border-border px-4 font-semibold hover:bg-accent disabled:opacity-50"
                    >
                        <Mail class="size-5" />
                        {{ sending ? 'Enviando…' : 'Enviar' }}
                    </button>
                </div>
            </form>

            <button
                type="button"
                class="inline-flex min-h-12 items-center justify-center gap-2 rounded-lg border border-border font-semibold hover:bg-accent"
                @click="next"
            >
                <ScanBarcode class="size-5" /> Siguiente venta
            </button>

            <div
                class="flex flex-wrap items-center justify-between gap-3 border-t pt-4 text-sm"
            >
                <label class="flex min-h-11 items-center gap-2">
                    <input
                        v-model="autoPrint"
                        type="checkbox"
                        class="size-5 accent-[var(--brand)]"
                    />
                    Imprimir siempre al cobrar
                </label>
                <label class="flex items-center gap-2">
                    Papel
                    <select
                        v-model="paper"
                        class="h-10 rounded-md border border-input bg-background px-2"
                    >
                        <option value="80">80 mm</option>
                        <option value="58">58 mm</option>
                    </select>
                </label>
            </div>
        </DialogContent>
    </Dialog>
</template>
