<?php

namespace App\Models;

use App\Inventory\StockLedger;
use App\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;

class Sale extends Model
{
    // Pertenece a un minimarket: scope por tenant + tenant_id desde el contexto (RLS en la base).
    use BelongsToTenant;

    /** El enlace de seguimiento solo sale cuando se pide explícitamente (Mis pedidos, respuesta del checkout). */
    protected $hidden = ['tracking_token'];

    protected $fillable = [
        'branch_id',
        'cash_session_id',
        'tracking_token',
        'id_customers',
        'id_users',
        'voucher_number',
        'igv',
        'total',
        'payment_method',
        'payments',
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
        'client_ip',
    ];

    protected function casts(): array
    {
        return [
            'date_time' => 'datetime',
            'payments' => 'array',
            'approved_at' => 'datetime',
            'shipped_at' => 'datetime',
            'delivered_at' => 'datetime',
            'expired_at' => 'datetime',
        ];
    }

    /**
     * Cuánto se pagó con cada medio: las partes de un pago dividido, o el total en su único medio.
     *
     * @return list<array{method: string, label: string, amount: float}>
     */
    public function paymentParts(): array
    {
        $parts = $this->payments ?: [['method' => $this->payment_method, 'amount' => $this->total]];

        return array_map(fn (array $part): array => [
            'method' => $part['method'],
            'label' => CashSession::PAYMENT_METHODS[$part['method']] ?? $part['method'],
            'amount' => (float) $part['amount'],
        ], array_values($parts));
    }

    /** Estados en los que la venta ya NO retiene stock (se devolvió al rechazarla o al expirar). */
    public const STOCK_RELEASED_STATUSES = ['rejected', 'expired'];

    /**
     * Cambia de estado de forma atómica: bloquea la fila, comprueba el estado de origen dentro de la
     * transacción y ejecuta los efectos (p. ej. devolver stock) una sola vez. Dos clics simultáneos,
     * o el personal y la expiración automática a la vez, ya no pueden aplicar el cambio dos veces.
     *
     * @param  list<string>  $from
     * @param  array<string, mixed>  $attributes
     * @return bool false si la venta ya no estaba en un estado de origen permitido
     */
    public function transitionTo(string $to, array $from, array $attributes = [], bool $releaseStock = false): bool
    {
        return DB::transaction(function () use ($to, $from, $attributes, $releaseStock): bool {
            $locked = self::query()->whereKey($this->getKey())->lockForUpdate()->first();

            if ($locked === null || ! in_array($locked->status, $from, true)) {
                return false;
            }

            if ($releaseStock) {
                $locked->releaseStock(match ($to) {
                    'rejected' => 'Pedido rechazado',
                    'expired' => 'Pedido expirado sin confirmar',
                    default => null,
                });
            }

            $locked->update(['status' => $to, ...$attributes]);
            $this->setRawAttributes($locked->getAttributes(), true);

            return true;
        });
    }

    /**
     * Devuelve al inventario las unidades de la venta, con su movimiento en el kardex
     * (en una sola operación y en orden de producto: sin deadlocks).
     */
    public function releaseStock(?string $reason = null): void
    {
        $ledger = app(StockLedger::class);

        $ledger->moveMany(
            (int) $this->branch_id,
            $this->saleDetails()->groupBy('id_products')->selectRaw('id_products, SUM(quantity) AS quantity')
                ->pluck('quantity', 'id_products')->map(fn ($quantity) => (int) $quantity)->all(),
            StockMovement::RELEASE,
            $this,
            $reason,
        );
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class, 'id_customers')->withTrashed();
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'id_users')->withTrashed();
    }

    public function saleDetails(): HasMany
    {
        return $this->hasMany(SaleDetail::class, 'id_sales');
    }
}
