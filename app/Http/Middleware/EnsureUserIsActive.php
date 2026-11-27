<?php

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Cierra la sesión de un usuario desactivado mientras estaba conectado (S-H9).
 * El login ya rechaza a los inactivos (FortifyServiceProvider); esto cubre las sesiones abiertas.
 */
class EnsureUserIsActive
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        // Solo usuarios de una tienda: los administradores de plataforma tienen su propio estado (is_active).
        if ($user instanceof User && $user->state !== 'active') {
            Auth::guard('web')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            if ($request->expectsJson()) {
                abort(401);
            }

            return redirect()->route('login')->withErrors([
                'email' => 'Tu cuenta está desactivada. Comunícate con el administrador.',
            ]);
        }

        return $next($request);
    }
}
