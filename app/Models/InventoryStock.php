<?php

namespace App\Models;

use App\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Saldo de un producto en una sucursal (ADR-010). Solo App\Inventory\StockLedger lo modifica: cada
 * cambio deja su movimiento en el kardex.
 */
class InventoryStock extends Model
{
    use BelongsToTenant;

    protected $fillable = ['branch_id', 'product_id'];

    protected function casts(): array
    {
        return ['quantity' => 'integer'];
    }

    /** @return BelongsTo<Branch, $this> */
    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    /** @return BelongsTo<Products, $this> */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Products::class, 'product_id')->withTrashed();
    }
}
