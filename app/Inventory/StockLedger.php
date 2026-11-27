<?php

namespace App\Inventory;

use App\Models\Products;
use App\Tenancy\TenantContext;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

/**
 * Único punto del sistema que modifica el stock (Fase 2.2).
 *
 * Cada cambio, dentro de una transacción y con las filas de producto bloqueadas: valida que ningún
 * saldo quede negativo, actualiza products.stock y registra el movimiento en el kardex con el saldo
 * resultante, el documento que lo causó (venta, compra…) y quién lo hizo. Así products.stock siempre
 * se puede explicar sumando sus movimientos.
 *
 * Con muchas cajas vendiendo a la vez (Fase 2.4), las filas de los productos más vendidos son el
 * cuello de botella: una venta de N líneas hace 3 consultas en total (bloqueo, UPDATE y INSERT en
 * lote) en lugar de unas 5 por línea, y el bloqueo es FOR NO KEY UPDATE, que no choca con las claves
 * foráneas (insertar una línea de compra o una promoción que apunta al producto no espera a la caja).
 * Los productos se bloquean siempre en orden de id: dos ventas con los mismos productos no se
 * interbloquean.
 */
final class StockLedger
{
    public const LOCK = 'for no key update';

    /**
     * @param  int  $quantity  con signo: positivo entra al stock, negativo sale
     *
     * @throws ConflictHttpException si el stock quedaría negativo
     */
    public function move(Products $product, int $quantity, string $type, ?Model $reference = null, ?string $reason = null): void
    {
        $balances = $this->moveMany([$product->getKey() => $quantity], $type, $reference, $reason);
        $product->setAttribute('stock', $balances[$product->getKey()]);
    }

    /**
     * Varios productos en una sola operación (las líneas de una venta, una compra o una devolución).
     *
     * @param  array<int, int>  $quantities  product_id => cantidad con signo
     * @return array<int, int> product_id => saldo resultante
     *
     * @throws ConflictHttpException si algún stock quedaría negativo (y no se aplica ninguno)
     */
    public function moveMany(array $quantities, string $type, ?Model $reference = null, ?string $reason = null): array
    {
        $quantities = array_filter($quantities, fn (int $quantity) => $quantity !== 0);
        if ($quantities === []) {
            return [];
        }
        ksort($quantities);

        return DB::transaction(function () use ($quantities, $type, $reference, $reason): array {
            // Saldo leído bajo el bloqueo (reentrante si el llamador ya lo tomó), no el de los objetos en memoria.
            $locked = Products::withTrashed()
                ->leftJoin('categories', 'categories.id', '=', 'products.id_categories')
                ->whereIn('products.id', array_keys($quantities))
                ->orderBy('products.id')
                ->lock(self::LOCK.' of products')
                ->get(['products.id', 'products.name', 'products.stock', 'categories.id_branches'])
                ->keyBy('id');

            $balances = [];
            foreach ($quantities as $productId => $quantity) {
                $product = $locked->get($productId) ?? throw new ConflictHttpException('Uno de los productos ya no existe.');
                $balances[$productId] = (int) $product->stock + $quantity;

                if ($balances[$productId] < 0) {
                    throw new ConflictHttpException("Stock insuficiente de «{$product->name}»: quedan {$product->stock}.");
                }
            }

            $values = implode(', ', array_fill(0, count($balances), '(?::bigint, ?::integer)'));
            DB::update(
                "UPDATE products SET stock = v.stock, updated_at = now() FROM (VALUES {$values}) AS v(id, stock) WHERE products.id = v.id",
                array_merge(...array_map(fn (int $id, int $stock) => [$id, $stock], array_keys($balances), $balances)),
            );

            // Inserción directa en lote: el minimarket se fija explícito (sin contexto, falla cerrado).
            $tenantId = app(TenantContext::class)->getOrFail()->id;
            DB::table('stock_movements')->insert(array_map(fn (int $productId) => [
                'tenant_id' => $tenantId,
                'branch_id' => $locked[$productId]->id_branches,
                'product_id' => $productId,
                'type' => $type,
                'quantity' => $quantities[$productId],
                'balance_after' => $balances[$productId],
                'reference_type' => $reference?->getMorphClass(),
                'reference_id' => $reference?->getKey(),
                'user_id' => auth()->id(),
                'reason' => $reason,
            ], array_keys($quantities)));

            return $balances;
        });
    }
}
