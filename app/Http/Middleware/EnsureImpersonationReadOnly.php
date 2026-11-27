<?php

namespace App\Http\Middleware;

use App\Http\Controllers\ImpersonationController;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Una sesión de soporte ("entrar como") puede ver la tienda, pero no modificar nada. */
class EnsureImpersonationReadOnly
{
    private const ALLOWED = ['impersonation.stop', 'logout'];

    public function handle(Request $request, Closure $next): Response
    {
        if (! $request->hasSession()
            || ! $request->session()->has(ImpersonationController::SESSION_KEY)
            || $request->isMethodSafe()
            || in_array($request->route()?->getName(), self::ALLOWED, true)) {
            return $next($request);
        }

        $message = 'Sesión de soporte en solo lectura: no se pueden hacer cambios.';

        return $request->expectsJson()
            ? response()->json(['message' => $message], 403)
            : back()->with('error', $message)->withErrors(['impersonation' => $message]);
    }
}
