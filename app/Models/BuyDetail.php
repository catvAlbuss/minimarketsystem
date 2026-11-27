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
        'quantity',
        'unit_price',
        'sub_total',
    ];

    public function buy()
    {
        return $this->belongsTo(Buy::class, 'id_buys');
    }

    public function product()
    {
        return $this->belongsTo(Products::class, 'id_products')->withTrashed();
    }
}
