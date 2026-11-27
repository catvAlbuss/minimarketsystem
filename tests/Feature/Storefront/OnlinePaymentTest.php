<?php

use App\Models\PaymentGatewaySetting;
use App\Models\Sale;
use Database\Seeders\SystemSeeder;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia as Assert;

/*
 * Pago en línea con Culqi (docs/14): cada minimarket con sus llaves; simulador para probar en local.
 */

beforeEach(function () {
    $this->seed(SystemSeeder::class);
    $this->branch = makeBranch('Tienda');
    $this->producto = makeProduct($this->branch, ['unit_price' => 12.5, 'stock' => 10]);
    PaymentGatewaySetting::create(['provider' => 'culqi', 'public_key' => 'pk_test_abcdefgh123', 'secret_key' => 'sk_test_secreto12345', 'enabled' => true]);
});

function pagarEnLinea(object $test, string $token)
{
    return $test->postJson('/api/storefront/checkout', [...contacto(),
        'branch_id' => $test->branch->id,
        'items' => [['product_id' => $test->producto->id, 'quantity' => 2]],
        'payment_method' => 'card',
        'payment_token' => $token,
        'payer_email' => 'cliente@example.com',
    ]);
}

test('simulador: un token de prueba paga el pedido y guarda la referencia', function () {
    config(['services.payments_driver' => 'fake']);

    pagarEnLinea($this, 'tkn_test_ok')->assertCreated();

    $sale = Sale::sole();
    expect($sale->payment_reference)->toStartWith('chr_fake_')
        ->and($sale->paid_at)->not->toBeNull()
        ->and(stockOf($this->producto, $this->branch))->toBe(8);
});

test('simulador: un pago rechazado anula el pedido y devuelve el stock', function () {
    config(['services.payments_driver' => 'fake']);

    pagarEnLinea($this, 'tkn_test_declined')->assertStatus(402)->assertJsonPath('message', fn ($m) => str_contains($m, 'rechazada'));

    expect(Sale::sole()->status)->toBe('rejected')
        ->and(stockOf($this->producto, $this->branch))->toBe(10);
});

test('Culqi real: cobra el monto que decide el servidor con la llave secreta de la tienda', function () {
    config(['services.payments_driver' => 'culqi']);
    Http::fake(['api.culqi.com/v2/charges' => Http::response(['object' => 'charge', 'id' => 'chr_test_123', 'amount' => 2500], 201)]);

    pagarEnLinea($this, 'tkn_test_abc')->assertCreated();

    Http::assertSent(fn ($request) => $request->hasHeader('Authorization', 'Bearer sk_test_secreto12345')
        && $request['amount'] === 2500 && $request['currency_code'] === 'PEN' && $request['source_id'] === 'tkn_test_abc');
    expect(Sale::sole()->payment_reference)->toBe('chr_test_123');
});

test('Culqi real: rechazo con mensaje para el cliente, monto distinto o sin respuesta no dejan el pedido pagado', function (Closure $respuesta) {
    config(['services.payments_driver' => 'culqi']);
    Http::fake(['api.culqi.com/v2/charges' => $respuesta]);

    pagarEnLinea($this, 'tkn_test_abc')->assertStatus(402);

    expect(Sale::sole()->status)->toBe('rejected')->and(Sale::sole()->paid_at)->toBeNull()
        ->and(stockOf($this->producto, $this->branch))->toBe(10);
})->with([
    'rechazo' => [fn () => Http::response(['object' => 'error', 'user_message' => 'Tu tarjeta no tiene fondos suficientes.'], 402)],
    'monto distinto' => [fn () => Http::response(['object' => 'charge', 'id' => 'chr_x', 'amount' => 100], 201)],
    'sin respuesta' => [fn () => throw new ConnectionException('timeout')],
]);

test('sin pasarela activa no se acepta un pago en línea (ni se aparta stock)', function () {
    PaymentGatewaySetting::query()->update(['enabled' => false]);

    pagarEnLinea($this, 'tkn_test_ok')->assertUnprocessable();
    expect(Sale::count())->toBe(0);
});

test('la tienda online solo recibe la llave pública; la secreta no sale nunca', function () {
    $json = $this->getJson('/api/storefront/branches')->assertOk()
        ->assertJsonPath('meta.payments.online', true)
        ->assertJsonPath('meta.payments.public_key', 'pk_test_abcdefgh123')
        ->assertJsonPath('meta.payments.test_mode', true)
        ->getContent();

    expect($json)->not->toContain('sk_test_secreto12345');

    $this->actingAs(staffUser('root'))->get(route('payments.edit'))
        ->assertInertia(fn (Assert $page) => $page->component('settings/Payments')
            ->where('settings.secret_hint', 'sk_test_••••2345')
            ->missing('settings.secret_key'));
});

test('las llaves se validan: formato de Culqi y mismo modo; solo la administración general', function () {
    $admin = staffUser('administrator', ['branch_id' => $this->branch->id]);
    $this->actingAs($admin)->put(route('payments.update'), ['public_key' => 'pk_test_abcdefgh123', 'enabled' => true])->assertForbidden();

    $root = staffUser('root');
    $this->actingAs($root)->put(route('payments.update'), ['public_key' => 'mi-llave', 'enabled' => true])->assertSessionHasErrors('public_key');
    $this->actingAs($root)->put(route('payments.update'), [
        'public_key' => 'pk_live_abcdefgh123', 'secret_key' => 'sk_test_otra12345678', 'enabled' => true,
    ])->assertSessionHasErrors('secret_key');

    // Sin secret_key se conserva la guardada.
    $this->actingAs($root)->put(route('payments.update'), ['public_key' => 'pk_test_nuevaaaa123', 'enabled' => true])->assertSessionHasNoErrors();
    expect(PaymentGatewaySetting::sole()->secret_key)->toBe('sk_test_secreto12345');
});
