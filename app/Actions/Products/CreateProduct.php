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
 * Alta de producto. El stock inicial entra por el kardex (movimiento "Saldo inicial"), no como un número suelto.
 */
final class CreateProduct
{
    public function __construct(private readonly StockLedger $ledger)
    {
        //
    }

    /**
     * @param  array<string, mixed>  $data  datos validados por StoreProductRequest
     */
    public function handle(array $data, ?UploadedFile $image): Products
    {
        $imagePath = $image?->store('products', 'public');

        try {
            return $this->create($data, $imagePath);
        } catch (Throwable $exception) {
            // Si el alta falla, la imagen subida no queda huérfana.
            if ($imagePath !== null) {
                Storage::disk('public')->delete($imagePath);
            }

            throw $exception;
        }
    }

    private function create(array $data, ?string $imagePath): Products
    {
        return DB::transaction(function () use ($data, $imagePath): Products {
            $product = Products::create([
                ...$data,
                'stock' => 0,
                'image' => $imagePath,
            ]);

            if ((int) $data['stock'] > 0) {
                $this->ledger->move($product, (int) $data['stock'], StockMovement::INITIAL, null, 'Alta del producto');
            }

            return $product;
        });
    }
}
