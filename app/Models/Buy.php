<?php

namespace App\Models;

use App\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;

class Buy extends Model
{
    // Pertenece a un minimarket: scope por tenant + tenant_id desde el contexto (RLS en la base).
    use BelongsToTenant;

    protected $fillable = [
        'branch_id',
        'id_provider',
        'id_users',
        'voucher_number',
        'total',
        'payment_method',
        'payment_status',
        'date_time',
    ];

    protected function casts(): array
    {
        return ['received_at' => 'datetime'];
    }

    public function branch()
    {
        return $this->belongsTo(Branch::class);
    }

    public function provider()
    {
        return $this->belongsTo(Provider::class, 'id_provider')->withTrashed();
    }

    public function user()
    {
        return $this->belongsTo(User::class, 'id_users')->withTrashed();
    }

    public function buyDetails()
    {
        return $this->hasMany(BuyDetail::class, 'id_buys');
    }
}
