<?php

namespace App\Actions\Sales;

use App\Inventory\StockLedger;
use App\Models\CashSession;
use App\Models\ProductBarcode;
use App\Models\Products;
use App\Models\Sale;
use App\Models\SaleDetail;
use App\Models\StockMovement;
use App\Models\User;
use App\Support\AlcoholRules;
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
        // Mismo producto (y misma presentación) en varias líneas: se suma antes de validar el stock.
        // Una línea es «unidad» (presentation_id vacío) o un paquete: six pack, caja (docs/04 §11).
        /** @var Collection<string, array{product_id: int, presentation_id: int|null, quantity: int}> $requested */
        $requested = collect($data['items'])
            ->groupBy(fn (array $item): string => $item['id'].':'.($item['presentation_id'] ?? 0))
            ->map(fn (Collection $lines): array => [
                'product_id' => (int) $lines->first()['id'],
                'presentation_id' => isset($lines->first()['presentation_id']) ? (int) $lines->first()['presentation_id'] : null,
                'quantity' => (int) $lines->sum('quantity'),
            ]);
        $productIdList = $requested->pluck('product_id')->unique()->values();

        return DB::transaction(function () use ($seller, $data, $requested, $productIdList): Sale {
            // La venta es de la sucursal de quien vende; un usuario global elige en cuál (S-H7, ADR-010).
            $branchId = $seller->isGlobalRole() ? (int) ($data['branch_id'] ?? 0) : (int) $seller->scopedBranchId();
            if ($branchId === 0) {
                throw ValidationException::withMessages(['branch_id' => 'Elige la sucursal en la que se vende.']);
            }
            abort_unless($seller->canAccessBranch($branchId), 403, 'No puedes vender en otra sucursal.');

            $products = Products::query()->whereIn('id', $productIdList)->get()->keyBy('id');
            if ($products->count() !== $productIdList->count()) {
                throw ValidationException::withMessages(['items' => 'Uno de los productos ya no existe.']);
            }
            // Bebidas alcohólicas: horario del distrito y ley seca (docs/04 §12). Sin reglas, no cambia nada.
            AlcoholRules::current()->ensureCanSell($products);

            // El paquete tiene que ser de ese producto (el precio y las unidades salen de aquí, no del navegador).
            $presentations = ProductBarcode::query()
                ->whereIn('id', $requested->pluck('presentation_id')->filter()->unique())
                ->where('units_per_pack', '>', 1)
                ->get()->keyBy('id');

            // Saldos de la sucursal bloqueados en orden de producto (mismo orden que la tienda online:
            // sin deadlocks). Un producto que la sucursal no maneja no se vende en ella.
            $productIds = $productIdList->map(fn ($id) => (int) $id)->all();
            $stock = $this->ledger->lockBalances($branchId, $productIds);
            $carried = Products::query()->whereIn('id', $productIds)->carriedBy($branchId)->pluck('id')->all();

            $lines = [];
            $unitsByProduct = [];
            $subtotal = 0.0;
            foreach ($requested as $item) {
                $product = $products->get($item['product_id']);
                $presentation = null;
                if ($item['presentation_id'] !== null) {
                    $presentation = $presentations->get($item['presentation_id']);
                    if ($presentation === null || $presentation->product_id !== $product->id) {
                        throw ValidationException::withMessages(['items' => "Ese paquete ya no se vende para «{$product->name}». Vuelve a agregarlo."]);
                    }
                }

                if ($product->state !== 'active') {
                    throw ValidationException::withMessages(['items' => "«{$product->name}» está desactivado."]);
                }

                if (! in_array($product->id, $carried, true)) {
                    throw ValidationException::withMessages(['items' => "«{$product->name}» no se vende en esta sucursal."]);
                }

                // Stock en unidades: un six pack descuenta 6.
                $units = $item['quantity'] * ($presentation?->units_per_pack ?? 1);
                $unitsByProduct[$product->id] = ($unitsByProduct[$product->id] ?? 0) + $units;

                // Antes el stock podía quedar en negativo: dos cajas (o caja y web) vendiendo la última unidad.
                if ($stock[$product->id] < $unitsByProduct[$product->id]) {
                    throw new ConflictHttpException("Stock insuficiente de «{$product->name}»: quedan {$stock[$product->id]}.");
                }

                $itemPrice = $presentation === null ? Pricing::finalUnitPrice($product) : Pricing::presentationPrice($product, $presentation);
                $lineTotal = round($itemPrice * $item['quantity'], 2);
                $lines[] = [
                    'product' => $product,
                    'presentation' => $presentation,
                    // En unidades: el kardex, las anulaciones y los reportes cuentan unidades.
                    'quantity' => $units,
                    // Descuento por unidad frente al precio de lista (promoción o precio del paquete).
                    'discount' => max(0.0, round((float) $product->unit_price - $lineTotal / $units, 2)),
                    'sub_total' => $lineTotal,
                ];
                $subtotal += $lineTotal;
            }

            $deliveryType = $data['delivery_type'] ?? 'store';
            $deliveryDistance = $deliveryType === 'delivery' ? (float) $data['delivery_distance'] : null;
            $deliveryFee = $deliveryDistance === null
                ? 0.0
                : round(config('storefront.delivery.base_fee') + $deliveryDistance * config('storefront.delivery.fee_per_km'), 2);

            $total = round($subtotal + $deliveryFee, 2);
            $payments = $this->splitPayments($data['payments'] ?? null, $total);

            $sale = Sale::create([
                'branch_id' => $branchId,
                // Turno de caja abierto del cajero en esta sucursal: la venta entra en su arqueo.
                'cash_session_id' => CashSession::openFor($seller, $branchId)?->id,
                'id_customers' => $data['id_customers'],
                'id_users' => $seller->id,
                'voucher_number' => 'VNT-'.Str::upper(Str::ulid()),
                'igv' => Pricing::IGV_RATE,
                'total' => $total,
                // Dividido: el medio principal es el de mayor monto; el detalle va en payments.
                'payment_method' => $payments === null
                    ? $data['payment_method']
                    : collect($payments)->sortByDesc('amount')->first()['method'],
                'payments' => $payments,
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
                array_map(fn (int $units): int => -$units, $unitsByProduct),
                StockMovement::SALE,
                $sale,
            );

            return $sale;
        });
    }

    /**
     * Partes de un pago dividido (docs/04 §16). Tienen que sumar el total que calculó el servidor: si
     * no, la caja no cuadraría.
     *
     * @param  list<array{method: string, amount: float|int|string}>|null  $payments
     * @return list<array{method: string, amount: float}>|null
     *
     * @throws ValidationException si las partes no suman el total
     */
    private function splitPayments(?array $payments, float $total): ?array
    {
        if (blank($payments)) {
            return null;
        }

        $parts = array_map(fn (array $part): array => [
            'method' => $part['method'],
            'amount' => round((float) $part['amount'], 2),
        ], array_values($payments));
        $paid = round(array_sum(array_column($parts, 'amount')), 2);

        if ($paid !== round($total, 2)) {
            throw ValidationException::withMessages([
                'payments' => 'Los pagos suman S/ '.number_format($paid, 2).' y la venta es de S/ '.number_format($total, 2).'. Revisa los montos.',
            ]);
        }

        return $parts;
    }
}
