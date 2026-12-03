<?php

namespace App\Actions\Products;

use App\Catalog\CatalogContributions;
use App\Inventory\StockLedger;
use App\Models\Category;
use App\Models\InventoryStock;
use App\Models\Products;
use App\Models\StockMovement;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Throwable;

/**
 * Alta de producto en el catálogo del minimarket. El stock inicial entra por el kardex (movimiento "Saldo inicial"), no como un número suelto.
 */
final class CreateProduct
{
    public function __construct(
        private readonly StockLedger $ledger,
        private readonly CatalogContributions $contributions,
    ) {}

    /**
     * @param  array<string, mixed>  $data  datos validados por StoreProductRequest
     */
    public function handle(array $data, ?UploadedFile $image, int $branchId): Products
    {
        $imagePath = $image?->store('products', 'public');

        try {
            return $this->create($data, $imagePath, $branchId);
        } catch (Throwable $exception) {
            // Si el alta falla, la imagen subida no queda huérfana.
            if ($imagePath !== null) {
                Storage::disk('public')->delete($imagePath);
            }

            throw $exception;
        }
    }

    private function create(array $data, ?string $imagePath, int $branchId): Products
    {
        return DB::transaction(function () use ($data, $imagePath, $branchId): Products {
            // Los opcionales que llegan vacíos (costo, IGV, unidad, ICBPER) toman el valor por defecto de la
            // columna en vez de enviar NULL a una columna NOT NULL (antes, un 500 si no se escribía el costo).
            $product = Products::create([
                ...collect($data)->except(['stock', 'branch_id', 'barcodes', 'expected_stock'])->reject(fn (mixed $value): bool => $value === null)->all(),
                'id_categories' => $data['id_categories'] ?? Category::general()->id,
                'description' => $data['description'] ?? '',
                'image' => $imagePath,
            ]);

            // El producto entra al catálogo del minimarket y lo maneja la sucursal en la que se da de alta
            // (con su fila de stock aunque sea 0); las demás lo reciben por compra o transferencia (ADR-010).
            InventoryStock::query()->create(['branch_id' => $branchId, 'product_id' => $product->id]);
            $product->syncBarcodes($data['barcodes'] ?? []);
            if ((int) $data['stock'] > 0) {
                $this->ledger->move($product->id, $branchId, (int) $data['stock'], StockMovement::INITIAL, null, 'Alta del producto');
            }

            // Aporta el nombre al catálogo colaborativo por EAN (solo códigos comerciales válidos).
            $this->contributions->record((string) $product->code, (string) $product->name);

            return $product;
        });
    }
}
