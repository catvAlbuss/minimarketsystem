<?php

use App\Models\Branch;
use App\Models\Category;
use App\Models\Customer;
use App\Models\Products;
use App\Models\Sale;
use App\Models\Tenant;
use App\Models\User;
use App\Tenancy\MissingTenantContext;
use App\Tenancy\TenantContext;
use Database\Seeders\PlansSeeder;
use Database\Seeders\SystemSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;

/*
 * Aislamiento entre minimarkets (docs/01-arquitectura-multitenant.md §4).
 * Tenant A = "test" (localhost, el de cada test). Tenant B = "otra" (otra.hyper.localhost).
 * Nada de B debe llegar a A por ningún camino: web, API pública, ids adivinados, SQL crudo,
 * sesiones, login, colas ni comandos.
 */

const HOST_B = 'http://otra.hyper.localhost';

beforeEach(function () {
    $this->seed(SystemSeeder::class);
    $this->branchA = makeBranch('A');
    $this->productA = makeProduct($this->branchA, ['code' => 'P-COMUN', 'name' => 'Arroz de A']);
    $this->saleA = makeSale($this->branchA, ['status' => 'pending_activation']);
    $this->adminA = staffUser('root');

    $this->tenantB = $this->createTenant('otra');
    $context = app(TenantContext::class);
    [$this->branchB, $this->productB, $this->saleB, $this->adminB] = $context->run($this->tenantB, function () {
        $this->seed(SystemSeeder::class);
        $branch = makeBranch('B');

        return [
            $branch,
            // Mismo código que en A: las unicidades son por minimarket.
            makeProduct($branch, ['code' => 'P-COMUN', 'name' => 'Azúcar de B']),
            makeSale($branch, ['status' => 'pending_activation']),
            staffUser('root', ['email' => 'dueño@b.example']),
        ];
    });
});

// ── Base de datos ────────────────────────────────────────────────────────────

test('RLS: SQL crudo sin scopes solo ve las filas del minimarket actual', function () {
    $nombres = DB::table('products')->pluck('name');
    expect($nombres)->toContain('Arroz de A')->not->toContain('Azúcar de B')
        ->and(DB::table('sales')->pluck('id')->all())->toBe([$this->saleA->id])
        ->and(Products::withoutGlobalScopes()->pluck('name'))->not->toContain('Azúcar de B');
});

test('RLS: sin minimarket en el contexto no se ve nada y no se puede escribir', function () {
    app(TenantContext::class)->clear();

    expect(DB::table('products')->count())->toBe(0)
        ->and(DB::table('users')->count())->toBe(0);

    expect(fn () => DB::transaction(fn () => DB::table('categories')->insert(['name' => 'x', 'description' => 'x', 'id_branches' => $this->branchA->id])))
        ->toThrow(QueryException::class);
    expect(fn () => Customer::create(['dni' => '1', 'name' => 'x', 'last_name' => 'x', 'birthday' => '2000-01-01', 'email' => 'x@x', 'phone' => '1', 'address' => 'x']))
        ->toThrow(MissingTenantContext::class);
});

test('RLS: no se puede escribir en otro minimarket ni forzando el tenant_id', function () {
    $category = Category::create(['id_branches' => $this->branchA->id, 'name' => 'Intento', 'description' => 'x', 'tenant_id' => $this->tenantB->id]);
    expect($category->tenant_id)->toBe($this->tenant->id); // el contexto manda, no el atributo

    expect(fn () => DB::transaction(fn () => DB::table('categories')->insert([
        'tenant_id' => $this->tenantB->id, 'name' => 'x', 'description' => 'x', 'id_branches' => $this->branchA->id,
    ])))->toThrow(QueryException::class);
});

test('las unicidades son por minimarket: mismo código, DNI y email en dos tiendas', function () {
    expect($this->productA->code)->toBe($this->productB->code);

    $customer = fn () => Customer::create(['dni' => '45678912', 'name' => 'Rosa', 'last_name' => 'Q', 'birthday' => '1990-01-01',
        'email' => 'rosa@example.com', 'phone' => '987654321', 'address' => 'Lima']);
    $customer();
    app(TenantContext::class)->run($this->tenantB, $customer);

    expect(Customer::withoutGlobalScopes()->where('dni', '45678912')->count())->toBe(1); // RLS: solo el de A
});

// ── Web ──────────────────────────────────────────────────────────────────────

test('web: el personal de A no ve datos de B en ninguna página', function (string $url) {
    $html = $this->actingAs($this->adminA)->get($url)->assertOk()->getContent();

    expect($html)->not->toContain('Azúcar de B')
        ->not->toContain('Sucursal B')
        ->not->toContain('dueño@b.example');
})->with(['/sales', '/sales/history', '/products', '/buys', '/branches', '/users', '/dashboard', '/promotions', '/reports/sales']);

test('web: adivinar el id de un registro de B da 404, no 403 (ni siquiera revela que existe)', function () {
    $this->actingAs($this->adminA)->post(route('sales.reject', $this->saleB->id))->assertNotFound();
    $this->actingAs($this->adminA)->get(route('sales.print', $this->saleB->id))->assertNotFound();
    $this->actingAs($this->adminA)->put(route('products.update', $this->productB->id), [])->assertNotFound();

    expect(app(TenantContext::class)->run($this->tenantB, fn () => $this->saleB->fresh()->status))->toBe('pending_activation');
});

// ── API pública del storefront ───────────────────────────────────────────────

test('API pública: cada host ve solo su catálogo', function () {
    $this->getJson('/api/storefront/products')->assertJsonFragment(['name' => 'Arroz de A'])->assertJsonMissing(['name' => 'Azúcar de B']);
    $this->getJson(HOST_B.'/api/storefront/products')->assertJsonFragment(['name' => 'Azúcar de B'])->assertJsonMissing(['name' => 'Arroz de A']);
});

test('API pública: no se puede comprar en A un producto de B', function () {
    $this->postJson('/api/storefront/checkout', ['items' => [['product_id' => $this->productB->id, 'quantity' => 1]]])
        ->assertUnprocessable();

    expect(app(TenantContext::class)->run($this->tenantB, fn () => Products::find($this->productB->id)->stock))->toBe(50);
});

test('API pública: un pedido hecho en el host de B queda en B', function () {
    $this->postJson(HOST_B.'/api/storefront/checkout', ['items' => [['product_id' => $this->productB->id, 'quantity' => 1]]])
        ->assertCreated();

    app(TenantContext::class)->set($this->tenant);
    expect(Sale::count())->toBe(1); // A no lo ve
    expect(app(TenantContext::class)->run($this->tenantB, fn () => Sale::count()))->toBe(2);
});

// ── Hosts, sesiones y login ──────────────────────────────────────────────────

test('un host que no es de ningún minimarket responde 404; uno suspendido, 403', function () {
    $this->get('http://no-existe.hyper.localhost/')->assertNotFound();
    // admin.* es el panel de plataforma: no es una tienda y las rutas de una tienda no existen ahí.
    $this->get('http://admin.hyper.localhost/')->assertRedirect('http://admin.hyper.localhost/login');
    $this->get('http://admin.hyper.localhost/dashboard')->assertNotFound();

    $this->tenantB->update(['status' => Tenant::STATUS_SUSPENDED]);
    $this->get(HOST_B.'/')->assertForbidden();
});

test('las credenciales de A no sirven en el host de B', function () {
    $this->post(HOST_B.'/login', ['email' => $this->adminA->email, 'password' => 'password'])->assertSessionHasErrors('email');

    $this->assertGuest();
});

test('una sesión iniciada en A no es válida en el host de B', function () {
    $this->post('/login', ['email' => $this->adminA->email, 'password' => 'password']);
    $this->assertAuthenticatedAs($this->adminA);

    Auth::forgetGuards(); // nueva petición: el usuario se vuelve a leer de la base, ahora bajo RLS de B
    $this->get(HOST_B.'/dashboard')->assertRedirect(route('login'));
});

test('los permisos se resuelven por minimarket (Spatie teams)', function () {
    expect($this->adminA->hasRole('root'))->toBeTrue();

    $this->actingAs($this->adminA)->get('/dashboard')
        ->assertInertia(fn (Assert $page) => $page->where('auth.user.id', $this->adminA->id)
            ->where('auth.user.roles', ['root']));
});

// ── Colas y comandos ─────────────────────────────────────────────────────────

test('un job encolado en B se ejecuta con el minimarket B, aunque el worker no tenga ninguno', function () {
    config(['queue.default' => 'database']);
    Cache::forget('tenant-del-job');

    app(TenantContext::class)->run($this->tenantB, function () {
        dispatch(function () {
            Cache::put('tenant-del-job', [app(TenantContext::class)->id(), Products::query()->pluck('name')->all()]);
        });
    });
    app(TenantContext::class)->clear(); // el worker arranca sin tenant

    $this->artisan('queue:work', ['connection' => 'database', '--once' => true, '--stop-when-empty' => true]);

    [$tenantDelJob, $productosVistos] = Cache::get('tenant-del-job');
    expect($tenantDelJob)->toBe($this->tenantB->id)
        ->and($productosVistos)->toContain('Azúcar de B')->not->toContain('Arroz de A')
        ->and(app(TenantContext::class)->has())->toBeFalse(); // y lo limpia al terminar
});

test('la expiración de pedidos recorre cada minimarket', function () {
    $this->travel(3)->hours();
    app(TenantContext::class)->clear();

    $this->artisan('storefront:expire-pending')->assertSuccessful();

    expect(app(TenantContext::class)->run($this->tenant, fn () => $this->saleA->fresh()->status))->toBe('expired')
        ->and(app(TenantContext::class)->run($this->tenantB, fn () => $this->saleB->fresh()->status))->toBe('expired');
});

test('tenants:create da de alta un minimarket con sus datos de sistema; los subdominios reservados no se aceptan', function () {
    $this->seed(PlansSeeder::class);
    $this->artisan('tenants:create', ['slug' => 'Bodega Rosita', 'name' => 'Bodega Rosita', '--domain' => ['bodegarosita.pe']])
        ->assertSuccessful();

    $tenant = Tenant::where('slug', 'bodega-rosita')->sole();
    expect($tenant->domains->pluck('domain')->all())->toBe(['bodega-rosita.hyper.localhost', 'bodegarosita.pe'])
        ->and(app(TenantContext::class)->run($tenant, fn () => [User::count(), Customer::count(), Branch::count()]))->toBe([1, 1, 1]);

    $this->artisan('tenants:create', ['slug' => 'admin', 'name' => 'X'])->assertFailed();
});
