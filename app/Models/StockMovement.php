<?php

namespace App\Models;

use App\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use LogicException;

/**
 * Movimiento del kardex. Inmutable: solo App\Inventory\StockLedger lo crea.
 */
class StockMovement extends Model
{
    use BelongsToTenant;

    public const INITIAL = 'initial';

    public const SALE = 'sale';

    public const ONLINE_ORDER = 'online_order';

    public const RELEASE = 'release';

    public const PURCHASE = 'purchase';

    public const ADJUSTMENT = 'adjustment';

    public const TRANSFER_OUT = 'transfer_out';

    public const TRANSFER_IN = 'transfer_in';

    public const LABELS = [
        self::INITIAL => 'Saldo inicial',
        self::SALE => 'Venta en caja',
        self::ONLINE_ORDER => 'Pedido online',
        self::RELEASE => 'Devolución al stock',
        self::PURCHASE => 'Compra recibida',
        self::ADJUSTMENT => 'Ajuste manual',
        self::TRANSFER_OUT => 'Transferencia enviada',
        self::TRANSFER_IN => 'Transferencia recibida',
    ];

    public const UPDATED_AT = null;

    protected $fillable = ['branch_id', 'product_id', 'type', 'quantity', 'balance_after', 'reference_type', 'reference_id', 'user_id', 'reason'];

    protected function casts(): array
    {
        return ['quantity' => 'integer', 'balance_after' => 'integer', 'created_at' => 'datetime'];
    }

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Los movimientos del kardex no se modifican.'));
        static::deleting(fn () => throw new LogicException('Los movimientos del kardex no se eliminan.'));
    }

    /** @return BelongsTo<Products, $this> */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Products::class, 'product_id')->withTrashed();
    }

    /** @return BelongsTo<Branch, $this> */
    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class)->withTrashed();
    }

    public function reference(): MorphTo
    {
        return $this->morphTo();
    }
}
