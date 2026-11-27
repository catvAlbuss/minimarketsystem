<?php

namespace App\Models;

use App\Tenancy\BelongsToTenant;
use App\Tenancy\FlushesTenantCache;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Código de barras adicional de un producto (EAN de la unidad, del pack, del proveedor). */
class ProductBarcode extends Model
{
    use BelongsToTenant;

    // El escaneo se resuelve desde la caché del catálogo: cambiar un código la invalida.
    use FlushesTenantCache;

    /** @var list<string> */
    public const TENANT_CACHE_AREAS = ['catalog'];

    protected $fillable = ['product_id', 'barcode', 'units_per_pack'];

    protected function casts(): array
    {
        return ['units_per_pack' => 'integer'];
    }

    /** @return BelongsTo<Products, $this> */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Products::class, 'product_id');
    }
}
