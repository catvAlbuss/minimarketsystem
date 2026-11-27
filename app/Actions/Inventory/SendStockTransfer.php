<?php

namespace App\Actions\Inventory;

use App\Inventory\StockLedger;
use App\Models\StockMovement;
use App\Models\StockTransfer;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

/**
 * Envía mercadería a otra sucursal: sale del stock del origen en el acto (kardex transfer_out) y queda
 * en tránsito hasta que el destino la recibe. Si falta stock de algún producto no se envía nada.
 */
final class SendStockTransfer
{
    public function __construct(private readonly StockLedger $ledger) {}

    /**
     * @param  array<int, int>  $quantities  product_id => cantidad (> 0)
     *
     * @throws ValidationException si origen y destino coinciden
     * @throws ConflictHttpException si falta stock en el origen
     */
    public function handle(User $sender, int $fromBranchId, int $toBranchId, array $quantities, ?string $notes = null): StockTransfer
    {
        if ($fromBranchId === $toBranchId) {
            throw ValidationException::withMessages(['to_branch_id' => 'El destino debe ser otra sucursal.']);
        }

        return DB::transaction(function () use ($sender, $fromBranchId, $toBranchId, $quantities, $notes): StockTransfer {
            $transfer = StockTransfer::query()->create([
                'code' => 'TRF-'.Str::upper(Str::ulid()),
                'from_branch_id' => $fromBranchId,
                'to_branch_id' => $toBranchId,
                'status' => StockTransfer::SENT,
                'notes' => $notes,
                'sent_by' => $sender->id,
                'sent_at' => now(),
            ]);

            $transfer->items()->createMany(collect($quantities)
                ->map(fn (int $quantity, int $productId) => ['product_id' => $productId, 'quantity' => $quantity])
                ->values()->all());

            $this->ledger->moveMany(
                $fromBranchId,
                array_map(fn (int $quantity) => -$quantity, $quantities),
                StockMovement::TRANSFER_OUT,
                $transfer,
                'Transferencia '.$transfer->code,
            );

            return $transfer;
        });
    }
}
