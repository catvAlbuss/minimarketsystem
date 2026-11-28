<?php

use App\Mail\OrderPlaced;
use App\Models\Customer;
use App\Models\Sale;
use App\Models\User;
use App\Tenancy\TenantContext;
use Database\Seeders\SystemSeeder;
use Illuminate\Support\Facades\Mail;
use Inertia\Testing\AssertableInertia as Assert;

/*
 * Compra sin cuenta (como las grandes cadenas): el contacto es obligatorio, el pedido trae un enlace
 * de seguimiento y, si dejó correo, le llega el detalle.
 */

beforeEach(function () {
    $this->seed(SystemSeeder::class);
    $this->branch = makeBranch('Tienda');
    $this->producto = makeProduct($this->branch, ['name' => 'Arroz Costeño', 'unit_price' => 5, 'stock' => 10]);
});

function pedirSinCuenta(object $test, array $customer = [])
{
    return $test->postJson('/api/storefront/checkout', [
        'branch_id' => $test->branch->id,
        'items' => [['product_id' => $test->producto->id, 'quantity' => 2]],
        ...contacto($customer),
    ]);
}

test('sin nombre ni celular no hay pedido: es a quien la tienda contacta', function () {
    $this->postJson('/api/storefront/checkout', [
        'branch_id' => $this->branch->id,
        'items' => [['product_id' => $this->producto->id, 'quantity' => 1]],
    ])->assertUnprocessable()->assertJsonValidationErrors(['customer']);

    pedirSinCuenta($this, ['phone' => '12345'])->assertUnprocessable()
        ->assertJsonValidationErrors(['customer.phone']);

    expect(Sale::count())->toBe(0);
});

test('el pedido devuelve su enlace de seguimiento y la página muestra el estado', function () {
    $url = pedirSinCuenta($this)->assertCreated()->json('data.tracking_url');
    $sale = Sale::sole();

    expect($url)->toEndWith('/pedido/'.$sale->tracking_token)
        ->and($sale->contact_phone)->toBe('987654321');

    $this->get('/pedido/'.$sale->tracking_token)->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('storefront/OrderTracking')
            ->where('order.code', $sale->voucher_number)
            ->where('order.status_label', 'Recibido')
            ->where('order.items.0.name', 'Arroz Costeño')
            ->missing('order.contact_phone'));
});

test('un token inventado o de otra tienda no muestra nada', function () {
    pedirSinCuenta($this)->assertCreated();
    $token = Sale::sole()->tracking_token;

    $this->get('/pedido/'.str_repeat('a', 40))->assertNotFound();
    $this->get('/pedido/corto')->assertNotFound();

    $otra = $this->createTenant('otra');
    app(TenantContext::class)->run($otra, fn () => $this->seed(SystemSeeder::class));
    $this->get('http://otra.hyper.localhost/pedido/'.$token)->assertNotFound();
});

test('si deja su correo le llega el detalle en cola; si no, no se envía nada', function () {
    Mail::fake();

    pedirSinCuenta($this)->assertCreated()->assertJsonPath('data.emailed', false);
    Mail::assertNothingQueued();

    pedirSinCuenta($this, ['email' => 'carmen@example.com'])->assertCreated()->assertJsonPath('data.emailed', true);
    Mail::assertQueued(OrderPlaced::class, fn (OrderPlaced $mail) => $mail->hasTo('carmen@example.com') && $mail->queue === 'mail');
});

test('una factura con RUC nuevo se registra sin crear ficha de cliente con el RUC como DNI', function () {
    $antes = Customer::count();

    $this->postJson('/api/storefront/checkout', [
        'branch_id' => $this->branch->id,
        'items' => [['product_id' => $this->producto->id, 'quantity' => 1]],
        'voucher' => 'invoice',
        ...contacto(['dni' => '20123456789']),
    ])->assertCreated();

    expect(Customer::count())->toBe($antes)
        ->and(Sale::sole()->contact_document)->toBe('20123456789');
});

test('el token de seguimiento no sale en el modelo; solo en Mis pedidos del dueño del pedido', function () {
    pedirSinCuenta($this)->assertCreated();
    $sale = Sale::sole();

    expect($sale->toArray())->not->toHaveKey('tracking_token');

    $cliente = User::factory()->create();
    $propio = Customer::create(['dni' => '41234567', 'name' => 'Carmen', 'last_name' => 'Rojas', 'birthday' => '1990-01-01',
        'email' => $cliente->email, 'phone' => '987654321', 'address' => 'Lima', 'user_id' => $cliente->id]);
    $sale->update(['id_customers' => $propio->id]);

    $this->actingAs($cliente)->get(route('sales.my-orders'))->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('orders.data.0.tracking_token', $sale->tracking_token));
});
