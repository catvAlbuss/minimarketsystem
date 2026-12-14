<?php

use App\Models\Branch;
use App\Models\Customer;
use App\Models\Plan;
use App\Models\PlatformUser;
use App\Models\Sale;
use App\Models\Subscription;
use App\Models\Tenant;
use App\Models\User;
use App\Tenancy\TenantContext;
use Database\Seeders\PlansSeeder;
use Database\Seeders\SystemSeeder;
use Inertia\Testing\AssertableInertia as Assert;

/*
 * Fase 3.1: panel de plataforma, planes, suscripciones y límites.
 */

const ADMIN = 'http://admin.hyper.localhost';
// Tras una petición a admin.*, las URLs relativas se resolverían contra ese host: la tienda va explícita.
const TIENDA = 'http://localhost';

beforeEach(function () {
    $this->seed(SystemSeeder::class);
    $this->seed(PlansSeeder::class);
    $this->platformAdmin = PlatformUser::create(['name' => 'Equipo Hyper', 'email' => 'equipo@hyper.pe', 'password' => 'Clave-Plataforma-1']);
    $this->subscription = $this->tenant->subscription;
});

function usePlan(Subscription $subscription, string $code): void
{
    $subscription->applyPlan(Plan::where('code', $code)->sole());
    $subscription->save();
    app(TenantContext::class)->get()->unsetRelation('subscription');
}

// ── Acceso al panel ──────────────────────────────────────────────────────────

test('el panel solo vive en admin.* y con usuarios de plataforma', function () {
    $this->get(ADMIN.'/')->assertRedirect(ADMIN.'/login');

    // Credenciales del personal de una tienda no sirven en el panel…
    $dueño = staffUser('root');
    $this->post(ADMIN.'/login', ['email' => $dueño->email, 'password' => 'password'])->assertSessionHasErrors('email');
    $this->assertGuest('platform');

    // …ni las de la plataforma en una tienda.
    $this->post(TIENDA.'/login', ['email' => 'equipo@hyper.pe', 'password' => 'Clave-Plataforma-1'])->assertSessionHasErrors('email');

    $this->post(ADMIN.'/login', ['email' => 'equipo@hyper.pe', 'password' => 'Clave-Plataforma-1'])->assertRedirect(ADMIN);
    $this->assertAuthenticatedAs($this->platformAdmin, 'platform');
});

test('las rutas del panel no existen en el dominio de una tienda', function () {
    $this->actingAs($this->platformAdmin, 'platform')->get('/tenants/'.$this->tenant->id)->assertNotFound();
});

// ── Gestión de minimarkets ───────────────────────────────────────────────────

test('crear un minimarket desde el panel: tienda, prueba gratuita y dueño que puede entrar a su dominio', function () {
    $this->actingAs($this->platformAdmin, 'platform')->post(ADMIN.'/tenants', [
        'name' => 'Bodega Rosita', 'slug' => 'bodega-rosita', 'plan_id' => Plan::where('code', 'negocio-mensual')->value('id'),
        'owner_name' => 'Rosa', 'owner_email' => 'rosa@example.com', 'owner_password' => 'Rosa-Segura-2026',
    ])->assertSessionHasNoErrors();

    $tenant = Tenant::where('slug', 'bodega-rosita')->sole();
    expect($tenant->subscription->status)->toBe(Subscription::TRIALING)
        ->and($tenant->subscription->limits)->toBe(['branches' => 1, 'users' => 5, 'dni_lookups' => 300]);

    app('auth')->forgetGuards();
    $this->post('http://bodega-rosita.hyper.localhost/login', ['email' => 'rosa@example.com', 'password' => 'Rosa-Segura-2026'])
        ->assertRedirect('http://bodega-rosita.hyper.localhost/dashboard');

    expect(app(TenantContext::class)->run($tenant, fn () => User::where('email', 'rosa@example.com')->sole()->hasRole('root')))->toBeTrue();
});

test('el panel muestra métricas de cada tienda sin mezclarlas', function () {
    makeSale(makeBranch('A'), ['total' => 25]);
    $otra = $this->createTenant('otra');
    app(TenantContext::class)->run($otra, function () {
        $this->seed(SystemSeeder::class);
        makeSale(makeBranch('B'), ['total' => 100]);
        makeSale(makeBranch('B2'), ['total' => 100]);
    });

    $this->actingAs($this->platformAdmin, 'platform')->get(ADMIN.'/')
        ->assertInertia(fn (Assert $page) => $page->component('platform/Tenants')
            ->where('tenants.data', fn ($rows) => collect($rows)->firstWhere('slug', 'test')['metrics']['revenue_30d'] == 25.0
                && collect($rows)->firstWhere('slug', 'otra')['metrics']['sales_30d'] === 2));
});

test('suspender una tienda bloquea su dominio', function () {
    $this->actingAs($this->platformAdmin, 'platform')->post(ADMIN."/tenants/{$this->tenant->id}/status", ['status' => 'suspended']);

    $this->get(TIENDA.'/')->assertForbidden();
});

test('editar cambia el nombre y amplía la vigencia sin registrar un pago', function () {
    $this->subscription->update(['status' => Subscription::SUSPENDED, 'current_period_end' => now()->subDay()]);
    $until = now('America/Lima')->addDays(30)->toDateString();
    $editar = fn (array $data) => $this->actingAs($this->platformAdmin, 'platform')->put(ADMIN."/tenants/{$this->tenant->id}", $data);

    $editar(['name' => 'Bodega Rosa', 'valid_until' => $until])->assertSessionHasNoErrors();

    $subscription = $this->subscription->fresh();
    expect($this->tenant->fresh()->name)->toBe('Bodega Rosa')
        ->and($subscription->status)->toBe(Subscription::ACTIVE)
        ->and($subscription->current_period_end->timezone('America/Lima')->toDateString())->toBe($until)
        ->and($subscription->payments()->count())->toBe(0);

    $editar(['name' => 'Otra', 'valid_until' => now('America/Lima')->subDays(3)->toDateString()])->assertSessionHasErrors('valid_until');
    expect($this->tenant->fresh()->name)->toBe('Bodega Rosa');
});

test('cambiar solo el nombre no toca una suscripción vencida', function () {
    $this->subscription->update(['status' => Subscription::SUSPENDED, 'current_period_end' => now()->subDays(5)]);

    $this->actingAs($this->platformAdmin, 'platform')->put(ADMIN."/tenants/{$this->tenant->id}", [
        'name' => 'Bodega Rosa', 'valid_until' => now('America/Lima')->subDays(5)->toDateString(),
    ])->assertSessionHasNoErrors();

    expect($this->subscription->fresh()->status)->toBe(Subscription::SUSPENDED);
});

test('eliminar apaga el dominio sin borrar datos, y se puede recuperar', function () {
    $sale = makeSale(makeBranch('A'), ['total' => 25]);
    $this->get(TIENDA.'/')->assertOk(); // deja la tienda en caché

    $this->actingAs($this->platformAdmin, 'platform')->delete(ADMIN."/tenants/{$this->tenant->id}")->assertRedirect(ADMIN);
    $this->get(TIENDA.'/')->assertNotFound();
    $this->actingAs($this->platformAdmin, 'platform')->get(ADMIN.'/')
        ->assertInertia(fn (Assert $page) => $page->where('tenants.data', [])->where('deletedCount', 1));
    $this->get(ADMIN.'/?deleted=1')->assertInertia(fn (Assert $page) => $page->where('tenants.data.0.slug', $this->tenant->slug));

    $this->post(ADMIN."/tenants/{$this->tenant->id}/restore")->assertSessionHasNoErrors();
    $this->get(TIENDA.'/')->assertOk();
    expect(app(TenantContext::class)->run($this->tenant->fresh(), fn () => Sale::find($sale->id)))->not->toBeNull();
});

test('el dueño de una tienda no puede editar ni eliminar desde el panel', function () {
    $this->actingAs(staffUser('root'))->delete(ADMIN."/tenants/{$this->tenant->id}")->assertRedirect(ADMIN.'/login');

    expect($this->tenant->fresh()->trashed())->toBeFalse();
});

// ── Suscripción: pagos, cambio de plan y ciclo de vida ───────────────────────

test('registrar un pago extiende el periodo desde el vencimiento, o desde hoy si ya venció', function () {
    usePlan($this->subscription, 'negocio-mensual');
    $this->subscription->update(['status' => Subscription::TRIALING, 'current_period_end' => now()->addDays(5)]);
    $pagar = fn () => $this->actingAs($this->platformAdmin, 'platform')->post(ADMIN."/tenants/{$this->tenant->id}/payments", ['amount' => 89, 'method' => 'yape', 'reference' => '123456']);

    $pagar()->assertSessionHasNoErrors();
    expect($this->subscription->fresh()->status)->toBe(Subscription::ACTIVE)
        ->and($this->subscription->fresh()->current_period_end->toDateString())->toBe(now()->addDays(5)->addMonthNoOverflow()->toDateString());

    $this->subscription->update(['status' => Subscription::SUSPENDED, 'current_period_end' => now()->subMonths(2)]);
    $pagar();
    expect($this->subscription->fresh()->status)->toBe(Subscription::ACTIVE)
        ->and($this->subscription->fresh()->current_period_end->toDateString())->toBe(now()->addMonthNoOverflow()->toDateString())
        ->and($this->subscription->payments()->count())->toBe(2);
});

test('no se puede bajar a un plan cuyos límites ya excede la tienda', function () {
    makeBranch('Segunda'); // con la Sucursal General son 2

    $this->actingAs($this->platformAdmin, 'platform')
        ->put(ADMIN."/tenants/{$this->tenant->id}/plan", ['plan_id' => Plan::where('code', 'individual-mensual')->value('id')])
        ->assertSessionHasErrors('plan_id');
});

test('ciclo de vida: vence → gracia (sigue vendiendo) → solo lectura → el pago la reactiva', function () {
    $cajero = staffUser('cashier', ['branch_id' => Branch::first()->id]);
    $producto = makeProduct(Branch::first());
    $vender = fn () => $this->actingAs($cajero)->postJson(TIENDA.'/sales', [
        'id_customers' => Customer::first()->id, 'payment_method' => 'cash', 'voucher' => 'ticket',
        'items' => [['id' => $producto->id, 'quantity' => 1]],
    ]);
    $this->subscription->update(['current_period_end' => now()->subDay()]);

    $this->artisan('subscriptions:enforce');
    expect($this->subscription->fresh()->status)->toBe(Subscription::PAST_DUE);
    $this->tenant->unsetRelation('subscription');
    $vender()->assertOk(); // en gracia sigue operando

    $this->travel(config('tenancy.grace_days') + 1)->days();
    $this->artisan('subscriptions:enforce');
    expect($this->subscription->fresh()->status)->toBe(Subscription::SUSPENDED);
    $this->tenant->unsetRelation('subscription');

    $vender()->assertStatus(402);
    $this->postJson('/api/storefront/checkout', [...contacto(), 'items' => [['product_id' => $producto->id, 'quantity' => 1]]])->assertStatus(402);
    $this->actingAs($cajero)->get(route('sales.history'))->assertOk(); // consultar sí
    $this->actingAs($cajero)->get(route('dashboard'))
        ->assertInertia(fn (Assert $page) => $page->where('subscription.status', 'suspended')); // y ve el aviso

    $this->actingAs($this->platformAdmin, 'platform')->post(ADMIN."/tenants/{$this->tenant->id}/payments", ['amount' => 89, 'method' => 'transfer']);
    $this->tenant->unsetRelation('subscription');
    $vender()->assertOk();
});

// ── Límites y funciones del plan ─────────────────────────────────────────────

test('el plan limita sucursales y usuarios del personal', function () {
    usePlan($this->subscription, 'individual-mensual'); // 1 sucursal, 2 usuarios
    $dueño = staffUser('root');

    $this->actingAs($dueño)->post(route('branches.store'), [
        'id_users' => $dueño->id, 'name' => 'Segunda', 'address' => 'Lima', 'opening_time' => '08:00', 'closing_time' => '20:00', 'state' => 'active',
    ])->assertSessionHasErrors('name');
    expect(Branch::count())->toBe(1);

    $nuevo = fn (string $email) => $this->actingAs($dueño)->post(route('users.store'), [
        'name' => 'N', 'lastname' => 'N', 'dni' => 12345678, 'phone' => 987654321, 'address' => 'Lima', 'email' => $email,
        'password' => 'Clave-Segura-123', 'password_confirmation' => 'Clave-Segura-123', 'children' => 0, 'affiliate' => 'AFP',
        'insured' => 'EsSalud', 'work_modality' => 'fullTime', 'entry_date' => now()->toDateString(), 'retention' => 'no',
        'entry_to_payroll' => 'no', 'role' => 'cashier', 'state' => 'active', 'branch_id' => Branch::first()->id,
    ]);
    $nuevo('uno@example.com')->assertSessionHasNoErrors(); // dueño + 1 = 2
    $nuevo('dos@example.com')->assertSessionHasErrors('email');
});

test('el delivery depende del plan', function () {
    usePlan($this->subscription, 'individual-mensual'); // sin delivery
    $producto = makeProduct(Branch::first());

    $this->postJson('/api/storefront/checkout', [...contacto(),
        'items' => [['product_id' => $producto->id, 'quantity' => 1]], 'delivery_type' => 'delivery', 'delivery_distance' => 2,
        'customer' => ['dni' => '45678912', 'name' => 'Rosa', 'last_name' => 'Q', 'address' => 'Lima'],
    ])->assertJsonValidationErrors('delivery_type');

    $this->postJson('/api/storefront/checkout', [...contacto(), 'items' => [['product_id' => $producto->id, 'quantity' => 1]]])->assertCreated();
    expect(Sale::count())->toBe(1);
});

test('una tienda sin suscripción queda en solo lectura (falla cerrado)', function () {
    $this->subscription->delete();
    $this->tenant->unsetRelation('subscription');

    $this->postJson('/api/storefront/checkout', [...contacto(), 'items' => [['product_id' => makeProduct(Branch::first())->id, 'quantity' => 1]]])
        ->assertStatus(402);
});

test('platform:create-admin genera una contraseña aleatoria y no duplica', function () {
    $this->artisan('platform:create-admin', ['email' => 'nuevo@hyper.pe'])->assertSuccessful();
    $this->artisan('platform:create-admin', ['email' => 'nuevo@hyper.pe'])->assertFailed();

    expect(PlatformUser::where('email', 'nuevo@hyper.pe')->exists())->toBeTrue();
});

test('tenants:create-owner crea el dueño de un minimarket existente, sin duplicar ni tocar otro', function () {
    $tienda = $this->createTenant('prueba');
    $otra = $this->createTenant('vecina');
    app(TenantContext::class)->run($tienda, fn () => $this->seed(SystemSeeder::class));

    $this->artisan('tenants:create-owner', ['slug' => 'prueba', 'email' => 'Dueno@Tienda.pe', '--name' => 'Rosa'])
        ->expectsOutputToContain('Dueño de «Prueba» creado')
        ->assertSuccessful();
    $this->artisan('tenants:create-owner', ['slug' => 'prueba', 'email' => 'dueno@tienda.pe'])->assertFailed();
    $this->artisan('tenants:create-owner', ['slug' => 'no-existe', 'email' => 'x@tienda.pe'])->assertFailed();

    [$dueno, $esRoot] = app(TenantContext::class)->run($tienda, function (): array {
        $dueno = User::query()->where('email', 'dueno@tienda.pe')->sole();

        return [$dueno, $dueno->hasRole('root')];
    });
    expect($esRoot)->toBeTrue()
        ->and($dueno->email_verified_at)->not->toBeNull()
        ->and($dueno->tenant_id)->toBe($tienda->id)
        ->and(app(TenantContext::class)->run($otra, fn () => User::query()->where('email', 'dueno@tienda.pe')->exists()))->toBeFalse();
});

test('tenants:add-domain asocia la IP de la PC de la tienda sin quitarle un dominio a otro minimarket', function () {
    $tienda = $this->createTenant('prueba');
    $this->createTenant('vecina', ['vecina.pe']);

    $this->artisan('tenants:add-domain', ['slug' => 'prueba', 'domain' => '192.168.1.50'])->assertSuccessful();
    $this->artisan('tenants:add-domain', ['slug' => 'prueba', 'domain' => '192.168.1.50'])->assertSuccessful();
    $this->artisan('tenants:add-domain', ['slug' => 'prueba', 'domain' => 'vecina.pe'])->assertFailed();
    $this->artisan('tenants:add-domain', ['slug' => 'prueba', 'domain' => 'https://192.168.1.50:443'])->assertFailed();

    expect(Tenant::forHost('192.168.1.50')?->id)->toBe($tienda->id)
        ->and(Tenant::forHost('vecina.pe')?->slug)->toBe('vecina')
        ->and($tienda->domains()->where('domain', '192.168.1.50')->count())->toBe(1);
});
