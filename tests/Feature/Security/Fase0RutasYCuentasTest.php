<?php

use App\Http\Controllers\SaleController;
use App\Models\Buy;
use App\Models\Customer;
use App\Models\Provider;
use App\Models\User;
use App\Providers\AppServiceProvider;
use Database\Seeders\SystemSeeder;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Password;
use Inertia\Testing\AssertableInertia as Assert;

/*
 * Regresiones del bloque 6 de la Fase 0: rutas y cuentas (docs/12-fase-0-seguridad.md).
 */

beforeEach(function () {
    $this->seed(SystemSeeder::class);
    $this->branch = makeBranch('Tienda');
    $this->root = staffUser('root');
});

// ── Rutas (S-M6, S-M10) ──────────────────────────────────────────────────────

test('S-M6: las rutas de acciones inexistentes ya no dan error 500', function (string $url) {
    $status = $this->actingAs($this->root)->get($url)->status();

    expect($status)->toBeIn([404, 405]);
})->with(['/products/create', '/users/create', '/users/1/edit', '/branches/1/edit', '/customers/1', '/promotions/create', '/buys/1']);

test('S-M6: el historial de ventas tiene su propia ruta', function () {
    makeSale($this->branch);

    $this->actingAs($this->root)->get(route('sales.history'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('sales/show')->has('sales.data', 1));
});

test('S-M10: el historial no acepta páginas gigantes', function () {
    $this->actingAs($this->root)->get(route('sales.history', ['per_page' => 1000000]))
        // Fase 2.4: el tamaño de página es fijo y ya no se toma del request.
        ->assertInertia(fn (Assert $page) => $page->where('sales.per_page', SaleController::HISTORY_PER_PAGE));
});

// ── Búsqueda de clientes en caja (S-M8) ──────────────────────────────────────

test('S-M8: la búsqueda que registra clientes ya no se puede disparar con un GET', function () {
    $cajero = staffUser('cashier', ['branch_id' => $this->branch->id]);

    $this->actingAs($cajero)->get('/customers/lookup?document=12345678')->assertStatus(405);
    $this->actingAs($cajero)->get('/customers-api/search?document=12345678')->assertNotFound();
});

test('S-M8: el documento debe ser un DNI de 8 dígitos o un RUC de 11', function (string $document) {
    $cajero = staffUser('cashier', ['branch_id' => $this->branch->id]);

    $this->actingAs($cajero)->postJson(route('customers.lookup'), ['document' => $document])
        ->assertJsonValidationErrors('document');
})->with(['123', '123456789', '2012345678X', '../../etc']);

test('S-M8: un RUC se registra completo, con dominio de correo no enrutable', function () {
    config(['services.jsonpe.token' => 'token']);
    Http::fake(['api.json.pe/api/ruc' => Http::response(['success' => true, 'message' => 'exito', 'data' => [
        'ruc' => '20123456786', 'nombre_o_razon_social' => 'BODEGA ROSITA S.A.C.', 'estado' => 'ACTIVO',
        'condicion' => 'HABIDO', 'direccion_completa' => 'AV. LIMA 123', 'ubigeo_sunat' => '150101',
    ]])]);
    $cajero = staffUser('cashier', ['branch_id' => $this->branch->id]);

    $this->actingAs($cajero)->postJson(route('customers.lookup'), ['document' => '20123456786'])
        ->assertOk()
        ->assertJsonPath('success', true)
        ->assertJsonPath('document_type', 'ruc')
        ->assertJsonMissingPath('email');

    $customer = Customer::where('dni', '20123456786')->sole();
    expect($customer->name)->toBe('BODEGA ROSITA S.A.C.')
        ->and($customer->email)->toBe('20123456786@cliente.local');
});

test('S-M8: si la consulta externa no responde, no se crea nada y se pide registro manual', function () {
    config(['services.jsonpe.token' => 'token']);
    Http::fake(['api.json.pe/*' => Http::failedConnection()]);
    $cajero = staffUser('cashier', ['branch_id' => $this->branch->id]);

    $this->actingAs($cajero)->postJson(route('customers.lookup'), ['document' => '12345678'])
        ->assertOk()
        ->assertJsonPath('success', false);

    expect(Customer::where('dni', '12345678')->exists())->toBeFalse();
});

// ── Cuentas (S-L3, S-L4) ─────────────────────────────────────────────────────

test('S-L3: un correo sin verificar no entra al panel', function () {
    $user = staffUser('cashier', ['branch_id' => $this->branch->id, 'email_verified_at' => null]);

    $this->actingAs($user)->get(route('dashboard'))->assertRedirect(route('verification.notice'));
});

test('S-L3: cambiar el correo desde el perfil obliga a verificarlo de nuevo', function () {
    $user = staffUser('cashier', ['branch_id' => $this->branch->id]);

    $this->actingAs($user)->patch(route('profile.update'), ['name' => $user->name, 'email' => 'nuevo@example.com']);

    expect($user->fresh()->email_verified_at)->toBeNull();
});

test('S-L3/S-L4: el personal creado por un administrador entra verificado y con contraseña según la política', function () {
    $datos = [
        'name' => 'Nuevo', 'lastname' => 'Cajero', 'dni' => 12345678, 'phone' => 987654321, 'address' => 'Lima',
        'email' => 'nuevo@example.com', 'children' => 0, 'affiliate' => 'AFP', 'insured' => 'EsSalud',
        'work_modality' => 'fullTime', 'entry_date' => now()->toDateString(), 'retention' => 'no',
        'entry_to_payroll' => 'no', 'role' => 'cashier', 'state' => 'active', 'branch_id' => $this->branch->id,
    ];

    // El alta usa la política común (Password::defaults()); aquí, una política estricta de prueba.
    Password::defaults(fn () => Password::min(12)->mixedCase()->numbers()->symbols());

    $this->actingAs($this->root)->post(route('users.store'), [...$datos, 'password' => 'password1', 'password_confirmation' => 'password1'])
        ->assertSessionHasErrors('password');

    $this->actingAs($this->root)->post(route('users.store'), [...$datos, 'password' => 'Bodega#Segura-2026', 'password_confirmation' => 'Bodega#Segura-2026'])
        ->assertSessionHasNoErrors();

    expect(User::where('email', 'nuevo@example.com')->sole()->hasVerifiedEmail())->toBeTrue();
});

test('S-C2: en producción no se puede arrancar con APP_DEBUG=true', function () {
    app()->detectEnvironment(fn () => 'production');
    config(['app.debug' => true]);

    expect(fn () => (new AppServiceProvider(app()))->boot())->toThrow(RuntimeException::class);
});

test('A1: en producción no se arranca sin CAPTCHA, salvo que se desactive de forma explícita', function () {
    app()->detectEnvironment(fn () => 'production');
    config(['app.debug' => false, 'session.secure' => true, 'services.turnstile.secret_key' => null]);

    expect(fn () => (new AppServiceProvider(app()))->boot())->toThrow(RuntimeException::class);

    config(['storefront.require_captcha_in_production' => false]);
    expect(fn () => (new AppServiceProvider(app()))->boot())->not->toThrow(RuntimeException::class);
});

test('B1: el personal de una sucursal no recibe el catálogo de las demás en Proveedores', function () {
    $cajero = staffUser('cashier', ['branch_id' => $this->branch->id]);
    $propio = makeProduct($this->branch);
    makeProduct(makeBranch('Otra'));

    // Fase 2.4: proveedores ya no recibe productos en las props; los busca en products.lookup, que
    // aplica el mismo alcance por sucursal.
    $this->actingAs($cajero)->get(route('providers.index'))
        ->assertInertia(fn (Assert $page) => $page->missing('products'));
    expect(collect($this->actingAs($cajero)->getJson(route('products.lookup'))->assertOk()->json('data'))->pluck('id')->all())
        ->toBe([$propio->id]);
});

test('S-L4: en producción la política de contraseñas rechaza claves débiles o filtradas', function () {
    Http::fake(['api.pwnedpasswords.com/*' => Http::response('')]); // ninguna filtrada
    app()->detectEnvironment(fn () => 'production');
    config(['app.debug' => false, 'session.secure' => true, 'services.turnstile.secret_key' => 'secreto']); // requisitos de arranque en producción
    (new AppServiceProvider(app()))->boot();

    $valida = fn (string $clave) => Validator::make(['password' => $clave], ['password' => Password::defaults()])->passes();

    expect($valida('password1'))->toBeFalse()
        ->and($valida('solominusculas-largas'))->toBeFalse()
        ->and($valida('Bodega#Segura-2026'))->toBeTrue();
})->skip(fn () => ! class_exists(AppServiceProvider::class));

// ── CORS y órdenes de compra (S-L5, S-L6) ────────────────────────────────────

test('S-L5: la API no autoriza llamadas desde otros dominios', function () {
    $this->withHeaders(['Origin' => 'https://otro-sitio.example', 'Access-Control-Request-Method' => 'GET'])
        ->options('/api/storefront/products')
        ->assertHeader('Access-Control-Allow-Origin', config('app.url')); // nunca el origen ajeno: el navegador bloquea

    $this->withHeaders(['Origin' => config('app.url'), 'Access-Control-Request-Method' => 'GET'])
        ->options('/api/storefront/products')
        ->assertHeader('Access-Control-Allow-Origin', config('app.url'));
});

test('S-L6: dos órdenes de compra seguidas no chocan por el número', function () {
    $admin = staffUser('administrator', ['branch_id' => $this->branch->id]);
    $product = makeProduct($this->branch);
    $provider = Provider::create([
        'id_products' => $product->id, 'ruc' => '20123456789', 'company_name' => 'Distribuidora',
        'contact_person' => 'Ana', 'phone' => 999999999, 'email' => 'd@example.com', 'address' => 'Lima',
        'category' => 'wholesaler', 'description_products' => 'Abarrotes', 'status' => 'active',
    ]);
    $orden = ['id_provider' => $provider->id, 'items' => [['id_products' => $product->id, 'quantity' => 2]]];

    $this->actingAs($admin)->post(route('buys.order'), $orden)->assertSessionHasNoErrors();
    $this->actingAs($admin)->post(route('buys.order'), $orden)->assertSessionHasNoErrors();

    expect(Buy::where('voucher_number', 'like', 'ORDER-%')->count())->toBe(2);
});
