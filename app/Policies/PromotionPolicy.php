<?php

namespace App\Policies;

use App\Models\Promotion;
use App\Models\User;

/** La sucursal de una promoción es la de su producto (S-H11). */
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
