<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Pago de una suscripción registrado por la plataforma (manual hasta integrar Culqi). */
class SubscriptionPayment extends Model
{
    protected $fillable = ['subscription_id', 'amount_cents', 'method', 'reference', 'paid_at', 'period_end', 'recorded_by'];

    protected function casts(): array
    {
        return ['paid_at' => 'datetime', 'period_end' => 'datetime'];
    }

    /** @return BelongsTo<PlatformUser, $this> */
    public function recorder(): BelongsTo
    {
        return $this->belongsTo(PlatformUser::class, 'recorded_by');
    }
}
