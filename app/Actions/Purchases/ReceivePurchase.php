<?php

namespace App\Actions\Purchases;

use App\Inventory\StockLedger;
use App\Models\Buy;
use App\Models\InventoryStock;
use App\Models\Products;
use App\Models\StockMovement;
use Illuminate\Support\Facades\DB;

/**
 * Recibe la mercadería de una compra: actualiza el costo promedio de cada producto y suma su stock al
 * kardex una sola vez (antes marcar una compra como entregada no sumaba nada al inventario).
 */
final class ReceivePurchase
{
    public function __construct(private readonly StockLedger $ledger)
    {
        //
    }

    /**
     * Costo promedio ponderado del catálogo: (stock total × costo actual + unidades compradas × costo de
     * compra) / stock resultante. Se calcula antes de sumar el stock, con las filas del producto bloqueadas.
     */
    private function updateAverageCosts(Buy $buy): void
    {
        // El costo sale del subtotal de la línea: en una caja x24 a S/ 25 el costo por unidad (1.0417) no
        // cabe en unit_price con 2 decimales, pero el subtotal es exacto. En las líneas por unidad es igual
        // a cantidad × costo, como antes.
        $lines = $buy->buyDetails()->where('sub_total', '>', 0)
            ->groupBy('id_products')
            ->get(['id_products', DB::raw('SUM(quantity) AS quantity'), DB::raw('SUM(sub_total) AS cost')]);

        foreach ($lines as $line) {
            $product = Products::withTrashed()->whereKey($line->id_products)->lock(StockLedger::LOCK)->first();
            if ($product === null) {
                continue;
            }
            $onHand = max(0, (int) InventoryStock::query()->where('product_id', $product->id)->sum('quantity'));
            $quantity = (int) $line->quantity;
            $average = ($onHand * (float) $product->cost_price + (float) $line->cost) / max(1, $onHand + $quantity);
            $product->forceFill(['cost_price' => round($average, 4)])->saveQuietly();
        }
    }

    public function handle(Buy $buy): void
    {
        DB::transaction(function () use ($buy): void {
            $locked = Buy::query()->whereKey($buy->id)->lockForUpdate()->firstOrFail();
            if ($locked->received_at !== null) {
                return;
            }

            $this->updateAverageCosts($locked);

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
