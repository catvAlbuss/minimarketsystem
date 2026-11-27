<?php

namespace App\Billing;

use App\Models\Subscription;
use App\Tenancy\TenantContext;

/**
 * Qué permite el plan del minimarket actual. Se consulta SIEMPRE en el servidor (Policies, Actions,
 * controladores); ocultar un botón no es control.
 *
 * Sin suscripción no se permite nada que dependa del plan: falla cerrado.
 */
final class Entitlements
{
    public function __construct(private readonly TenantContext $context)
    {
        //
    }

    public function subscription(): ?Subscription
    {
        $tenant = $this->context->get();

        return $tenant?->relationLoaded('subscription') ? $tenant->subscription : $tenant?->load('subscription')->subscription;
    }

    /** Límite del plan; null = sin límite. Sin suscripción, 0. */
    public function limit(string $resource): ?int
    {
        $subscription = $this->subscription();

        if ($subscription === null) {
            return 0;
        }

        $limit = $subscription->limits[$resource] ?? null;

        return $limit === null ? null : (int) $limit;
    }

    public function allows(string $resource, int $currentCount): bool
    {
        $limit = $this->limit($resource);

        return $limit === null || $currentCount < $limit;
    }

    public function hasFeature(string $feature): bool
    {
        $subscription = $this->subscription();

        return $subscription !== null && $subscription->allowsOperation() && (bool) ($subscription->features[$feature] ?? false);
    }

    /** La tienda puede registrar cambios (vender, comprar, editar): suscripción vigente o en gracia. */
    public function allowsWrites(): bool
    {
        return (bool) $this->subscription()?->allowsOperation();
    }
}
