<?php

namespace App\Policies;

use App\Models\Products;
use App\Models\User;

/**
 * Catálogo compartido entre sucursales (ADR-010).
 *
 * - adjustStock: el personal ajusta el stock de su sucursal en los productos que ella maneja.
 * - update/delete (la ficha: precio, descuento, estado, nombre…): un usuario global, o el personal de la
 *   única sucursal que maneja el producto. Si otra sucursal también lo vende, cambiarle el precio o
 *   desactivarlo la afectaría (revisión de seguridad de Multisede, hallazgo alto).
 */
class ProductsPolicy
{
    public function adjustStock(User $user, Products $product): bool
    {
        return $user->isGlobalRole() || $this->carriedByUserBranch($user, $product);
    }

    public function update(User $user, Products $product): bool
    {
        return $user->isGlobalRole() || $this->carriedOnlyByUserBranch($user, $product);
    }

    public function delete(User $user, Products $product): bool
    {
        return $user->isGlobalRole() || $this->carriedOnlyByUserBranch($user, $product);
    }

    private function carriedByUserBranch(User $user, Products $product): bool
    {
        $branchId = $user->scopedBranchId();

        return $branchId !== null && $product->inventoryStocks()->where('branch_id', $branchId)->exists();
    }

    private function carriedOnlyByUserBranch(User $user, Products $product): bool
    {
        return $this->carriedByUserBranch($user, $product)
            && ! $product->inventoryStocks()->where('branch_id', '!=', $user->scopedBranchId())->exists();
    }
}
