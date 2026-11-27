<?php

namespace App\Actions\Sales;

use App\Inventory\StockLedger;
use App\Models\CashSession;
use App\Models\Products;
use App\Models\Sale;
use App\Models\SaleDetail;
use App\Models\StockMovement;
use App\Models\User;
use App\Support\Pricing;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

/**
 * Venta en caja (POS). La tienda física y la online venden del MISMO inventario de la sucursal: ambas
 * bloquean sus saldos en el mismo orden y validan el stock dentro de la transacción.
 *
 * Precios, totales y tarifa de delivery se calculan aquí; lo que envía el navegador (price_unit,
 * total, delivery_fee) se ignora (S-H1). Precio = App\Support\Pricing: IGV incluido y la misma
 * promoción que la tienda online.
 */
final class CreatePosSale
{
    public function __construct(private readonly StockLedger $ledger)
    {
        //
    }

    /**
     * @param  array<string, mixed>  $data  datos validados por StorePosSaleRequest
     *
     * @throws ValidationException si un producto no existe, está desactivado o es de otra sucursal
     * @throws ConflictHttpException si no hay stock suficiente
     */
    public function handle(User $seller, array $data): Sale
    {
        // Mismo producto escaneado en varias líneas: se suma antes de validar el stock.
        /** @var Collection<int|string, int> $quantities */
        $quantities = collect($data['items'])
            ->groupBy('id')
            ->map(fn ($lines) => (int) $lines->sum('quantity'));

        return DB::transaction(function () use ($seller, $data, $quantities): Sale {
            // La venta es de la sucursal de quien vende; un usuario global elige en cuál (S-H7, ADR-010).
            $branchId = $seller->isGlobalRole() ? (int) ($data['branch_id'] ?? 0) : (int) $seller->scopedBranchId();
            if ($branchId === 0) {
                throw ValidationException::withMessages(['branch_id' => 'Elige la sucursal en la que se vende.']);
            }
            abort_unless($seller->canAccessBranch($branchId), 403, 'No puedes vender en otra sucursal.');

            $products = Products::query()->whereIn('id', $quantities->keys())->get()->keyBy('id');
            if ($products->count() !== $quantities->count()) {
                throw ValidationException::withMessages(['items' => 'Uno de los productos ya no existe.']);
            }

            // Saldos de la sucursal bloqueados en orden de producto (mismo orden que la tienda online:
            // sin deadlocks). Un producto que la sucursal no maneja no se vende en ella.
            $productIds = $quantities->keys()->map(fn ($id) => (int) $id)->all();
            $stock = $this->ledger->lockBalances($branchId, $productIds);
            $carried = Products::query()->whereIn('id', $productIds)->carriedBy($branchId)->pluck('id')->all();

            $lines = [];
            $subtotal = 0.0;
            foreach ($quantities as $productId => $quantity) {
                $product = $products->get($productId);

                if ($product->state !== 'active') {
                    throw ValidationException::withMessages(['items' => "«{$product->name}» está desactivado."]);
                }

                if (! in_array((int) $productId, $carried, true)) {
                    throw ValidationException::withMessages(['items' => "«{$product->name}» no se vende en esta sucursal."]);
                }

                // Antes el stock podía quedar en negativo: dos cajas (o caja y web) vendiendo la última unidad.
                if ($stock[$productId] < $quantity) {
                    throw new ConflictHttpException("Stock insuficiente de «{$product->name}»: quedan {$stock[$productId]}.");
                }

                $unitPrice = Pricing::finalUnitPrice($product);
                $lineTotal = round($unitPrice * $quantity, 2);
                $lines[] = [
                    'product' => $product,
                    'quantity' => $quantity,
                    'discount' => round((float) $product->unit_price - $unitPrice, 2),
                    'sub_total' => $lineTotal,
                ];
                $subtotal += $lineTotal;
            }

            $deliveryType = $data['delivery_type'] ?? 'store';
            $deliveryDistance = $deliveryType === 'delivery' ? (float) $data['delivery_distance'] : null;
            $deliveryFee = $deliveryDistance === null
                ? 0.0
                : round(config('storefront.delivery.base_fee') + $deliveryDistance * config('storefront.delivery.fee_per_km'), 2);

            $sale = Sale::create([
                'branch_id' => $branchId,
                // Turno de caja abierto del cajero en esta sucursal: la venta entra en su arqueo.
                'cash_session_id' => CashSession::openFor($seller, $branchId)?->id,
                'id_customers' => $data['id_customers'],
                'id_users' => $seller->id,
                'voucher_number' => 'VNT-'.Str::upper(Str::ulid()),
                'igv' => Pricing::IGV_RATE,
                'total' => round($subtotal + $deliveryFee, 2),
                'payment_method' => $data['payment_method'],
                'voucher' => $data['voucher'],
                'document' => $data['document'] ?? null,
                'date_time' => now(),
                'status' => 'completed',
                'customer_lat' => $data['customer_lat'] ?? null,
                'customer_lng' => $data['customer_lng'] ?? null,
                'customer_address' => $data['customer_address'] ?? null,
                'delivery_type' => $deliveryType,
                'delivery_distance' => $deliveryDistance,
                'delivery_fee' => $deliveryFee,
            ]);

            // Líneas y stock en lote: menos idas y vueltas con las filas de producto bloqueadas.
            SaleDetail::insertLines($sale, $lines);
            $this->ledger->moveMany(
                $branchId,
                collect($lines)->mapWithKeys(fn (array $line) => [$line['product']->id => -$line['quantity']])->all(),
                StockMovement::SALE,
                $sale,
            );

            return $sale;
        });
    }
}
