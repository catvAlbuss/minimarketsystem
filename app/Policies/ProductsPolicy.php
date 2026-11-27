<?php

namespace App\Policies;

use App\Models\Products;
use App\Models\User;

/**
 * Catálogo compartido entre sucursales (ADR-010). El personal de una sucursal edita los productos que
 * su sucursal maneja; solo borra (del catálogo de todas) los que nadie más maneja. Un usuario global, todos.
 */
class ProductsPolicy
{
    public function update(User $user, Products $product): bool
    {
        return $user->isGlobalRole() || $this->carriedByUserBranch($user, $product);
    }

    public function delete(User $user, Products $product): bool
    {
        if ($user->isGlobalRole()) {
            return true;
        }

        return $this->carriedByUserBranch($user, $product)
            && ! $product->inventoryStocks()->where('branch_id', '!=', $user->scopedBranchId())->exists();
    }

    private function carriedByUserBranch(User $user, Products $product): bool
    {
        $branchId = $user->scopedBranchId();

        return $branchId !== null && $product->inventoryStocks()->where('branch_id', $branchId)->exists();
    }
}
