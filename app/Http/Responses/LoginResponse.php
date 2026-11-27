<?php

namespace App\Http\Responses;

use Laravel\Fortify\Contracts\LoginResponse as LoginResponseContract;
use Symfony\Component\HttpFoundation\Response;

/**
 * Después de iniciar sesión, como en las grandes cadenas: el cliente se queda en la tienda (su cuenta es
 * "Mis pedidos" dentro de la tienda); el personal entra al panel de trabajo.
 */
class LoginResponse implements LoginResponseContract
{
    public function toResponse($request): Response
    {
        $home = $request->user()?->role === 'cliente' ? '/' : config('fortify.home');

        return $request->wantsJson()
            ? response()->json(['two_factor' => false])
            : redirect()->intended($home);
    }
}
