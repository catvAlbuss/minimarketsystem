<?php

namespace App\Actions\Purchases;

use App\Inventory\StockLedger;
use App\Models\Buy;
use App\Models\StockMovement;
use Illuminate\Support\Facades\DB;

/**
 * Recibe la mercadería de una compra: suma el stock de cada línea al kardex una sola vez
 * (antes marcar una compra como entregada no sumaba nada al inventario).
 */
final class ReceivePurchase
{
    public function __construct(private readonly StockLedger $ledger)
    {
        //
    }

    public function handle(Buy $buy): void
    {
        DB::transaction(function () use ($buy): void {
            $locked = Buy::query()->whereKey($buy->id)->lockForUpdate()->firstOrFail();
            if ($locked->received_at !== null) {
                return;
            }

            $this->ledger->moveMany(
                (int) $locked->branch_id,
                $locked->buyDetails()->groupBy('id_products')->selectRaw('id_products, SUM(quantity) AS quantity')
                    ->pluck('quantity', 'id_products')->map(fn ($quantity) => (int) $quantity)->all(),
                StockMovement::PURCHASE,
                $locked,
                'Compra '.$locked->voucher_number,
            );

            $locked->forceFill(['received_at' => now()])->save();
        });
    }
}
