<?php

namespace App\Actions\Inventory;

use App\Inventory\StockLedger;
use App\Models\InventoryCount;
use App\Models\StockMovement;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

/**
 * Cierra un conteo y lleva el stock de la sucursal a lo contado (docs/04 §8). Cada diferencia entra al
 * kardex como ajuste con referencia al conteo.
 *
 * Diferencia de un producto = contado − stock del sistema cuando se contó. Se suma al stock actual, así lo
 * vendido mientras se contaba no se vuelve a descontar. Nunca deja un saldo negativo.
 * Los no contados se dejan como están, o se ponen en 0 si así se elige (conteo de toda la tienda).
 */
final class ApplyInventoryCount
{
    private const CHUNK = 500;

    public function __construct(private readonly StockLedger $ledger) {}

    /** @return int productos ajustados */
    public function handle(InventoryCount $count, bool $zeroUncounted): int
    {
        return DB::transaction(function () use ($count, $zeroUncounted): int {
            $locked = InventoryCount::query()->whereKey($count->id)->lockForUpdate()->firstOrFail();
            if (! $locked->isOpen()) {
                throw new ConflictHttpException('Este conteo ya se cerró.');
            }

            $lines = DB::table('inventory_count_lines')->where('inventory_count_id', $count->id)
                ->get(['product_id', 'counted', 'system_at_scan'])->keyBy('product_id');

            $uncounted = $zeroUncounted
                ? DB::table('inventory_stocks')->where('branch_id', $count->branch_id)->where('quantity', '>', 0)
                    ->whereNotIn('product_id', $lines->keys())->pluck('product_id')->map(fn ($id) => (int) $id)->all()
                : [];

            $adjusted = 0;
            foreach (array_chunk([...$lines->keys()->map(fn ($id) => (int) $id)->all(), ...$uncounted], self::CHUNK) as $productIds) {
                $current = $this->ledger->lockBalances($count->branch_id, $productIds);
                $moves = [];
                foreach ($productIds as $productId) {
                    $line = $lines->get($productId);
                    $target = $line === null ? 0 : max(0, $current[$productId] + (int) $line->counted - (int) $line->system_at_scan);
                    $moves[$productId] = $target - $current[$productId];
                }

                $adjusted += count($this->ledger->moveMany($count->branch_id, $moves, StockMovement::ADJUSTMENT, $locked, "Conteo de inventario #{$locked->id}"));
            }

            $locked->update([
                'status' => InventoryCount::APPLIED,
                'closed_by' => auth()->id(),
                'closed_at' => now(),
                'adjusted_products' => $adjusted,
            ]);

            return $adjusted;
        });
    }
}
