<?php

use App\Http\Middleware\EnsureSessionMatchesTenant;
use App\Providers\AppServiceProvider;
use App\Tenancy\MissingTenantContext;
use App\Tenancy\TenantCache;
use App\Tenancy\TenantContext;
use Database\Seeders\SystemSeeder;
use Illuminate\Http\Middleware\TrustProxies;
use Illuminate\Http\Request;

/*
 * Fase 2.4: caché por minimarket, HTTP cacheable en el catálogo público y sesión atada a su tienda.
 */

beforeEach(function () {
    $this->seed(SystemSeeder::class);
    $this->branch = makeBranch('Tienda');
});

test('TenantCache: cada minimarket tiene sus claves y sin minimarket falla cerrado', function () {
    $cache = app(TenantCache::class);
    $otra = $this->createTenant('otra');

    expect($cache->remember('catalog', 'x', 60, fn () => 'de test'))->toBe('de test')
        ->and(app(TenantContext::class)->run($otra, fn () => $cache->remember('catalog', 'x', 60, fn () => 'de otra')))->toBe('de otra')
        ->and($cache->remember('catalog', 'x', 60, fn () => 'no se recalcula'))->toBe('de test');

    app(TenantContext::class)->clear();
    expect(fn () => $cache->remember('catalog', 'x', 60, fn () => 'x'))->toThrow(MissingTenantContext::class);
});

test('el catálogo público se cachea y editar un producto lo invalida', function () {
    $producto = makeProduct($this->branch, ['name' => 'Arroz Costeño']);
    $this->getJson('/api/storefront/products')->assertJsonPath('data.0.name', 'Arroz Costeño');

    $producto->update(['name' => 'Arroz Costeño Extra']);

    $this->getJson('/api/storefront/products')->assertJsonPath('data.0.name', 'Arroz Costeño Extra');
});

test('el catálogo público es cacheable por el navegador y responde 304 si no cambió', function () {
    makeProduct($this->branch);

    $response = $this->getJson('/api/storefront/products')->assertOk();
    expect($response->headers->get('Cache-Control'))->toContain('public')->toContain('max-age=60');

    $this->getJson('/api/storefront/products', ['If-None-Match' => $response->headers->get('ETag')])->assertStatus(304);
});

test('una sesión atada a otro minimarket se cierra en lugar de reutilizarse', function () {
    $cajero = staffUser('cashier', ['branch_id' => $this->branch->id]);

    $this->actingAs($cajero)->withSession([EnsureSessionMatchesTenant::KEY => $this->tenant->id + 999])
        ->get(route('dashboard'))
        ->assertRedirect();

    $this->assertGuest('web');
});

test('detrás del proxy se usa la IP real, pero nunca X-Forwarded-Host para elegir el minimarket', function () {
    $this->createTenant('otra');
    makeProduct($this->branch, ['name' => 'Solo en test']);
    TrustProxies::at('*');
    TrustProxies::withHeaders(Request::HEADER_X_FORWARDED_FOR | Request::HEADER_X_FORWARDED_PROTO);

    try {
        $this->getJson('/api/storefront/products', ['X-Forwarded-Host' => 'otra.hyper.localhost', 'X-Forwarded-For' => '203.0.113.9'])
            ->assertJsonPath('data.0.name', 'Solo en test');
    } finally {
        TrustProxies::flushState();
    }
});

test('en producción la cookie de sesión debe ser Secure y de un solo host', function () {
    app()->detectEnvironment(fn () => 'production');
    config(['app.debug' => false, 'storefront.require_captcha_in_production' => false]);

    config(['session.secure' => true, 'session.domain' => '.hyper.pe']);
    expect(fn () => (new AppServiceProvider(app()))->boot())->toThrow(RuntimeException::class);

    config(['session.secure' => false, 'session.domain' => null]);
    expect(fn () => (new AppServiceProvider(app()))->boot())->toThrow(RuntimeException::class);

    config(['session.secure' => true]);
    expect(fn () => (new AppServiceProvider(app()))->boot())->not->toThrow(RuntimeException::class);
});
