<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Rutas del personal: solo usuarios globales o con sucursal asignada (S-H6).
 * Un usuario no global sin sucursal (incluido el rol cliente) no entra al panel de gestión,
 * en lugar de ver los datos de todas las sucursales como ocurría antes.
 */
class EnsureBranchAssigned
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        abort_if(
            $user === null || (! $user->isGlobalRole() && $user->branch_id === null),
            403,
            'No tienes una sucursal asignada. Comunícate con el administrador.'
        );

        return $next($request);
    }
}
