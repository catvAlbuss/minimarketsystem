<?php

namespace App\Http\Controllers;

use App\Concerns\HasBranchScope;
use App\Models\Products;
use App\Models\StockMovement;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** Kardex: historial de movimientos de stock (Fase 2.2). */
class InventoryController extends Controller
{
    use HasBranchScope;

    public function kardex(Request $request): Response
    {
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'type' => ['nullable', 'in:'.implode(',', array_keys(StockMovement::LABELS))],
            'branch_id' => ['nullable', 'integer'],
        ]);

        $movements = StockMovement::query()
            ->with(['product:id,name,code', 'branch:id,name', 'user:id,name,lastname'])
            // Personal no global: solo su sucursal (falla cerrado si no tiene).
            ->when(! $this->isGlobalUser(), fn ($q) => $q->where('branch_id', $this->currentBranchId()))
            ->when($this->isGlobalUser() && ! empty($filters['branch_id']), fn ($q) => $q->where('branch_id', $filters['branch_id']))
            ->when(! empty($filters['type']), fn ($q) => $q->where('type', $filters['type']))
            // Búsqueda en dos pasos: primero los productos (hasta 50) y luego sus movimientos por el
            // índice (tenant_id, product_id, id). Antes era un whereHas sobre todo el kardex.
            ->when(! empty($filters['search']), fn ($q) => $q->whereIn('product_id', Products::withTrashed()
                ->search($filters['search'], includeDescription: false)->limit(50)->select('id')))
            ->latest('id')
            // Sin count(*): con millones de movimientos contar el total costaba más que la página.
            ->simplePaginate(50)
            ->withQueryString();

        return Inertia::render('inventory/Kardex', [
            'movements' => $movements,
            'types' => StockMovement::LABELS,
            'branches' => $this->availableBranches(),
            'filters' => $filters,
        ]);
    }
}
