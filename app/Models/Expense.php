<?php

namespace App\Models;

use App\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Gasto externo (almuerzo, pasajes, servicios). Con turno de caja, salió del efectivo de esa caja y se
 * descuenta del arqueo; sin turno, lo registró la administración aparte.
 */
class Expense extends Model
{
    use BelongsToTenant;

    public const CATEGORIES = [
        'food' => 'Alimentación',
        'transport' => 'Pasajes y movilidad',
        'services' => 'Servicios (luz, agua, internet)',
        'supplies' => 'Insumos y limpieza',
        'other' => 'Otros',
    ];

    protected $fillable = ['branch_id', 'cash_session_id', 'user_id', 'category', 'amount', 'description', 'spent_at'];

    protected function casts(): array
    {
        return ['amount' => 'decimal:2', 'spent_at' => 'datetime'];
    }

    /** @return BelongsTo<Branch, $this> */
    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
