<?php

namespace App\Billing;

use App\Models\Branch;
use App\Models\Plan;
use App\Models\PlatformUser;
use App\Models\Subscription;
use App\Models\SubscriptionPayment;
use App\Models\Tenant;
use App\Models\User;
use App\Tenancy\TenantContext;
use Carbon\CarbonInterface;
use Database\Seeders\SystemUserSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Ciclo de vida de la suscripción de un minimarket (Fase 3.1, docs/09 §5).
 *
 *   trialing ──pago──▶ active ──vence──▶ past_due (gracia) ──vence la gracia──▶ suspended (solo lectura)
 *                         ▲                                                          │
 *                         └───────────────────────────── pago ───────────────────────┘
 */
final class SubscriptionService
{
    public function __construct(private readonly TenantContext $context)
    {
        //
    }

    public function startTrial(Tenant $tenant, ?Plan $plan = null): Subscription
    {
        $plan ??= Plan::query()->where('code', config('tenancy.trial_plan'))->firstOrFail();

        $subscription = new Subscription(['tenant_id' => $tenant->id, 'status' => Subscription::TRIALING, 'current_period_end' => now()->addDays(config('tenancy.trial_days'))]);
        $subscription->applyPlan($plan);
        $subscription->save();

        return $subscription;
    }

    /**
     * Pago recibido (Yape, transferencia…): extiende el periodo un ciclo del plan, desde el vencimiento
     * actual o desde hoy si ya venció, y reactiva la tienda.
     */
    public function recordPayment(Subscription $subscription, int $amountCents, string $method, ?string $reference, PlatformUser $recordedBy): SubscriptionPayment
    {
        return DB::transaction(function () use ($subscription, $amountCents, $method, $reference, $recordedBy): SubscriptionPayment {
            $locked = Subscription::query()->with('plan')->lockForUpdate()->findOrFail($subscription->id);

            $from = $locked->current_period_end->isFuture() ? $locked->current_period_end : now();
            $periodEnd = $from->addMonthsNoOverflow($locked->plan->periodMonths());

            $locked->update(['status' => Subscription::ACTIVE, 'current_period_end' => $periodEnd, 'grace_ends_at' => null]);

            return $locked->payments()->create([
                'amount_cents' => $amountCents,
                'method' => $method,
                'reference' => $reference,
                'paid_at' => now(),
                'period_end' => $periodEnd,
                'recorded_by' => $recordedBy->id,
            ]);
        });
    }

    /**
     * Fija hasta cuándo puede operar la tienda sin registrar un pago (ampliar la prueba, cortesía). Si ya
     * estaba en gracia o en solo lectura, vuelve a operar.
     */
    public function extendUntil(Subscription $subscription, CarbonInterface $until): void
    {
        $subscription->update([
            'status' => $subscription->status === Subscription::TRIALING ? Subscription::TRIALING : Subscription::ACTIVE,
            'current_period_end' => $until,
            'grace_ends_at' => null,
        ]);
    }

    /** Cambia el plan. No se puede bajar a un plan cuyos límites ya excede la tienda. */
    public function changePlan(Subscription $subscription, Plan $plan): void
    {
        [$branches, $users] = $this->context->run($subscription->tenant, fn () => [
            Branch::query()->count(),
            User::query()->where('email', '!=', SystemUserSeeder::EMAIL)->where('role', '!=', 'cliente')->count(),
        ]);

        foreach (['branches' => [$branches, 'sucursales'], 'users' => [$users, 'usuarios del personal']] as $resource => [$used, $label]) {
            $limit = $plan->limits[$resource] ?? null;
            if ($limit !== null && $used > $limit) {
                throw ValidationException::withMessages([
                    'plan_id' => "La tienda tiene {$used} {$label} y el plan «{$plan->name}» permite {$limit}.",
                ]);
            }
        }

        $subscription->applyPlan($plan);
        $subscription->save();
    }

    /**
     * Revisión diaria: vencidas pasan a gracia; con la gracia vencida, a suspendidas (solo lectura).
     *
     * @return array{past_due: int, suspended: int}
     */
    public function enforceDueDates(): array
    {
        $pastDue = Subscription::query()
            ->whereIn('status', [Subscription::TRIALING, Subscription::ACTIVE])
            ->where('current_period_end', '<', now())
            ->get()
            ->each(fn (Subscription $s) => $s->update([
                'status' => Subscription::PAST_DUE,
                'grace_ends_at' => $s->current_period_end->addDays(config('tenancy.grace_days')),
            ]))
            ->count();

        $suspended = Subscription::query()
            ->where('status', Subscription::PAST_DUE)
            ->where('grace_ends_at', '<', now())
            ->update(['status' => Subscription::SUSPENDED]);

        return ['past_due' => $pastDue, 'suspended' => $suspended];
    }
}
