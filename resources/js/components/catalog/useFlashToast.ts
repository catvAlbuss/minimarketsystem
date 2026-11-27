import { usePage } from '@inertiajs/vue3';
import { computed, watch } from 'vue';
import { useAlerts } from '@/composables/useAlerts';

/** Muestra como aviso breve el mensaje flash del servidor (p. ej. "Transferencia enviada"). */
export function useFlashToast() {
    const page = usePage();
    const { toast } = useAlerts();
    const flash = computed(
        () =>
            (page.props.flash ?? {}) as {
                success?: string | null;
                error?: string | null;
            },
    );

    watch(
        flash,
        (value) => {
            if (value.success) {
                toast(value.success, 'success');
            } else if (value.error) {
                toast(value.error, 'error');
            }
        },
        { immediate: true },
    );
}
