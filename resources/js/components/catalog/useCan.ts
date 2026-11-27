import { usePage } from '@inertiajs/vue3';
import { computed } from 'vue';

/**
 * Permisos del usuario (Spatie) para mostrar u ocultar acciones. Solo decide qué se ve: el servidor
 * vuelve a comprobar cada acción con su Policy.
 */
export function useCan() {
    const page = usePage();
    const permissions = computed<string[]>(
        () =>
            (page.props.auth?.user?.permissions as string[] | undefined) ?? [],
    );

    return (permission: string): boolean =>
        permissions.value.includes(permission);
}
