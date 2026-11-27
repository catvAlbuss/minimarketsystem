<?php

namespace App\Http\Middleware;

use App\Tenancy\TenantContext;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * La sesión queda atada al minimarket donde se creó (defensa en profundidad, Fase 2.4).
 *
 * La cookie ya es de un solo host (sin Domain; __Host- en producción) y el usuario se vuelve a leer
 * bajo RLS, así que una sesión de A no sirve en B. Si aun así llega a otro minimarket (cookie copiada,
 * dominio propio mal configurado), se cierra en lugar de reutilizarse.
 */
class EnsureSessionMatchesTenant
{
    public const KEY = 'tenant_id';

    public function __construct(private readonly TenantContext $context) {}

    public function handle(Request $request, Closure $next): Response
    {
        $tenantId = $this->context->id();
        if ($tenantId === null || ! $request->hasSession()) {
            return $next($request);
        }

        $session = $request->session();
        $boundTo = $session->get(self::KEY);

        if ($boundTo !== null && (int) $boundTo !== $tenantId) {
            Auth::guard('web')->logout();
            $session->invalidate();
            $session->regenerateToken();
        }

        $session->put(self::KEY, $tenantId);

        return $next($request);
    }
}
