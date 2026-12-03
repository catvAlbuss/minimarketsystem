<?php

namespace App\Policies;

use App\Models\InventoryCount;
use App\Models\User;

/** Un conteo lo ve, lo escanea y lo cierra quien maneja su sucursal (o un usuario global). */
class InventoryCountPolicy
{
    public function view(User $user, InventoryCount $count): bool
    {
        return $user->canAccessBranch($count->branch_id);
    }

    public function scan(User $user, InventoryCount $count): bool
    {
        return $count->isOpen() && $user->canAccessBranch($count->branch_id);
    }

    public function close(User $user, InventoryCount $count): bool
    {
        return $count->isOpen() && $user->canAccessBranch($count->branch_id);
    }
}
