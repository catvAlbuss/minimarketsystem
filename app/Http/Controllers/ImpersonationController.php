<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Tenancy\TenantContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

/**
 * Lado de la tienda del "entrar como" (soporte de la plataforma).
 *
 * El panel crea un token de un solo uso que vence en 60 s (Platform\TenantController::impersonate); aquí se
 * consume en el dominio de la tienda. La sesión queda marcada como soporte y en SOLO LECTURA
 * (EnsureImpersonationReadOnly). Cada inicio queda auditado en platform_audit_logs.
 */
class ImpersonationController extends Controller
{
    public const SESSION_KEY = 'impersonated_by';

    public static function cacheKey(string $token): string
    {
        return 'impersonation:'.hash('sha256', $token);
    }

    public function consume(Request $request, string $token, TenantContext $context): RedirectResponse
    {
        $grant = Cache::pull(self::cacheKey($token)); // un solo uso
        abort_if($grant === null || $grant['tenant_id'] !== $context->id(), 403, 'El enlace de soporte no es válido o ya venció.');

        $user = User::query()->where('state', 'active')->findOrFail($grant['user_id']);

        Auth::guard('web')->login($user);
        $request->session()->regenerate();
        $request->session()->put(self::SESSION_KEY, ['id' => $grant['admin_id'], 'name' => $grant['admin_name']]);

        return to_route('dashboard');
    }

    public function stop(Request $request): Response
    {
        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        $port = in_array($request->getPort(), [80, 443], true) ? '' : ':'.$request->getPort();

        return Inertia::location($request->getScheme().'://'.config('tenancy.platform_host').$port.'/');
    }
}
