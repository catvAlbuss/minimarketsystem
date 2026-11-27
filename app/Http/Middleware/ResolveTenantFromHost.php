<?php

namespace App\Http\Middleware;

use App\Models\Tenant;
use App\Tenancy\TenantContext;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Fija el minimarket de la petición a partir del host (ADR-003). Corre antes que todo lo demás en web y
 * api: la sesión, el usuario autenticado y el route model binding ya se resuelven dentro del tenant,
 * con RLS activo. Un usuario de la tienda A no existe en el host de la tienda B.
 */
class ResolveTenantFromHost
{
    public function __construct(private readonly TenantContext $context)
    {
        //
    }

    public function handle(Request $request, Closure $next): Response
    {
        $isPlatformRoute = str_starts_with((string) $request->route()?->getName(), 'platform.');

        // Panel de la plataforma: sin minimarket, y solo sus propias rutas (no las de una tienda).
        if (strtolower($request->getHost()) === strtolower(config('tenancy.platform_host'))) {
            abort_unless($isPlatformRoute, 404);
            Auth::shouldUse('platform'); // $request->user() es el administrador de plataforma

            return $next($request);
        }

        // Las rutas de la plataforma no existen en el dominio de una tienda.
        abort_if($isPlatformRoute, 404);

        $tenant = Tenant::forHost($request->getHost());

        // Host que no es de ningún minimarket (o reservado): la plataforma/marketplace llegan en Fases 3 y 6.
        abort_if($tenant === null, 404, 'Esta tienda no existe.');
        abort_unless($tenant->isActive(), 403, 'Esta tienda está suspendida temporalmente.');

        $this->context->set($tenant);
        Auth::shouldUse('web'); // en una tienda solo cuenta su personal (nunca un usuario de plataforma)

        return $next($request);
    }
}
