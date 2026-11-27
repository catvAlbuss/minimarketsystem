import { router } from '@inertiajs/vue3';
import { onBeforeUnmount, ref } from 'vue';

/**
 * Estado de las visitas de Inertia de una lista (filtro, búsqueda, página siguiente): `loading` para
 * atenuarla y mostrar la barra de carga sin mover el layout; `failed` si se cortó la conexión.
 */
export function useVisitLoading() {
    const loading = ref(false);
    const failed = ref(false);

    const stops = [
        router.on('start', (event) => {
            if (!event.detail.visit.prefetch) {
                loading.value = true;
                failed.value = false;
            }
        }),
        router.on('finish', () => {
            loading.value = false;
        }),
        router.on('networkError', () => {
            failed.value = true;
        }),
    ];

    onBeforeUnmount(() => stops.forEach((stop) => stop()));

    const retry = () => router.reload();

    return { loading, failed, retry };
}
