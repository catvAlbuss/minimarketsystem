<?php

namespace App\Actions\Products;

use App\Inventory\StockLedger;
use App\Models\Products;
use App\Models\StockMovement;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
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
    public function handle(Products $product, array $data, ?UploadedFile $image): Products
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
            $this->save($product, $data, $imagePath);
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

    private function save(Products $product, array $data, ?string $imagePath): void
    {
        DB::transaction(function () use ($product, $data, $imagePath): void {
            $product->update([
                'id_categories' => $data['id_categories'],
                'code' => $data['code'] ?? $product->code,
                'name' => $data['name'],
                'description' => $data['description'],
                'image' => $imagePath,
                'unit_price' => $data['unit_price'],
                'higher_price' => $data['higher_price'],
                'expiration_date' => $data['expiration_date'],
                'promotion_discount' => $data['promotion_discount'],
                'state' => $data['state'],
            ]);

            // Cambiar el stock desde la ficha es un ajuste de inventario: queda en el kardex con quién lo
            // hizo (antes se sobrescribía sin rastro). Se calcula contra el saldo actual, bajo bloqueo.
            $current = (int) Products::query()->whereKey($product->id)->lock(StockLedger::LOCK)->value('stock');
            $delta = (int) $data['stock'] - $current;
            if ($delta !== 0) {
                $this->ledger->move($product, $delta, StockMovement::ADJUSTMENT, null, 'Ajuste desde la ficha del producto');
            }
        });
    }
}
