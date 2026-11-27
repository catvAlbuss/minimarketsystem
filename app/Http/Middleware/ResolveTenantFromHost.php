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
        $routeName = (string) $request->route()?->getName();
        $isPlatformRoute = str_starts_with($routeName, 'platform.');
        $isSignupRoute = str_starts_with($routeName, 'signup.');
        $host = strtolower($request->getHost());

        // Registro de minimarkets: sin tienda ni sesión de usuario; solo sus propias rutas.
        if ($host === strtolower(config('tenancy.signup_host'))) {
            abort_unless($isSignupRoute, 404);
            // La conexión puede venir reutilizada (worker, conexión persistente): sin minimarket heredado.
            $this->context->clear();

            return $next($request);
        }
        abort_if($isSignupRoute, 404);

        // Panel de la plataforma: sin minimarket, y solo sus propias rutas (no las de una tienda).
        if ($host === strtolower(config('tenancy.platform_host'))) {
            abort_unless($isPlatformRoute, 404);
            Auth::shouldUse('platform'); // $request->user() es el administrador de plataforma
            $this->context->clear();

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
