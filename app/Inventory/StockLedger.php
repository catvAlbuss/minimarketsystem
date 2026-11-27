<?php

namespace App\Inventory;

use App\Tenancy\TenantContext;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

/**
 * Único punto del sistema que modifica el stock (Fase 2.2; por sucursal desde ADR-010).
 *
 * El saldo vive en inventory_stocks (una fila por sucursal y producto). Cada cambio, dentro de una
 * transacción y con esas filas bloqueadas: valida que ningún saldo quede negativo, actualiza el saldo y
 * registra el movimiento en el kardex con el saldo resultante, la sucursal, el documento que lo causó y
 * quién lo hizo. Así el stock de cada sucursal siempre se explica sumando sus movimientos.
 *
 * Con muchas cajas a la vez (Fase 2.4): una operación de N productos hace 4 consultas (alta de filas
 * faltantes, bloqueo, UPDATE e INSERT en lote), bloquea en orden de producto (sin interbloqueos) y con
 * FOR NO KEY UPDATE, que no choca con las claves foráneas.
 */
final class StockLedger
{
    public const LOCK = 'for no key update';

    /**
     * @param  int  $quantity  con signo: positivo entra al stock, negativo sale
     * @return int saldo resultante en la sucursal
     *
     * @throws ConflictHttpException si el stock quedaría negativo
     */
    public function move(int $productId, int $branchId, int $quantity, string $type, ?Model $reference = null, ?string $reason = null): int
    {
        return $this->moveMany($branchId, [$productId => $quantity], $type, $reference, $reason)[$productId] ?? $this->balances($branchId, [$productId])[$productId];
    }

    /**
     * Bloquea los saldos de la sucursal (en orden de producto) y los devuelve; 0 si no maneja el producto.
     * Para validar con el saldo vigente antes de mover (caja, pedido online) sin que otra operación lo
     * cambie en el medio. Debe llamarse dentro de una transacción.
     *
     * @param  list<int>  $productIds
     * @return array<int, int> product_id => saldo
     */
    public function lockBalances(int $branchId, array $productIds): array
    {
        sort($productIds);
        $balances = array_fill_keys($productIds, 0);

        DB::table('inventory_stocks')
            ->where('branch_id', $branchId)
            ->whereIn('product_id', $productIds)
            ->orderBy('product_id')
            ->lock(self::LOCK)
            ->pluck('quantity', 'product_id')
            ->each(function ($quantity, $productId) use (&$balances): void {
                $balances[(int) $productId] = (int) $quantity;
            });

        return $balances;
    }

    /**
     * Varios productos de una sucursal en una sola operación (las líneas de una venta, una compra, una
     * transferencia o una devolución).
     *
     * @param  array<int, int>  $quantities  product_id => cantidad con signo
     * @return array<int, int> product_id => saldo resultante
     *
     * @throws ConflictHttpException si algún saldo quedaría negativo (y no se aplica ninguno)
     */
    public function moveMany(int $branchId, array $quantities, string $type, ?Model $reference = null, ?string $reason = null): array
    {
        $quantities = array_filter($quantities, fn (int $quantity) => $quantity !== 0);
        if ($quantities === []) {
            return [];
        }
        ksort($quantities);

        return DB::transaction(function () use ($branchId, $quantities, $type, $reference, $reason): array {
            // Sin minimarket en el contexto falla cerrado (las inserciones directas fijan tenant_id).
            $tenantId = app(TenantContext::class)->getOrFail()->id;
            $productIds = array_keys($quantities);

            // Una entrada (compra, transferencia) puede ser la primera vez que la sucursal maneja el producto.
            $values = implode(', ', array_fill(0, count($productIds), '(?, ?, ?, 0, now(), now())'));
            DB::insert(
                "INSERT INTO inventory_stocks (tenant_id, branch_id, product_id, quantity, created_at, updated_at) VALUES {$values} ON CONFLICT (branch_id, product_id) DO NOTHING",
                array_merge(...array_map(fn (int $productId) => [$tenantId, $branchId, $productId], $productIds)),
            );

            $current = $this->lockBalances($branchId, $productIds);

            $balances = [];
            foreach ($quantities as $productId => $quantity) {
                $balances[$productId] = $current[$productId] + $quantity;
                if ($balances[$productId] < 0) {
                    $name = DB::table('products')->where('id', $productId)->value('name');

                    throw new ConflictHttpException("Stock insuficiente de «{$name}»: quedan {$current[$productId]}.");
                }
            }

            $rows = implode(', ', array_fill(0, count($balances), '(?::bigint, ?::integer)'));
            DB::update(
                "UPDATE inventory_stocks SET quantity = v.quantity, updated_at = now() FROM (VALUES {$rows}) AS v(product_id, quantity) WHERE inventory_stocks.branch_id = ? AND inventory_stocks.product_id = v.product_id",
                [...array_merge(...array_map(fn (int $id, int $quantity) => [$id, $quantity], array_keys($balances), $balances)), $branchId],
            );

            DB::table('stock_movements')->insert(array_map(fn (int $productId) => [
                'tenant_id' => $tenantId,
                'branch_id' => $branchId,
                'product_id' => $productId,
                'type' => $type,
                'quantity' => $quantities[$productId],
                'balance_after' => $balances[$productId],
                'reference_type' => $reference?->getMorphClass(),
                'reference_id' => $reference?->getKey(),
                'user_id' => auth()->id(),
                'reason' => $reason,
            ], $productIds));

            return $balances;
        });
    }

    /**
     * @param  list<int>  $productIds
     * @return array<int, int>
     */
    private function balances(int $branchId, array $productIds): array
    {
        return array_replace(array_fill_keys($productIds, 0), DB::table('inventory_stocks')
            ->where('branch_id', $branchId)->whereIn('product_id', $productIds)->pluck('quantity', 'product_id')
            ->map(fn ($quantity) => (int) $quantity)->all());
    }
}
