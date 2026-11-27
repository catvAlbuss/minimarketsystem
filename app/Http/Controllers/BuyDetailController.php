<?php

namespace App\Http\Controllers;

use App\Concerns\HasBranchScope;
use App\Models\Buy;
use App\Models\BuyDetail;
use App\Models\Products;
use Illuminate\Http\Request;
use Inertia\Inertia;

class BuyDetailController extends Controller
{
    use HasBranchScope;

    public const PER_PAGE = 100;

    /**
     * Detalle de compras, paginado sin count(*) y con búsqueda en el servidor: un número de comprobante
     * exacto o un producto (por nombre o código). Antes se enviaban todos los detalles de la historia.
     */
    public function index(Request $request)
    {
        $search = $request->string('search')->trim()->limit(100, '')->toString();

        $buyDetails = BuyDetail::with([
            'buy.provider:id,company_name',
            'buy.user:id,name,lastname',
            'product' => fn ($q) => $q->withTrashed()->select('id', 'code', 'name'),
        ])
            ->when(! $this->isGlobalUser(), fn ($query) => $query->whereIn('id_buys', Buy::query()->where('branch_id', $this->currentBranchId())->select('id')))
            ->when($search !== '', fn ($query) => $query->where(fn ($q) => $q
                ->whereIn('id_buys', Buy::query()->where('voucher_number', $search)->select('id'))
                ->orWhereIn('id_products', Products::withTrashed()->search($search, includeDescription: false)->limit(50)->select('id'))))
            ->latest('id')
            ->simplePaginate(self::PER_PAGE)
            ->withQueryString();

        return Inertia::render('buys/show', [
            'buy_details' => $buyDetails,
            'filters' => ['search' => $search],
        ]);
    }
}
