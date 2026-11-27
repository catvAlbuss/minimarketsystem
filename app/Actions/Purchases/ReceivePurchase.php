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

            foreach ($locked->buyDetails()->with('product')->orderBy('id_products')->get() as $detail) {
                $this->ledger->move($detail->product, (int) $detail->quantity, StockMovement::PURCHASE, $locked, 'Compra '.$locked->voucher_number);
            }

            $locked->forceFill(['received_at' => now()])->save();
        });
    }
}
