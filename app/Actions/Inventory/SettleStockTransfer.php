<?php

namespace App\Actions\Inventory;

use App\Inventory\StockLedger;
use App\Models\StockMovement;
use App\Models\StockTransfer;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

/**
 * Cierra una transferencia en tránsito: al recibirla, las unidades entran al destino; al anularla,
 * vuelven al origen. La transición es atómica (fila bloqueada): dos personas recibiendo o anulando a la
 * vez no mueven el stock dos veces.
 */
final class SettleStockTransfer
{
    public function __construct(private readonly StockLedger $ledger) {}

    public function receive(StockTransfer $transfer, User $user): StockTransfer
    {
        return $this->settle($transfer, function (StockTransfer $locked) use ($user): void {
            if ($locked->toBranch()->value('state') !== 'active') {
                throw new ConflictHttpException('La sucursal de destino está desactivada: anula la transferencia para devolver la mercadería al origen.');
            }
            $this->ledger->moveMany($locked->to_branch_id, $locked->quantities(), StockMovement::TRANSFER_IN, $locked, 'Transferencia '.$locked->code);
            $locked->forceFill(['status' => StockTransfer::RECEIVED, 'received_by' => $user->id, 'received_at' => now()])->save();
        });
    }

    public function cancel(StockTransfer $transfer, User $user): StockTransfer
    {
        return $this->settle($transfer, function (StockTransfer $locked) use ($user): void {
            $this->ledger->moveMany($locked->from_branch_id, $locked->quantities(), StockMovement::TRANSFER_IN, $locked, 'Transferencia '.$locked->code.' anulada: vuelve al origen');
            $locked->forceFill(['status' => StockTransfer::CANCELLED, 'cancelled_by' => $user->id, 'cancelled_at' => now()])->save();
        });
    }

    /** @param  callable(StockTransfer): void  $apply */
    private function settle(StockTransfer $transfer, callable $apply): StockTransfer
    {
        return DB::transaction(function () use ($transfer, $apply): StockTransfer {
            $locked = StockTransfer::query()->whereKey($transfer->id)->lockForUpdate()->firstOrFail();
            if ($locked->status !== StockTransfer::SENT) {
                throw new ConflictHttpException('La transferencia ya fue '.mb_strtolower(StockTransfer::LABELS[$locked->status]).'.');
            }

            $apply($locked);

            return $locked;
        });
    }
}
