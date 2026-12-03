<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Nombre, marca e imagen públicos de un EAN (Open Food Facts), compartidos por todos los minimarkets para
 * autocompletar el alta. Nunca guarda precios, stock ni datos de un minimarket. Sin tenant.
 */
class GlobalProduct extends Model
{
    public $timestamps = false;

    public $incrementing = false;

    protected $primaryKey = 'ean';

    protected $keyType = 'string';

    protected $fillable = ['ean', 'name', 'brand', 'quantity', 'image_url', 'source', 'fetched_at'];

    protected function casts(): array
    {
        return ['fetched_at' => 'datetime'];
    }
}
