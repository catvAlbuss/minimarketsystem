<?php

namespace App\Models;

use App\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Transferencia de mercadería entre sucursales (ADR-010). Ciclo: sent → received | cancelled.
 * Mientras está enviada, las unidades ya salieron del origen y aún no entraron al destino (en tránsito).
 */
class StockTransfer extends Model
{
    use BelongsToTenant;

    public const SENT = 'sent';

    public const RECEIVED = 'received';

    public const CANCELLED = 'cancelled';

    public const LABELS = [
        self::SENT => 'En tránsito',
        self::RECEIVED => 'Recibida',
        self::CANCELLED => 'Anulada',
    ];

    protected $fillable = ['code', 'from_branch_id', 'to_branch_id', 'status', 'notes', 'sent_by', 'sent_at'];

    protected function casts(): array
    {
        return ['sent_at' => 'datetime', 'received_at' => 'datetime', 'cancelled_at' => 'datetime'];
    }

    /** @return HasMany<StockTransferItem, $this> */
    public function items(): HasMany
    {
        return $this->hasMany(StockTransferItem::class);
    }

    /** @return BelongsTo<Branch, $this> */
    public function fromBranch(): BelongsTo
    {
        return $this->belongsTo(Branch::class, 'from_branch_id');
    }

    /** @return BelongsTo<Branch, $this> */
    public function toBranch(): BelongsTo
    {
        return $this->belongsTo(Branch::class, 'to_branch_id');
    }

    /** @return BelongsTo<User, $this> */
    public function sender(): BelongsTo
    {
        return $this->belongsTo(User::class, 'sent_by');
    }

    /** @return BelongsTo<User, $this> */
    public function receiver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'received_by');
    }

    /** @return array<int, int> product_id => cantidad */
    public function quantities(): array
    {
        return $this->items()->pluck('quantity', 'product_id')->map(fn ($quantity) => (int) $quantity)->all();
    }
}
