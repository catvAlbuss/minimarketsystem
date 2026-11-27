<?php

namespace App\Http\Controllers;

use App\Concerns\HasBranchScope;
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
            ->when(! empty($filters['search']), fn ($q) => $q->whereHas('product', fn ($p) => $p->withTrashed()
                ->where(fn ($s) => $s->where('name', 'ilike', '%'.$filters['search'].'%')->orWhere('code', 'ilike', '%'.$filters['search'].'%'))))
            ->latest('id')
            ->paginate(50)
            ->withQueryString();

        return Inertia::render('inventory/Kardex', [
            'movements' => $movements,
            'types' => StockMovement::LABELS,
            'branches' => $this->availableBranches(),
            'filters' => $filters,
        ]);
    }
}
