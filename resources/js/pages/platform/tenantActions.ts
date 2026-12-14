import { router } from '@inertiajs/vue3';
import { useAlerts } from '@/composables/useAlerts';

type TenantRef = { id: number; name: string; status: string };

/** Acciones sobre un minimarket, iguales en la lista y en su ficha. Todas piden confirmación. */
export function useTenantActions() {
    const alerts = useAlerts();

    const toggleStatus = async (tenant: TenantRef) => {
        const suspending = tenant.status === 'active';
        const confirmed = await alerts.confirm(
            suspending
                ? `¿Suspender «${tenant.name}»?`
                : `¿Reactivar «${tenant.name}»?`,
            suspending
                ? 'Nadie podrá entrar ni vender en esa tienda hasta que la reactives. Sus datos se conservan.'
                : 'La tienda vuelve a funcionar en su dirección de siempre.',
            {
                confirmText: suspending ? 'Sí, suspender' : 'Sí, reactivar',
                danger: suspending,
            },
        );
        if (!confirmed) return;
        router.post(
            `/tenants/${tenant.id}/status`,
            { status: suspending ? 'suspended' : 'active' },
            { preserveScroll: true },
        );
    };

    const remove = async (tenant: TenantRef) => {
        const confirmed = await alerts.confirm(
            `¿Eliminar «${tenant.name}»?`,
            'La tienda deja de funcionar y pasa a «Eliminadas». Sus ventas y productos se conservan: puedes recuperarla cuando quieras.',
            { confirmText: 'Sí, eliminar', danger: true },
        );
        if (confirmed) router.delete(`/tenants/${tenant.id}`);
    };

    const restore = (tenant: TenantRef) =>
        router.post(`/tenants/${tenant.id}/restore`);

    return { toggleStatus, remove, restore };
}
