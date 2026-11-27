<?php

namespace App\Policies;

use App\Models\Products;
use App\Models\User;

/** La sucursal de un producto es la de su categoría. */
class ProductsPolicy
{
    public function update(User $user, Products $product): bool
    {
        return $user->canAccessBranch($product->category?->id_branches);
    }

    public function delete(User $user, Products $product): bool
    {
        return $user->canAccessBranch($product->category?->id_branches);
    }
}
