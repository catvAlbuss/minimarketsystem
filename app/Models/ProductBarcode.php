<?php

namespace App\Models;

use App\Tenancy\BelongsToTenant;
use App\Tenancy\FlushesTenantCache;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Código de barras adicional de un producto: otro sabor o color que se cobra igual, el pack (x6, x12) o el
 * del proveedor. «label» es el nombre corto que ve el dueño (Fresa, Pack x6).
 */
class ProductBarcode extends Model
{
    use BelongsToTenant;

    // El escaneo se resuelve desde la caché del catálogo: cambiar un código la invalida.
    use FlushesTenantCache;

    /** @var list<string> */
    public const TENANT_CACHE_AREAS = ['catalog'];

    protected $fillable = ['product_id', 'barcode', 'units_per_pack', 'label', 'price'];

    protected function casts(): array
    {
        return ['units_per_pack' => 'integer', 'price' => 'decimal:2'];
    }

    /** ¿Es un paquete (six pack, caja) con su propio precio, o un sabor/código que se cobra como 1 unidad? */
    public function isPresentation(): bool
    {
        return $this->units_per_pack > 1;
    }

    /** Nombre del paquete en la caja y el ticket: el que puso el dueño, o «Pack x6». */
    public function presentationName(): string
    {
        return filled($this->label) ? (string) $this->label : 'Pack x'.$this->units_per_pack;
    }

    /** @return BelongsTo<Products, $this> */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Products::class, 'product_id');
    }
}
