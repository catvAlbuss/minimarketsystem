<?php

namespace App\Concerns;

use App\Models\Branch;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\ValidationException;

trait HasBranchScope
{
    /**
     * Get the branch ID the authenticated user is scoped to.
     * Returns null for global roles (root, managment, administrator_general).
     */
    protected function currentBranchId(): ?int
    {
        $user = auth()->user();

        if (! $user) {
            return null;
        }

        return $user->scopedBranchId();
    }

    /**
     * Returns true if the current user has global (cross-branch) access.
     */
    protected function isGlobalUser(): bool
    {
        $user = auth()->user();

        if (! $user) {
            return false;
        }

        return $user->isGlobalRole();
    }

    /**
     * Productos que maneja la sucursal del usuario (ADR-010: el catálogo es compartido, el stock es de
     * cada sucursal). Un usuario global ve todo el catálogo.
     */
    protected function scopeByBranchOnProducts(Builder $query): Builder
    {
        $branchId = $this->currentBranchId();

        if ($branchId !== null) {
            $query->carriedBy($branchId);
        }

        return $query;
    }

    /**
     * Sucursal en la que se opera (stock inicial, ajustes, órdenes de compra, promociones): la del
     * personal de sucursal siempre (lo que envíe se ignora); un usuario global indica una, salvo que el
     * minimarket tenga una sola sucursal. Nunca se deduce de los productos: el catálogo es compartido.
     *
     * @throws ValidationException
     */
    protected function operatingBranchId(mixed $requested, string $field = 'branch_id'): int
    {
        if (! $this->isGlobalUser()) {
            $branchId = $this->currentBranchId();
            abort_if($branchId === null, 403, 'Tu usuario no tiene una sucursal asignada.');

            return $branchId;
        }

        if (filled($requested)) {
            // Solo sucursales activas: una sucursal cerrada no vende, no compra ni envía mercadería.
            $branchId = Branch::query()->where('state', 'active')->whereKey((int) $requested)->value('id');
            if ($branchId !== null) {
                return (int) $branchId;
            }
        }

        $branchIds = Branch::query()->where('state', 'active')->orderBy('id')->limit(2)->pluck('id');
        if ($branchIds->count() === 1 && blank($requested)) {
            return (int) $branchIds->first();
        }

        throw ValidationException::withMessages([$field => 'Elige la sucursal.']);
    }

    /**
     * ¿Puede cambiar el catálogo compartido (categorías)? Un usuario global, o cualquiera con el permiso
     * si el minimarket tiene una sola sucursal (su catálogo no afecta a nadie más).
     */
    protected function managesSharedCatalog(): bool
    {
        return $this->isGlobalUser() || Branch::query()->count() === 1;
    }

    /**
     * Get all branches for selects.
     * Global users get all branches; scoped users get only their branch.
     */
    protected function availableBranches()
    {
        if ($this->isGlobalUser()) {
            return Branch::orderBy('name')->get(['id', 'name']);
        }

        $branchId = $this->currentBranchId();

        if ($branchId) {
            return Branch::where('id', $branchId)->get(['id', 'name']);
        }

        return collect();
    }
}
