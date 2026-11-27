<?php

namespace App\Policies;

use App\Models\Sale;
use App\Models\User;

/**
 * Acceso a una venta por sucursal (S-H7). El permiso de Spatie (view/edit/confirm/delete sales)
 * se comprueba en la ruta; aquí se decide si ESA venta es de la sucursal del usuario.
 */
class SalePolicy
{
    public function view(User $user, Sale $sale): bool
    {
        return $user->canAccessBranch($sale->branch_id);
    }

    public function update(User $user, Sale $sale): bool
    {
        return $user->canAccessBranch($sale->branch_id);
    }

    public function delete(User $user, Sale $sale): bool
    {
        return $user->canAccessBranch($sale->branch_id);
    }

    /** Confirmar, aprobar, rechazar, enviar, entregar e imprimir. */
    public function manage(User $user, Sale $sale): bool
    {
        return $user->canAccessBranch($sale->branch_id);
    }
}
