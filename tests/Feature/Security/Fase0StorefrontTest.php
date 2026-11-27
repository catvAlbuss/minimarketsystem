<?php

use App\Models\Customer;
use App\Models\Products;
use App\Models\Sale;
use App\Notifications\StorefrontSalePending;
use Database\Seeders\SystemSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;

/*
 * Regresiones del bloque 4 de la Fase 0: storefront público (docs/12-fase-0-seguridad.md).
 * Todo lo que llega a /api/storefront/checkout viene de un anónimo.
 */

beforeEach(function () {
    $this->seed(SystemSeeder::class);
    $this->branch = makeBranch('Tienda');
    $this->product = makeProduct($this->branch, ['unit_price' => 10, 'stock' => 20]);
});

function checkout(array $overrides = []): array
{
    return [
        'items' => [['product_id' => test()->product->id, 'quantity' => 1]],
        'payment_method' => 'cash',
        'voucher' => 'ticket',
        'delivery_type' => 'store',
        ...contacto(),
        ...$overrides,
    ];
}

function contact(array $overrides = []): array
{
    return ['dni' => '45678912', 'name' => 'Rosa', 'last_name' => 'Quispe', 'phone' => '987654321', ...$overrides];
}

// ── Clientes (C5, S-M1) ──────────────────────────────────────────────────────

test('C5: un anónimo no sobrescribe la ficha de un cliente existente; el contacto queda en el pedido', function () {
    $cliente = Customer::create(['dni' => '45678912', 'name' => 'Rosa', 'last_name' => 'Quispe', 'birthday' => '1990-01-01',
        'email' => 'rosa@example.com', 'phone' => '987654321', 'address' => 'Av. Real 100']);

    $this->postJson('/api/storefront/checkout', checkout([
        'delivery_type' => 'delivery',
        'delivery_distance' => 3,
        'customer' => contact(['name' => 'Atacante', 'email' => 'atacante@example.com', 'phone' => '911111111', 'address' => 'Otra dirección']),
    ]))->assertCreated();

    expect($cliente->fresh()->only(['name', 'email', 'phone', 'address']))->toBe([
        'name' => 'Rosa', 'email' => 'rosa@example.com', 'phone' => '987654321', 'address' => 'Av. Real 100',
    ]);

    // B2: un DNI ya registrado no recibe pedidos anónimos en su ficha: va al invitado.
    $sale = Sale::latest('id')->first();
    expect($sale->customer->email)->toBe('guest@minimarket.local')
        ->and($cliente->sales()->count())->toBe(0)
        ->and($sale->contact_name)->toBe('Atacante Quispe')
        ->and($sale->contact_phone)->toBe('911111111')
        ->and($sale->customer_address)->toBe('Otra dirección');
});

test('C5: un pedido anónimo con el DNI de una cuenta registrada no entra en el historial de esa cuenta', function () {
    $cuenta = staffUser('cliente');
    $ficha = Customer::create(['user_id' => $cuenta->id, 'dni' => '45678912', 'name' => 'Rosa', 'last_name' => 'Quispe',
        'birthday' => '1990-01-01', 'email' => 'rosa@example.com', 'phone' => '987654321', 'address' => 'Lima']);

    $this->postJson('/api/storefront/checkout', checkout(['customer' => contact()]))->assertCreated();

    expect($ficha->sales()->count())->toBe(0)
        ->and(Sale::latest('id')->first()->customer->email)->toBe('guest@minimarket.local');
});

test('S-M1: customer.id enviado por el navegador se ignora', function () {
    $otro = Customer::create(['dni' => '11223344', 'name' => 'Luis', 'last_name' => 'Paz', 'birthday' => '1990-01-01',
        'email' => 'luis@example.com', 'phone' => '988777666', 'address' => 'Lima']);

    $this->postJson('/api/storefront/checkout', checkout(['customer' => [...contact(), 'id' => $otro->id]]))->assertCreated();

    expect($otro->sales()->count())->toBe(0);
});

test('un DNI nuevo crea la ficha; un email ya usado no rompe el pedido', function () {
    Customer::create(['dni' => '11223344', 'name' => 'Luis', 'last_name' => 'Paz', 'birthday' => '1990-01-01',
        'email' => 'compartido@example.com', 'phone' => '988777666', 'address' => 'Lima']);

    $this->postJson('/api/storefront/checkout', checkout(['customer' => contact(['email' => 'compartido@example.com'])]))
        ->assertCreated();

    expect(Customer::where('dni', '45678912')->sole()->email)->toBe('45678912@cliente.local');
});

// ── Stock y abuso (S-H12) ────────────────────────────────────────────────────

test('S-H12: el mismo producto en varias líneas se suma para controlar el stock', function () {
    config(['storefront.max_quantity_per_product' => 50, 'storefront.max_pending_share' => 1.0]);
    $this->postJson('/api/storefront/checkout', checkout([
        'items' => [
            ['product_id' => $this->product->id, 'quantity' => 15],
            ['product_id' => $this->product->id, 'quantity' => 15],
        ],
    ]))->assertConflict();

    expect(stockOf($this->product))->toBe(20)
        ->and(Sale::count())->toBe(0);
});

test('S-H12: hay tope de unidades por producto', function () {
    config(['storefront.max_quantity_per_product' => 5]);

    $this->postJson('/api/storefront/checkout', checkout([
        'items' => [['product_id' => $this->product->id, 'quantity' => 3], ['product_id' => $this->product->id, 'quantity' => 3]],
    ]))->assertUnprocessable()->assertJsonValidationErrors('items');

    expect(stockOf($this->product))->toBe(20);
});

test('S-H12: los pedidos por IP están limitados', function () {
    config(['storefront.rate_limit.per_minute' => 2]);

    $this->postJson('/api/storefront/checkout', checkout())->assertCreated();
    $this->postJson('/api/storefront/checkout', checkout())->assertCreated();
    $this->postJson('/api/storefront/checkout', checkout())->assertTooManyRequests();

    expect(stockOf($this->product))->toBe(18);
});

test('S-H12: los pedidos sin confirmar expiran y devuelven su stock una sola vez', function () {
    config(['storefront.pending_order_ttl_minutes' => 60]);
    $this->postJson('/api/storefront/checkout', checkout(['items' => [['product_id' => $this->product->id, 'quantity' => 4]]]))->assertCreated();
    $viejo = Sale::latest('id')->first();
    $this->postJson('/api/storefront/checkout', checkout(['items' => [['product_id' => $this->product->id, 'quantity' => 2]]]))->assertCreated();
    $reciente = Sale::latest('id')->first();
    expect(stockOf($this->product))->toBe(14);

    $this->travel(61)->minutes();
    Sale::whereKey($reciente->id)->update(['created_at' => now()]); // sigue dentro del plazo

    $this->artisan('storefront:expire-pending')->assertSuccessful();
    $this->artisan('storefront:expire-pending')->assertSuccessful(); // idempotente

    expect($viejo->fresh()->status)->toBe('expired')
        ->and($viejo->fresh()->expired_at)->not->toBeNull()
        ->and($reciente->fresh()->status)->toBe('pending_activation')
        ->and(stockOf($this->product))->toBe(18);
});

test('S-H12: un pedido ya aprobado no expira', function () {
    $this->postJson('/api/storefront/checkout', checkout(['items' => [['product_id' => $this->product->id, 'quantity' => 4]]]))->assertCreated();
    Sale::latest('id')->first()->update(['status' => 'processing']);

    $this->travel(1)->days();
    $this->artisan('storefront:expire-pending');

    expect(Sale::latest('id')->first()->status)->toBe('processing')
        ->and(stockOf($this->product))->toBe(16);
});

// ── Delivery (S-M11) ─────────────────────────────────────────────────────────

test('S-M11: la distancia de delivery es obligatoria y acotada; la tarifa la calcula el servidor', function () {
    config(['storefront.delivery' => ['base_fee' => 2.0, 'fee_per_km' => 0.5, 'min_km' => 1, 'max_km' => 10]]);
    $delivery = fn (array $extra) => checkout(['delivery_type' => 'delivery', 'customer' => contact(['address' => 'Jr. Lima 1']), ...$extra]);

    $this->postJson('/api/storefront/checkout', $delivery([]))->assertJsonValidationErrors('delivery_distance');
    $this->postJson('/api/storefront/checkout', $delivery(['delivery_distance' => 0]))->assertJsonValidationErrors('delivery_distance');
    $this->postJson('/api/storefront/checkout', $delivery(['delivery_distance' => 50]))->assertJsonValidationErrors('delivery_distance');
    $this->postJson('/api/storefront/checkout', checkout(['delivery_type' => 'delivery', 'delivery_distance' => 3, 'customer' => contact()]))
        ->assertJsonValidationErrors('customer.address');

    $this->postJson('/api/storefront/checkout', $delivery(['delivery_distance' => 4, 'delivery_fee' => 0]))
        ->assertCreated()
        ->assertJsonPath('data.delivery_fee', 4)       // 2 + 4 × 0.5; delivery_fee del navegador se ignora
        ->assertJsonPath('data.total', 14);            // 10 + 4
});

// ── Captura de pago (S-L1) ───────────────────────────────────────────────────

test('S-L1: la captura de pago se guarda en disco privado y solo la ve el personal de esa sucursal', function () {
    Storage::fake('local');
    Storage::fake('public');

    $this->post('/api/storefront/checkout', [...contacto(),
        'items' => json_encode([['product_id' => $this->product->id, 'quantity' => 1]]),
        'payment_method' => 'yape',
        'operation_number' => '123456',
        'payment_capture' => UploadedFile::fake()->image('pago.jpg'),
    ], ['Accept' => 'application/json'])->assertCreated();

    $sale = Sale::latest('id')->first();
    Storage::disk('local')->assertExists($sale->payment_capture);
    expect(Storage::disk('public')->allFiles())->toBeEmpty();

    $this->actingAs(staffUser('cashier', ['branch_id' => $this->branch->id]))
        ->get(route('sales.payment-capture', $sale))
        ->assertOk()
        ->assertHeader('Cache-Control', 'no-store, private');

    $this->actingAs(staffUser('cashier', ['branch_id' => makeBranch('Otra')->id]))
        ->get(route('sales.payment-capture', $sale))
        ->assertForbidden();
});

test('S-L1: solo se aceptan imágenes, y si el pedido falla la captura se borra', function () {
    Storage::fake('local');

    $this->post('/api/storefront/checkout', [...contacto(),
        'items' => json_encode([['product_id' => $this->product->id, 'quantity' => 1]]),
        'payment_capture' => UploadedFile::fake()->create('pago.svg', 10, 'image/svg+xml'),
    ], ['Accept' => 'application/json'])->assertJsonValidationErrors('payment_capture');

    $this->post('/api/storefront/checkout', [...contacto(),
        'items' => json_encode([['product_id' => $this->product->id, 'quantity' => 999]]),
        'payment_capture' => UploadedFile::fake()->image('pago.png'),
    ], ['Accept' => 'application/json']);

    expect(Storage::disk('local')->allFiles())->toBeEmpty();
});

// ── Notificaciones (C6) ──────────────────────────────────────────────────────

test('C6: el aviso de pedido llega solo al personal activo que puede confirmarlo en esa sucursal', function () {
    Notification::fake();
    $cajeroTienda = staffUser('cashier', ['branch_id' => $this->branch->id]);
    $root = staffUser('root');
    $cajeroOtra = staffUser('cashier', ['branch_id' => makeBranch('Otra')->id]);
    $inactivo = staffUser('cashier', ['branch_id' => $this->branch->id, 'state' => 'inactive']);
    $cliente = staffUser('cliente');
    $logistica = staffUser('logistic', ['branch_id' => $this->branch->id]);

    $this->postJson('/api/storefront/checkout', checkout())->assertCreated();

    Notification::assertSentTo([$cajeroTienda, $root], StorefrontSalePending::class);
    Notification::assertNotSentTo([$cajeroOtra, $inactivo, $cliente, $logistica], StorefrontSalePending::class);
});

test('el pedido usa precios de la base de datos', function () {
    Products::whereKey($this->product->id)->update(['promotion_discount' => 20]);

    $this->postJson('/api/storefront/checkout', checkout(['items' => [['product_id' => $this->product->id, 'quantity' => 2, 'price' => 0.01]]]))
        ->assertCreated()
        ->assertJsonPath('data.total', 16); // 2 × (10 − 20 %)

    expect(Sale::latest('id')->first()->branch_id)->toBe($this->branch->id);
});

// ── Distancia calculada por el servidor (S-M11) ──────────────────────────────

test('S-M11: con ubicación de sucursal y cliente, el servidor calcula la distancia e ignora la del navegador', function () {
    config(['storefront.delivery' => ['base_fee' => 0, 'fee_per_km' => 1.0, 'min_km' => 1, 'max_km' => 10, 'road_factor' => 1.3]]);
    $this->branch->update(['lat' => -12.0464, 'lng' => -77.0428]); // Plaza Mayor de Lima

    $this->postJson('/api/storefront/checkout', checkout([
        'delivery_type' => 'delivery',
        'delivery_distance' => 1, // el navegador dice 1 km
        'customer_lat' => -12.0194, // ~3 km al norte en línea recta
        'customer_lng' => -77.0428,
        'customer' => contact(['address' => 'Jr. Prueba 123']),
    ]))->assertCreated();

    $sale = Sale::latest('id')->first();
    expect((float) $sale->delivery_distance)->toEqualWithDelta(3.9, 0.05) // 3 km × 1.3
        ->and((float) $sale->delivery_fee)->toEqualWithDelta(3.9, 0.05)
        ->and((float) $sale->customer_lat)->toBe(-12.0194);
});

test('S-M11: un cliente fuera de la zona de reparto recibe un error claro', function () {
    config(['storefront.delivery.max_km' => 5]);
    $this->branch->update(['lat' => -12.0464, 'lng' => -77.0428]);

    $this->postJson('/api/storefront/checkout', checkout([
        'delivery_type' => 'delivery',
        'customer_lat' => -12.1500, // ~11.5 km al sur
        'customer_lng' => -77.0428,
        'customer' => contact(['address' => 'Lejos 1']),
    ]))->assertUnprocessable()->assertJsonValidationErrors('delivery_distance');

    expect(Sale::count())->toBe(0);
});

test('S-M11: si la sucursal no tiene ubicación, hace falta indicar la distancia', function () {
    $this->postJson('/api/storefront/checkout', checkout([
        'delivery_type' => 'delivery',
        'customer_lat' => -12.0194,
        'customer_lng' => -77.0428,
        'customer' => contact(['address' => 'Jr. Prueba 123']),
    ]))->assertJsonValidationErrors('delivery_distance');
});

test('B3: la API pública no expone el stock exacto', function () {
    setStock($this->product, $this->branch, 3);

    $this->getJson('/api/storefront/products?branch_id='.$this->branch->id)
        ->assertOk()
        ->assertJsonPath('data.0.availability', 'low')
        ->assertJsonPath('data.0.max_quantity', config('storefront.max_quantity_per_product')) // no revela el stock
        ->assertJsonMissingPath('data.0.stock');
});

test('B5: un pedido con el pago ya subido tiene más tiempo antes de expirar; las capturas viejas se purgan', function () {
    Storage::fake('local');
    config(['storefront.pending_order_ttl_minutes' => 60, 'storefront.pending_with_payment_ttl_minutes' => 1440]);

    $this->post('/api/storefront/checkout', [...contacto(),
        'items' => json_encode([['product_id' => $this->product->id, 'quantity' => 1]]),
        'payment_method' => 'yape',
        'operation_number' => '987654',
        'payment_capture' => UploadedFile::fake()->image('pago.jpg'),
    ], ['Accept' => 'application/json'])->assertCreated();
    $pagado = Sale::latest('id')->first();

    $this->travel(2)->hours();
    $this->artisan('storefront:expire-pending');
    expect($pagado->fresh()->status)->toBe('pending_activation');

    $this->travel(1)->days();
    $this->artisan('storefront:expire-pending');
    expect($pagado->fresh()->status)->toBe('expired');
    Storage::disk('local')->assertExists($pagado->fresh()->payment_capture); // evidencia para reembolso

    $this->travel(31)->days();
    $this->artisan('storefront:expire-pending');
    expect($pagado->fresh()->payment_capture)->toBeNull()
        ->and(Storage::disk('local')->allFiles())->toBeEmpty();
});

test('M1: una captura sin número de operación no alarga la reserva', function () {
    Storage::fake('local');
    config(['storefront.pending_order_ttl_minutes' => 60]);

    $this->post('/api/storefront/checkout', [...contacto(),
        'items' => json_encode([['product_id' => $this->product->id, 'quantity' => 1]]),
        'payment_method' => 'yape',
        'payment_capture' => UploadedFile::fake()->image('cualquiera.jpg'),
    ], ['Accept' => 'application/json'])->assertCreated();

    $this->travel(2)->hours();
    $this->artisan('storefront:expire-pending');

    expect(Sale::latest('id')->first()->status)->toBe('expired');
});

test('M1: una misma IP no puede acaparar la web con pedidos pendientes', function () {
    config(['storefront.max_pending_units_per_ip' => 30, 'storefront.max_pending_share' => 1.0]);
    $this->withoutMiddleware(ThrottleRequests::class);
    $pedido = fn (int $cantidad) => [...contacto(), 'items' => [['product_id' => $this->product->id, 'quantity' => $cantidad]]];
    setStock($this->product, $this->branch, 100);

    $this->postJson('/api/storefront/checkout', $pedido(20))->assertCreated();
    $this->postJson('/api/storefront/checkout', $pedido(10))->assertCreated();
    $this->postJson('/api/storefront/checkout', $pedido(1))->assertConflict();

    // Otra persona (otra IP) sí puede comprar.
    $this->withServerVariables(['REMOTE_ADDR' => '10.0.0.99'])
        ->postJson('/api/storefront/checkout', $pedido(1))->assertCreated();
});

test('el catálogo público expone la ubicación de la sucursal y la tarifa vigente', function () {
    $this->branch->update(['lat' => -12.0464, 'lng' => -77.0428]);

    $this->getJson('/api/storefront/branches')
        ->assertOk()
        ->assertJsonPath('meta.delivery.fee_per_km', config('storefront.delivery.fee_per_km'))
        ->assertJsonFragment(['id' => $this->branch->id, 'lat' => -12.0464, 'lng' => -77.0428]);
});

test('la ubicación de una sucursal se registra con latitud y longitud juntas', function () {
    $root = staffUser('root');
    $datos = ['id_users' => $root->id, 'name' => 'Centro', 'address' => 'Jr. Lima 1', 'opening_time' => '08:00',
        'closing_time' => '22:00', 'state' => 'active'];

    $this->actingAs($root)->put(route('branches.update', $this->branch), [...$datos, 'lat' => -12.0464])
        ->assertSessionHasErrors('lng');
    $this->actingAs($root)->put(route('branches.update', $this->branch), [...$datos, 'lat' => -12.0464, 'lng' => -77.0428])
        ->assertSessionHasNoErrors();

    expect($this->branch->fresh()->only(['lat', 'lng']))->toBe(['lat' => -12.0464, 'lng' => -77.0428]);
});

// ── CAPTCHA (Turnstile) ──────────────────────────────────────────────────────

test('CAPTCHA: sin clave configurada está desactivado', function () {
    config(['services.turnstile.secret_key' => null]);
    Http::fake();

    $this->postJson('/api/storefront/checkout', checkout())->assertCreated();

    Http::assertNothingSent();
});

test('CAPTCHA: con clave, el pedido exige un token válido de Cloudflare', function () {
    config(['services.turnstile.secret_key' => 'secreto']);
    Http::fake([
        'challenges.cloudflare.com/*' => fn ($request) => Http::response([
            'success' => $request['response'] === 'token-bueno',
        ]),
    ]);

    $this->postJson('/api/storefront/checkout', checkout())->assertJsonValidationErrors('captcha_token');
    $this->postJson('/api/storefront/checkout', checkout(['captcha_token' => 'token-falso']))->assertJsonValidationErrors('captcha_token');
    $this->postJson('/api/storefront/checkout', checkout(['captcha_token' => 'token-bueno']))->assertCreated();

    Http::assertSent(fn ($request) => $request['secret'] === 'secreto');
    expect(Sale::count())->toBe(1);
});

test('CAPTCHA: si Cloudflare no responde, el pedido no se bloquea', function () {
    config(['services.turnstile.secret_key' => 'secreto']);
    Http::fake(['challenges.cloudflare.com/*' => Http::failedConnection()]);

    $this->postJson('/api/storefront/checkout', checkout(['captcha_token' => 'cualquiera']))->assertCreated();
});
