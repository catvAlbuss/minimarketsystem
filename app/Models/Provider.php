<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class Provider extends Model
{
    // Soft delete: el historial de ventas y compras sigue apuntando a este registro (S-H10).
    use SoftDeletes;

    //

    protected $fillable = [
        'id_products',
        'ruc',
        'company_name',
        'contact_person',
        'phone',
        'email',
        'address',
        'category',
        'description_products',
        'status',
    ];

    public function products()
    {
        return $this->belongsTo(Products::class, 'id_products');
    }
}
