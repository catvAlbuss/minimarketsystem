<?php

namespace App\Http\Middleware;

use App\Billing\Entitlements;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Suscripción suspendida o cancelada: el minimarket queda en SOLO LECTURA. Puede consultar y exportar
 * sus datos, iniciar y cerrar sesión, pero no registrar ventas, pedidos online ni cambios.
 */
class EnsureSubscriptionAllowsWrites
{
    private const ALWAYS_ALLOWED = ['login', 'login.store', 'logout', 'two-factor.login', 'two-factor.login.store'];

    public function __construct(private readonly Entitlements $entitlements)
    {
        //
    }

    public function handle(Request $request, Closure $next): Response
    {
        if ($request->isMethodSafe()
            || in_array($request->route()?->getName(), self::ALWAYS_ALLOWED, true)
            || str_starts_with((string) $request->route()?->getName(), 'platform.')
            || str_starts_with((string) $request->route()?->getName(), 'signup.')
            || $this->entitlements->allowsWrites()) {
            return $next($request);
        }

        $message = 'La suscripción de esta tienda está suspendida. Puedes consultar tus datos; para volver a vender, regulariza el pago con Hyper.';

        if ($request->expectsJson()) {
            return response()->json(['message' => $message], 402);
        }

        return back()->with('error', $message)->withErrors(['subscription' => $message]);
    }
}
