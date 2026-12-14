<?php

use App\Models\CashSession;
use App\Models\Customer;
use App\Models\Sale;
use Database\Seeders\SystemSeeder;
use Inertia\Testing\AssertableInertia as Assert;

/*
 * Pago dividido (docs/04 §16): una parte en Yape/Plin/tarjeta y otra en efectivo, sin descuadrar la caja.
 */

beforeEach(function () {
    $this->seed(SystemSeeder::class);
    $this->branch = makeBranch('Tienda');
    $this->producto = makeProduct($this->branch, ['unit_price' => 18.5, 'stock' => 100]);
    $this->cajero = staffUser('cashier', ['branch_id' => $this->branch->id]);
    $this->actingAs($this->cajero)->post(route('cash.open'), ['opening_amount' => 100])->assertSessionHasNoErrors();
});

function venderDividido(object $test, ?array $payments, string $method = 'cash')
{
    return $test->actingAs($test->cajero)->postJson(route('sales.store'), [
        'id_customers' => Customer::first()->id, 'payment_method' => $method, 'voucher' => 'ticket',
        'items' => [['id' => $test->producto->id, 'quantity' => 1]], 'payments' => $payments,
    ]);
}

test('cada parte entra en su medio y la caja cuadra al cerrar', function () {
    venderDividido($this, [['method' => 'yape', 'amount' => 10], ['method' => 'cash', 'amount' => 8.5]])->assertOk();
    venderDividido($this, null)->assertOk(); // S/ 18.50 en efectivo
    $session = CashSession::sole();

    expect(Sale::oldest('id')->first()->payment_method)->toBe('yape'); // el de mayor monto
    $this->actingAs($this->cajero)->get(route('cash.index'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('current.sales_count', 2)
            ->where('current.totals.yape', ['count' => 1, 'total' => 10])
            ->where('current.totals.cash', ['count' => 2, 'total' => 27])
            ->where('current.expected_cash', 127));

    $this->actingAs($this->cajero)->post(route('cash.close', $session), ['counted_cash' => 127])->assertSessionHasNoErrors();
    expect((float) $session->fresh()->difference)->toBe(0.0);
});

test('si las partes no suman el total, la venta no se registra', function () {
    venderDividido($this, [['method' => 'yape', 'amount' => 10], ['method' => 'cash', 'amount' => 8]])
        ->assertUnprocessable()->assertJsonValidationErrors('payments');

    expect(Sale::count())->toBe(0);
});

test('no acepta un medio repetido, un monto en cero ni una sola parte', function (array $payments) {
    venderDividido($this, $payments)->assertUnprocessable();

    expect(Sale::count())->toBe(0);
})->with([
    'repetido' => [[['method' => 'cash', 'amount' => 10], ['method' => 'cash', 'amount' => 8.5]]],
    'en cero' => [[['method' => 'cash', 'amount' => 18.5], ['method' => 'yape', 'amount' => 0]]],
    'una parte' => [[['method' => 'cash', 'amount' => 18.5]]],
]);

test('el ticket muestra cuánto se pagó con cada medio', function () {
    venderDividido($this, [['method' => 'plin', 'amount' => 10], ['method' => 'cash', 'amount' => 8.5]])->assertOk();

    $this->actingAs($this->cajero)->get(route('sales.ticket', Sale::sole()))->assertOk()
        ->assertSeeInOrder(['Pago con Plin', 'S/ 10.00', 'Pago con Efectivo', 'S/ 8.50']);
});
