<?php

namespace App\Http\Controllers;

use App\Concerns\HasBranchScope;
use App\Models\BuyDetail;
use Inertia\Inertia;

class BuyDetailController extends Controller
{
    use HasBranchScope;

    /**
     * Display a listing of the resource.
     */
    public function index()
    {
        $buy_details = BuyDetail::with([
            'buy.provider:id,company_name',
            'buy.user:id,name,lastname',
            'product:id,code,name',
        ])
            ->when(! $this->isGlobalUser(), fn ($query) => $query->whereHas('buy', fn ($q) => $q->where('branch_id', $this->currentBranchId())))
            ->latest()
            ->get();

        return Inertia::render('buys/show', [
            'buy_details' => $buy_details,
        ]);
    }
}
