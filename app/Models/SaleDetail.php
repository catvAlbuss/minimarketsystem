<?php

namespace App\Models;

use App\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;

class SaleDetail extends Model
{
    // Pertenece a un minimarket: scope por tenant + tenant_id desde el contexto (RLS en la base).
    use BelongsToTenant;

    protected $fillable = [
        'id_sales',
        'id_products',
        'quantity',
        'discount',
        'sub_total',
    ];

    public function sale()
    {
        return $this->belongsTo(Sale::class, 'id_sales');
    }

    public function product()
    {
        return $this->belongsTo(Products::class, 'id_products')->withTrashed();
    }
}
