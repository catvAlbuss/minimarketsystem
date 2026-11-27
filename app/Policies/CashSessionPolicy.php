<?php

namespace App\Policies;

use App\Models\CashSession;
use App\Models\User;

/** Cierra el turno su cajero, o quien administra ventas en esa sucursal (p. ej. al terminar el día). */
class CashSessionPolicy
{
    public function close(User $user, CashSession $session): bool
    {
        return $session->user_id === $user->id
            || ($user->canAccessBranch($session->branch_id) && $user->can('edit sales'));
    }
}
