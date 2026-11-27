<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Suscripción de un minimarket a un plan. Tabla de plataforma. */
class Subscription extends Model
{
    public const TRIALING = 'trialing';

    public const ACTIVE = 'active';

    public const PAST_DUE = 'past_due';

    public const SUSPENDED = 'suspended';

    public const CANCELLED = 'cancelled';

    protected $fillable = ['tenant_id', 'plan_id', 'status', 'price_cents', 'limits', 'features', 'current_period_end', 'grace_ends_at', 'provider', 'provider_ref'];

    protected function casts(): array
    {
        return [
            'limits' => 'array',
            'features' => 'array',
            'current_period_end' => 'datetime',
            'grace_ends_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Tenant, $this> */
    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    /** @return BelongsTo<Plan, $this> */
    public function plan(): BelongsTo
    {
        return $this->belongsTo(Plan::class);
    }

    /** @return HasMany<SubscriptionPayment, $this> */
    public function payments(): HasMany
    {
        return $this->hasMany(SubscriptionPayment::class);
    }

    /** Opera con normalidad (también en periodo de gracia, con aviso). */
    public function allowsOperation(): bool
    {
        return in_array($this->status, [self::TRIALING, self::ACTIVE, self::PAST_DUE], true);
    }

    /** Copia límites, funciones y precio del plan (al contratar o cambiar de plan). */
    public function applyPlan(Plan $plan): void
    {
        $this->fill([
            'plan_id' => $plan->id,
            'price_cents' => $plan->price_cents,
            'limits' => $plan->limits,
            'features' => $plan->features,
        ]);
    }

    protected static function booted(): void
    {
        // El aviso de suscripción de las páginas del panel se cachea (Tenant::subscriptionSummary).
        static::saved(fn (self $subscription) => Tenant::forgetSubscriptionSummary($subscription->tenant_id));
        static::deleted(fn (self $subscription) => Tenant::forgetSubscriptionSummary($subscription->tenant_id));
    }
}
