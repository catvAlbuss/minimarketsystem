<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Con el 2FA obligatorio (producción), un administrador sin segundo factor solo puede activarlo o salir.
 */
class EnsurePlatformTwoFactor
{
    private const ALLOWED = ['platform.security', 'platform.security.enable', 'platform.logout'];

    public function handle(Request $request, Closure $next): Response
    {
        $admin = $request->user('platform');

        if ($admin !== null
            && config('tenancy.platform_require_2fa')
            && ! $admin->hasTwoFactor()
            && ! in_array($request->route()?->getName(), self::ALLOWED, true)) {
            return to_route('platform.security')->with('error', 'Activa la verificación en dos pasos para usar el panel.');
        }

        return $next($request);
    }
}
