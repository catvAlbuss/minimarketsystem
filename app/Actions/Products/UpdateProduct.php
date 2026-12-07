<?php

namespace App\Actions\Products;

use App\Inventory\StockLedger;
use App\Models\Products;
use App\Models\StockMovement;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Throwable;

/**
 * Edición de producto. Cambiar el stock desde la ficha es un ajuste de inventario que queda en el kardex.
 */
final class UpdateProduct
{
    public function __construct(private readonly StockLedger $ledger)
    {
        //
    }

    /**
     * @param  array<string, mixed>  $data  datos validados por UpdateProductRequest
     * @param  UploadedFile|null  $image  imagen nueva; sin ella se conserva la actual
     */
    public function handle(Products $product, array $data, ?UploadedFile $image, int $branchId): Products
    {
        $imagePath = $product->getRawOriginal('image'); // se conserva la ruta guardada
        $oldPath = null;
        $newPath = null;
        if ($image !== null) {
            $oldPath = $product->imagePathForDeletion();
            $imagePath = $newPath = $image->store('products', 'public');
        }

        // La imagen anterior solo se borra si los cambios se guardaron; si fallan, se borra la nueva
        // (antes la anterior se perdía y la nueva quedaba huérfana).
        try {
            $this->save($product, $data, $imagePath, $branchId);
        } catch (Throwable $exception) {
            if ($newPath !== null) {
                Storage::disk('public')->delete($newPath);
            }

            throw $exception;
        }

        if ($oldPath !== null) {
            Storage::disk('public')->delete($oldPath);
        }

        return $product;
    }

    private function save(Products $product, array $data, ?string $imagePath, int $branchId): void
    {
        DB::transaction(function () use ($product, $data, $imagePath, $branchId): void {
            $product->update([
                'id_categories' => $data['id_categories'] ?? $product->id_categories,
                'code' => $data['code'] ?? $product->code,
                'name' => $data['name'],
                'description' => $data['description'] ?? '',
                'image' => $imagePath,
                'unit_price' => $data['unit_price'],
                'higher_price' => $data['higher_price'],
                // Opcional: si no llega, se conserva; si llega vacía, se borra.
                'expiration_date' => array_key_exists('expiration_date', $data) ? $data['expiration_date'] : $product->expiration_date,
                'promotion_discount' => $data['promotion_discount'],
                'state' => $data['state'],
                'cost_price' => $data['cost_price'] ?? $product->cost_price,
                'tax_affectation' => $data['tax_affectation'] ?? $product->tax_affectation,
                'unit_code' => $data['unit_code'] ?? $product->unit_code,
                'icbper' => $data['icbper'] ?? $product->icbper,
                'is_alcoholic' => $data['is_alcoholic'] ?? $product->is_alcoholic,
                'low_stock_at' => $data['low_stock_at'] ?? $product->low_stock_at,
            ]);
            if (array_key_exists('barcodes', $data)) {
                $product->syncBarcodes($data['barcodes'] ?? []);
            }

            // Cambiar el stock desde la ficha es un ajuste de inventario: queda en el kardex con quién lo
            // hizo (antes se sobrescribía sin rastro). Se calcula contra el saldo actual, bajo bloqueo.
            // El stock de la ficha es el de la sucursal en la que se opera (ADR-010).
            $current = $this->ledger->lockBalances($branchId, [$product->id])[$product->id];
            $expected = isset($data['expected_stock']) ? (int) $data['expected_stock'] : null;
            if ($expected !== null && (int) $data['stock'] === $expected) {
                return; // el stock no se tocó en la ficha: no hay ajuste
            }
            if ($expected !== null && $expected !== $current) {
                throw new ConflictHttpException("El stock cambió mientras editabas (ahora hay {$current}). Vuelve a abrir la ficha y ajusta de nuevo.");
            }
            $delta = (int) $data['stock'] - $current;
            if ($delta !== 0) {
                $this->ledger->move($product->id, $branchId, $delta, StockMovement::ADJUSTMENT, null, 'Ajuste desde la ficha del producto');
            }
        });
    }
}
