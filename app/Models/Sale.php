<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Sale extends Model
{
    protected $fillable = [
        'branch_id',
        'id_customers',
        'id_users',
        'voucher_number',
        'igv',
        'total',
        'payment_method',
        'voucher',
        'document',
        'delivery_type',
        'delivery_distance',
        'delivery_fee',
        'payment_capture',
        'operation_number',
        'status',
        'date_time',
        // Antes faltaban: SaleController::store y ship/deliver los perdían en silencio (S-L7, A1).
        'customer_lat',
        'customer_lng',
        'customer_address',
        'approved_at',
        'shipped_at',
        'delivered_at',
        'expired_at',
        // Contacto del pedido online (no se copia a la ficha del cliente).
        'contact_name',
        'contact_document',
        'contact_phone',
        'contact_email',
    ];

    protected function casts(): array
    {
        return [
            'date_time' => 'datetime',
            'approved_at' => 'datetime',
            'shipped_at' => 'datetime',
            'delivered_at' => 'datetime',
            'expired_at' => 'datetime',
        ];
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class, 'id_customers');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'id_users');
    }

    public function saleDetails(): HasMany
    {
        return $this->hasMany(SaleDetail::class, 'id_sales');
    }
}
