<?php

namespace App\Models;

use App\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;

/**
 * Turno de caja de un cajero en una sucursal (Fase 4). Abierto mientras closed_at es null.
 */
class CashSession extends Model
{
    use BelongsToTenant;

    public const PAYMENT_METHODS = ['cash' => 'Efectivo', 'card' => 'Tarjeta', 'yape' => 'Yape', 'plin' => 'Plin'];

    protected $fillable = ['branch_id', 'user_id', 'opening_amount', 'opened_at'];

    protected function casts(): array
    {
        return [
            'opening_amount' => 'decimal:2',
            'expected_cash' => 'decimal:2',
            'counted_cash' => 'decimal:2',
            'difference' => 'decimal:2',
            'totals' => 'array',
            'opened_at' => 'datetime',
            'closed_at' => 'datetime',
        ];
    }

    /** @param  Builder<self>  $query */
    public function scopeOpen(Builder $query): void
    {
        $query->whereNull('closed_at');
    }

    public function isOpen(): bool
    {
        return $this->closed_at === null;
    }

    /** Turno abierto del cajero en esa sucursal (al que se asocian sus ventas en caja). */
    public static function openFor(User $user, int $branchId): ?self
    {
        return self::query()->open()->where('user_id', $user->id)->where('branch_id', $branchId)->first();
    }

    /**
     * Ventas del turno por medio de pago (sin pedidos rechazados ni expirados). Un pago dividido suma
     * cada parte en su medio (docs/04 §16), así que esa venta cuenta en los dos.
     *
     * @return array<string, array{count: int, total: float}>
     */
    public function totalsByPaymentMethod(): array
    {
        $rows = $this->sales()
            ->whereNotIn('status', Sale::STOCK_RELEASED_STATUSES)
            ->crossJoin(DB::raw(<<<'SQL'
                LATERAL jsonb_to_recordset(COALESCE(
                    sales.payments,
                    jsonb_build_array(jsonb_build_object('method', sales.payment_method, 'amount', sales.total))
                )) AS part(method text, amount numeric)
                SQL))
            ->groupBy('part.method')
            ->get(['part.method', DB::raw('COUNT(*) AS sales_count'), DB::raw('SUM(part.amount) AS sales_total')])
            ->keyBy('method');

        return collect(self::PAYMENT_METHODS)->map(fn (string $label, string $method) => [
            'count' => (int) ($rows[$method]->sales_count ?? 0),
            'total' => round((float) ($rows[$method]->sales_total ?? 0), 2),
        ])->all();
    }

    /** Ventas del turno; un pago dividido es una sola. */
    public function salesCount(): int
    {
        return $this->sales()->whereNotIn('status', Sale::STOCK_RELEASED_STATUSES)->count();
    }

    /** Gastos pagados con el efectivo de esta caja (almuerzo, pasajes…). */
    public function expensesTotal(): float
    {
        return round((float) $this->expenses()->sum('amount'), 2);
    }

    /** Efectivo que debería haber en la caja: fondo inicial + ventas en efectivo − gastos pagados de la caja. */
    public function expectedCash(?array $totals = null, ?float $expenses = null): float
    {
        $totals ??= $this->totalsByPaymentMethod();
        $expenses ??= $this->expensesTotal();

        return round((float) $this->opening_amount + $totals['cash']['total'] - $expenses, 2);
    }

    /** @return HasMany<Expense, $this> */
    public function expenses(): HasMany
    {
        return $this->hasMany(Expense::class);
    }

    /** @return HasMany<Sale, $this> */
    public function sales(): HasMany
    {
        return $this->hasMany(Sale::class);
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<Branch, $this> */
    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }
}
