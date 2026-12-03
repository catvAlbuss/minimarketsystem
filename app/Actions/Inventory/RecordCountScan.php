<?php

namespace App\Actions\Inventory;

use App\Models\InventoryCount;
use App\Models\InventoryCountLine;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

/**
 * Registra lo contado de un producto en un conteo abierto (docs/04 §8). Varias personas escanean a la vez:
 * la suma es atómica en la base (ON CONFLICT … counted + n), nunca "leer, sumar y guardar".
 *
 * Guarda además el stock del sistema en ese momento: si después se vende, al aplicar no aparece como
 * faltante (se ajusta solo la diferencia entre lo contado y lo que había al contarlo).
 */
final class RecordCountScan
{
    /**
     * @param  int|null  $add  unidades a sumar
     * @param  int|null  $set  total exacto (corrección); uno de los dos
     */
    public function handle(InventoryCount $count, int $productId, ?int $add = null, ?int $set = null): InventoryCountLine
    {
        return DB::transaction(function () use ($count, $productId, $add, $set): InventoryCountLine {
            // Comparte el bloqueo con "aplicar": no entra un escaneo a un conteo que se está cerrando.
            $status = DB::table('inventory_counts')->where('id', $count->id)->lock('for share')->value('status');
            if ($status !== InventoryCount::OPEN) {
                throw new ConflictHttpException('Este conteo ya se cerró. Actualiza la página.');
            }

            $system = (int) DB::table('inventory_stocks')->where('branch_id', $count->branch_id)->where('product_id', $productId)->value('quantity');
            $counted = max(0, $set ?? (int) $add);
            $onConflict = $set !== null ? 'EXCLUDED.counted' : 'inventory_count_lines.counted + EXCLUDED.counted';

            DB::statement(<<<SQL
                INSERT INTO inventory_count_lines (inventory_count_id, product_id, counted, system_at_scan, counted_by, created_at, updated_at)
                VALUES (?, ?, ?, ?, ?, now(), now())
                ON CONFLICT (inventory_count_id, product_id) DO UPDATE
                SET counted = {$onConflict}, system_at_scan = EXCLUDED.system_at_scan,
                    counted_by = EXCLUDED.counted_by, updated_at = now()
                SQL, [$count->id, $productId, $counted, $system, auth()->id()]);

            return InventoryCountLine::query()->where('inventory_count_id', $count->id)->where('product_id', $productId)->sole();
        });
    }
}
