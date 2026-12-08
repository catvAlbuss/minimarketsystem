<?php

namespace App\Actions\Purchases;

use App\Models\Buy;
use App\Models\ProductBarcode;
use App\Models\Products;
use App\Support\Pricing;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * «Llegó mercadería» (docs/04 §14): la forma corta de anotar lo que entra al almacén con lo que costó.
 * Crea la compra ya recibida: sube el stock (kardex), promedia el costo de cada producto y deja anotado
 * cuánto se invirtió. Si el lote salió tan caro que la ganancia baja o se pierde, lo avisa con un precio
 * sugerido.
 */
final class ReceiveGoods
{
    /** Desde qué subida del costo se avisa (5 %). */
    private const COST_RISE_ALERT = 1.05;

    /** Ganancia que se sugiere cuando no hay una anterior con qué comparar (25 %). */
    private const DEFAULT_MARGIN = 0.25;

    public function __construct(private readonly ReceivePurchase $receivePurchase)
    {
        //
    }

    /**
     * @param  list<array{id_products: int, presentation_id?: int|null, quantity: int, cost_mode?: string|null, cost?: float|int|string|null}>  $items
     * @return array{buy: Buy, alerts: list<array<string, mixed>>}
     *
     * @throws ValidationException si una caja no es de su producto
     */
    public function handle(int $userId, int $branchId, ?int $providerId, array $items): array
    {
        return DB::transaction(function () use ($userId, $branchId, $providerId, $items): array {
            $products = Products::query()->whereIn('id', array_column($items, 'id_products'))->get()->keyBy('id');
            $presentations = ProductBarcode::query()
                ->whereIn('id', array_filter(array_column($items, 'presentation_id')))
                ->where('units_per_pack', '>', 1)
                ->get()->keyBy('id');
            // Costo promedio antes de este lote: para comparar y avisar.
            $previousCosts = $products->mapWithKeys(fn (Products $product) => [$product->id => (float) $product->cost_price]);

            $buy = Buy::create([
                'branch_id' => $branchId,
                'id_provider' => $providerId,
                'id_users' => $userId,
                'voucher_number' => 'ING-'.Str::upper(Str::ulid()),
                'date_time' => now(),
                'total' => 0,
                'payment_method' => 'cash',
                'payment_status' => 'delivered',
            ]);

            $total = 0.0;
            $lots = [];
            foreach ($items as $item) {
                $product = $products->get((int) $item['id_products']);
                $presentation = null;
                if (! empty($item['presentation_id'])) {
                    $presentation = $presentations->get((int) $item['presentation_id']);
                    if ($presentation === null || $presentation->product_id !== $product->id) {
                        throw ValidationException::withMessages(['items' => "Esa caja o paquete ya no es de «{$product->name}». Vuelve a elegir cómo llegó."]);
                    }
                }

                $packs = (int) $item['quantity'];
                $units = $packs * ($presentation?->units_per_pack ?? 1);
                $cost = isset($item['cost']) && $item['cost'] !== '' ? (float) $item['cost'] : null;
                $subTotal = round(match (true) {
                    $cost === null => (float) $product->cost_price * $units,
                    ($item['cost_mode'] ?? 'unit') === 'total' => $cost,
                    ($item['cost_mode'] ?? 'unit') === 'pack' && $presentation !== null => $cost * $packs,
                    default => $cost * $units,
                }, 2);
                $total += $subTotal;

                $buy->buyDetails()->create([
                    'id_products' => $product->id,
                    'presentation_id' => $presentation?->id,
                    'presentation_name' => $presentation?->presentationName(),
                    'presentation_units' => $presentation?->units_per_pack,
                    'quantity' => $units,
                    'unit_price' => round($subTotal / max(1, $units), 2),
                    'sub_total' => $subTotal,
                ]);

                if ($cost !== null) {
                    $lots[$product->id] = ['units' => ($lots[$product->id]['units'] ?? 0) + $units, 'cost' => ($lots[$product->id]['cost'] ?? 0) + $subTotal];
                }
            }

            $buy->update(['total' => round($total, 2)]);
            $this->receivePurchase->handle($buy);

            return ['buy' => $buy->fresh(), 'alerts' => $this->alerts($lots, $previousCosts->all())];
        });
    }

    /**
     * Lotes que salieron más caros: la ganancia por unidad baja (o se pierde). Sugiere el precio que
     * mantiene la ganancia en % que tenía el producto, redondeado a 10 céntimos hacia arriba.
     *
     * @param  array<int, array{units: int, cost: float}>  $lots
     * @param  array<int, float>  $previousCosts
     * @return list<array<string, mixed>>
     */
    private function alerts(array $lots, array $previousCosts): array
    {
        $alerts = [];
        foreach ($lots as $productId => $lot) {
            if ($lot['units'] <= 0 || $lot['cost'] <= 0) {
                continue;
            }
            $product = Products::query()->find($productId);
            $lotCost = $lot['cost'] / $lot['units'];
            $previous = $previousCosts[$productId] ?? 0.0;
            $price = Pricing::finalUnitPrice($product);
            $listPrice = (float) $product->unit_price;

            $losing = $lotCost >= $price;
            $rose = $previous > 0 && $lotCost > $previous * self::COST_RISE_ALERT;
            if (! $losing && ! $rose) {
                continue;
            }

            $margin = $previous > 0 && $listPrice > $previous ? ($listPrice - $previous) / $listPrice : self::DEFAULT_MARGIN;
            $suggested = ceil(($lotCost / (1 - $margin)) * 10) / 10;

            $alerts[] = [
                'product_id' => $product->id,
                'name' => $product->name,
                'kind' => $losing ? 'loss' : 'rise',
                'lot_unit_cost' => round($lotCost, 2),
                'previous_cost' => $previous > 0 ? round($previous, 2) : null,
                'average_cost' => round((float) $product->cost_price, 2),
                'price' => round($price, 2),
                'profit_before' => $previous > 0 ? round($price - $previous, 2) : null,
                'profit_now' => round($price - $lotCost, 2),
                'suggested_price' => $suggested > $listPrice ? round($suggested, 2) : null,
            ];
        }

        return $alerts;
    }
}
