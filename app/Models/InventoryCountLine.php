<?php

namespace App\Models;

use App\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Unidades contadas de un producto en un conteo, y el stock del sistema en su último escaneo. */
class InventoryCountLine extends Model
{
    use BelongsToTenant;

    protected $fillable = ['inventory_count_id', 'product_id', 'counted', 'system_at_scan', 'counted_by'];

    protected function casts(): array
    {
        return ['counted' => 'integer', 'system_at_scan' => 'integer'];
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Products::class, 'product_id')->withTrashed();
    }
}
