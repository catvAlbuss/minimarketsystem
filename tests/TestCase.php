<?php

namespace Tests;

use App\Models\Plan;
use App\Models\Subscription;
use App\Models\Tenant;
use App\Tenancy\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    /** Minimarket de los tests: las peticiones a localhost lo resuelven y los modelos se crean en él. */
    protected ?Tenant $tenant = null;

    protected function setUp(): void
    {
        parent::setUp();

        if (in_array(RefreshDatabase::class, class_uses_recursive($this), true)) {
            $this->tenant = $this->createTenant('test', ['localhost']);
            app(TenantContext::class)->set($this->tenant);
        }
    }

    /**
     * Crea un minimarket con dominios (sin datos de sistema: los tests los siembran con SystemSeeder).
     *
     * @param  list<string>  $domains
     */
    protected function createTenant(string $slug, array $domains = []): Tenant
    {
        $tenant = Tenant::query()->create(['slug' => $slug, 'name' => ucfirst($slug), 'status' => Tenant::STATUS_ACTIVE]);

        foreach ([$slug.'.'.config('tenancy.base_domain'), ...$domains] as $index => $domain) {
            $tenant->domains()->create(['domain' => $domain, 'is_primary' => $index === 0]);
        }

        // Suscripción vigente sin límites: los tests de planes crean la suya.
        $plan = Plan::query()->firstOrCreate(['code' => 'test-ilimitado'], [
            'name' => 'Pruebas', 'billing_cycle' => 'monthly', 'price_cents' => 0, 'is_public' => false,
            'limits' => ['branches' => null, 'users' => null],
            'features' => ['storefront' => true, 'delivery' => true, 'custom_domain' => true, 'marketplace' => true, 'reports' => true],
        ]);
        $subscription = new Subscription(['tenant_id' => $tenant->id, 'status' => Subscription::ACTIVE, 'current_period_end' => now()->addYear()]);
        $subscription->applyPlan($plan);
        $subscription->save();

        return $tenant;
    }
}
