<?php

namespace App\Models;

use App\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Customer extends Model
{
    /** Cliente genérico de las ventas sin documento (caja) y de los pedidos sin cuenta (tienda). */
    public const GUEST_EMAIL = 'guest@minimarket.local';

    // Pertenece a un minimarket: scope por tenant + tenant_id desde el contexto (RLS en la base).
    use BelongsToTenant;

    // Soft delete: el historial de ventas y compras sigue apuntando a este registro (S-H10).
    use SoftDeletes;

    protected $fillable = [
        'user_id',
        'dni',
        'document_type',
        'name',
        'last_name',
        'birthday',
        'email',
        'phone',
        'address',
        'score',
        'state',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function sales(): HasMany
    {
        return $this->hasMany(Sale::class, 'id_customers');
    }
}
