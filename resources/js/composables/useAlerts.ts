import Swal from 'sweetalert2';

/**
 * Alertas del panel con SweetAlert2, vestidas con los tokens del letrero de ruta (sin el estilo
 * propio de la librería). Textos cortos: el título dice qué pasó y el botón, qué hace.
 */
// SweetAlert2 no combina customClass del mixin con el de cada llamada (asignación superficial):
// cada llamada que cambia una clase debe enviar el objeto completo.
const classes = {
    popup: 'hyper-alert',
    title: 'hyper-alert__title',
    htmlContainer: 'hyper-alert__text',
    actions: 'hyper-alert__actions',
    confirmButton: 'hyper-alert__btn hyper-alert__btn--primary',
    denyButton: 'hyper-alert__btn hyper-alert__btn--danger',
    cancelButton: 'hyper-alert__btn hyper-alert__btn--ghost',
    icon: 'hyper-alert__icon',
};

const base = Swal.mixin({
    buttonsStyling: false,
    reverseButtons: true,
    focusCancel: false,
    customClass: {
        popup: 'hyper-alert',
        title: 'hyper-alert__title',
        htmlContainer: 'hyper-alert__text',
        actions: 'hyper-alert__actions',
        confirmButton: 'hyper-alert__btn hyper-alert__btn--primary',
        denyButton: 'hyper-alert__btn hyper-alert__btn--danger',
        cancelButton: 'hyper-alert__btn hyper-alert__btn--ghost',
        icon: 'hyper-alert__icon',
    },
});

const toastBase = Swal.mixin({
    toast: true,
    position: 'top-end',
    showConfirmButton: false,
    timer: 2600,
    timerProgressBar: true,
    customClass: { popup: 'hyper-toast', title: 'hyper-toast__title' },
});

export function useAlerts() {
    /** Pide confirmación; resuelve true solo si la persona confirma. */
    const confirm = async (
        title: string,
        text = '',
        options: { confirmText?: string; danger?: boolean } = {},
    ): Promise<boolean> => {
        const result = await base.fire({
            title,
            text,
            icon: options.danger ? 'warning' : 'question',
            showCancelButton: true,
            confirmButtonText: options.confirmText ?? 'Sí, continuar',
            cancelButtonText: 'Cancelar',
            customClass: options.danger
                ? {
                      ...classes,
                      confirmButton:
                          'hyper-alert__btn hyper-alert__btn--danger',
                  }
                : classes,
        });

        return result.isConfirmed;
    };

    const success = (title: string, text = '') =>
        base.fire({ title, text, icon: 'success', confirmButtonText: 'Listo' });

    const error = (title: string, text = '') =>
        base.fire({
            title,
            text,
            icon: 'error',
            confirmButtonText: 'Entendido',
        });

    const notice = (title: string, text = '') =>
        base.fire({
            title,
            text,
            icon: 'info',
            confirmButtonText: 'Entendido',
        });

    /** Aviso breve en la esquina (venta registrada, producto agregado). */
    const toast = (
        title: string,
        icon: 'success' | 'error' | 'info' | 'warning' = 'success',
    ) => toastBase.fire({ title, icon });

    return { confirm, success, error, notice, toast };
}
