<?php

namespace App\Catalog;

use App\Models\ProductBarcode;
use App\Models\Products;
use App\Support\Barcode;
use App\Tenancy\TenantCache;

/**
 * Resuelve un código escaneado a un producto del catálogo (docs/04 §4): primero los códigos de barras
 * registrados (con su pack), luego el código principal del producto. Ambos por índice único del
 * minimarket, y cacheado por minimarket: el catálogo se invalida al editar productos o códigos.
 */
final class ProductCodeResolver
{
    public function __construct(private readonly TenantCache $cache) {}

    /** @return array{product_id: int, units_per_pack: int}|null */
    public function resolve(string $code): ?array
    {
        $raw = trim($code);
        $normalized = Barcode::normalize($raw);
        if ($raw === '' || strlen($raw) > 64) {
            return null;
        }

        return $this->cache->remember('catalog', 'scan:'.md5($raw), 300, function () use ($raw, $normalized): ?array {
            $barcode = ProductBarcode::query()->where('barcode', $normalized)
                ->whereHas('product')->first(['product_id', 'units_per_pack']);
            if ($barcode !== null) {
                return ['product_id' => $barcode->product_id, 'units_per_pack' => $barcode->units_per_pack];
            }

            $productId = Products::query()->where('code', $raw)->value('id');

            return $productId === null ? null : ['product_id' => (int) $productId, 'units_per_pack' => 1];
        });
    }
}
