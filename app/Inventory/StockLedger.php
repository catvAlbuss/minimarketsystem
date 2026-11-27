<?php

namespace App\Inventory;

use App\Models\Products;
use App\Models\StockMovement;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

/**
 * Único punto del sistema que modifica el stock (Fase 2.2).
 *
 * Cada cambio, dentro de una transacción y con la fila del producto bloqueada: valida que el saldo no
 * quede negativo, actualiza products.stock y registra el movimiento en el kardex con el saldo resultante,
 * el documento que lo causó (venta, compra…) y quién lo hizo. Así products.stock siempre se puede
 * explicar sumando sus movimientos.
 */
final class StockLedger
{
    /**
     * @param  int  $quantity  con signo: positivo entra al stock, negativo sale
     *
     * @throws ConflictHttpException si el stock quedaría negativo
     */
    public function move(Products $product, int $quantity, string $type, ?Model $reference = null, ?string $reason = null): StockMovement
    {
        return DB::transaction(function () use ($product, $quantity, $type, $reference, $reason): StockMovement {
            // Bloqueo (reentrante si el llamador ya lo tomó) y saldo leído bajo el bloqueo, no el del objeto en memoria.
            $locked = Products::withTrashed()->with('category')->whereKey($product->getKey())->lockForUpdate()->firstOrFail();
            $balance = (int) $locked->stock + $quantity;

            if ($balance < 0) {
                throw new ConflictHttpException("Stock insuficiente de «{$locked->name}»: quedan {$locked->stock}.");
            }

            $locked->forceFill(['stock' => $balance])->saveQuietly();
            $product->setAttribute('stock', $balance);

            return StockMovement::query()->create([
                'branch_id' => $locked->category?->id_branches,
                'product_id' => $locked->id,
                'type' => $type,
                'quantity' => $quantity,
                'balance_after' => $balance,
                'reference_type' => $reference?->getMorphClass(),
                'reference_id' => $reference?->getKey(),
                'user_id' => auth()->id(),
                'reason' => $reason,
            ]);
        });
    }
}
