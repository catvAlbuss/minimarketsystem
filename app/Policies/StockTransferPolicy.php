<?php

namespace App\Policies;

use App\Models\StockTransfer;
use App\Models\User;

/** La recibe el destino y la anula el origen; un usuario global, ambas (ADR-010). */
class StockTransferPolicy
{
    public function receive(User $user, StockTransfer $transfer): bool
    {
        return $user->canAccessBranch($transfer->to_branch_id);
    }

    public function cancel(User $user, StockTransfer $transfer): bool
    {
        return $user->canAccessBranch($transfer->from_branch_id);
    }
}
