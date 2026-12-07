<?php

namespace App\Models;

use App\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;

class BuyDetail extends Model
{
    // Pertenece a un minimarket: scope por tenant + tenant_id desde el contexto (RLS en la base).
    use BelongsToTenant;

    protected $fillable = [
        'id_buys',
        'id_products',
        // Pedido por caja (docs/04 §11): quantity sigue en unidades; esto recuerda «3 cajas x24».
        'presentation_id',
        'presentation_name',
        'presentation_units',
        'quantity',
        'unit_price',
        'sub_total',
    ];

    public function buy()
    {
        return $this->belongsTo(Buy::class, 'id_buys');
    }

    /** Cuántas cajas o paquetes se pidieron (o unidades, si se pidió por unidad). */
    public function orderedQuantity(): int
    {
        $units = (int) $this->presentation_units;

        return $units > 1 ? intdiv((int) $this->quantity, $units) : (int) $this->quantity;
    }

    public function product()
    {
        return $this->belongsTo(Products::class, 'id_products')->withTrashed();
    }
}
