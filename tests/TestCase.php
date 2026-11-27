<?php

namespace Tests;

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

        return $tenant;
    }
}
