<?php

namespace App\Models;

use App\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Conteo de inventario por escaneo de una sucursal (docs/04 §8). Ciclo: open → applied | cancelled.
 * Mientras está abierto, todos los que cuentan esa sucursal escanean en él.
 */
class InventoryCount extends Model
{
    use BelongsToTenant;

    public const OPEN = 'open';

    public const APPLIED = 'applied';

    public const CANCELLED = 'cancelled';

    public const LABELS = [
        self::OPEN => 'En curso',
        self::APPLIED => 'Aplicado',
        self::CANCELLED => 'Anulado',
    ];

    protected $fillable = ['branch_id', 'status', 'started_by', 'closed_by', 'closed_at', 'adjusted_products', 'notes'];

    protected function casts(): array
    {
        return ['closed_at' => 'datetime'];
    }

    public function isOpen(): bool
    {
        return $this->status === self::OPEN;
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function starter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'started_by');
    }

    public function lines(): HasMany
    {
        return $this->hasMany(InventoryCountLine::class);
    }
}
