<?php

namespace App\Policies;

use App\Models\Promotion;
use App\Models\User;

/** Cada promoción es de una sucursal (S-H11; columna propia desde ADR-010). */
class PromotionPolicy
{
    public function update(User $user, Promotion $promotion): bool
    {
        return $user->canAccessBranch($promotion->branchId());
    }

    public function delete(User $user, Promotion $promotion): bool
    {
        return $user->canAccessBranch($promotion->branchId());
    }
}
