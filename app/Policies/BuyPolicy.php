<?php

namespace App\Policies;

use App\Models\Buy;
use App\Models\User;

/** Acceso a una compra por sucursal (S-M3). */
class BuyPolicy
{
    public function view(User $user, Buy $buy): bool
    {
        return $user->canAccessBranch($buy->branch_id);
    }

    public function update(User $user, Buy $buy): bool
    {
        return $user->canAccessBranch($buy->branch_id);
    }

    public function delete(User $user, Buy $buy): bool
    {
        return $user->canAccessBranch($buy->branch_id);
    }
}
