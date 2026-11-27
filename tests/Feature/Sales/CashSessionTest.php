<?php

use App\Models\CashSession;
use App\Models\Customer;
use App\Models\Sale;
use Database\Seeders\SystemSeeder;
use Inertia\Testing\AssertableInertia as Assert;

/*
 * Fase 4: turnos de caja con apertura y cierre (arqueo).
 */

beforeEach(function () {
    $this->seed(SystemSeeder::class);
    $this->branch = makeBranch('Tienda');
    $this->producto = makeProduct($this->branch, ['unit_price' => 10, 'stock' => 100]);
    $this->cajero = staffUser('cashier', ['branch_id' => $this->branch->id]);
});

function venderEn(object $test, string $metodo, int $cantidad = 1)
{
    return $test->actingAs($test->cajero)->postJson(route('sales.store'), [
        'id_customers' => Customer::first()->id, 'payment_method' => $metodo, 'voucher' => 'ticket',
        'items' => [['id' => $test->producto->id, 'quantity' => $cantidad]],
    ])->assertOk();
}

test('abrir caja, vender y cerrar con arqueo: esperado = fondo + efectivo, y la diferencia', function () {
    $this->actingAs($this->cajero)->post(route('cash.open'), ['opening_amount' => 100])->assertSessionHasNoErrors();
    $this->actingAs($this->cajero)->post(route('cash.open'), ['opening_amount' => 50])->assertSessionHasErrors('opening_amount');

    venderEn($this, 'cash', 2);  // S/ 20
    venderEn($this, 'yape', 1);  // S/ 10
    $session = CashSession::sole();
    expect(Sale::whereNotNull('cash_session_id')->count())->toBe(2);

    $this->actingAs($this->cajero)->get(route('cash.index'))
        ->assertInertia(fn (Assert $page) => $page->component('cash/Index')
            ->where('current.expected_cash', 120)
            ->where('current.totals.yape.total', 10));

    $this->actingAs($this->cajero)->post(route('cash.close', $session), ['counted_cash' => 115])->assertSessionHasNoErrors();
    $this->actingAs($this->cajero)->post(route('cash.close', $session), ['counted_cash' => 115])->assertStatus(409);

    $session->refresh();
    expect((float) $session->expected_cash)->toBe(120.0)
        ->and((float) $session->difference)->toBe(-5.0)
        ->and($session->totals['cash'])->toBe(['count' => 1, 'total' => 20])
        ->and($session->closed_by)->toBe($this->cajero->id);

    // Después del cierre, una venta nueva ya no entra en ese turno.
    venderEn($this, 'cash');
    expect(Sale::latest('id')->first()->cash_session_id)->toBeNull();
});

test('el cajero no cierra la caja de otro; el administrador de la sucursal sí', function () {
    $this->actingAs($this->cajero)->post(route('cash.open'), ['opening_amount' => 0]);
    $session = CashSession::sole();

    $otroCajero = staffUser('cashier', ['branch_id' => $this->branch->id]);
    $this->actingAs($otroCajero)->post(route('cash.close', $session), ['counted_cash' => 0])->assertForbidden();

    $adminOtra = staffUser('administrator', ['branch_id' => makeBranch('Otra')->id]);
    $this->actingAs($adminOtra)->post(route('cash.close', $session), ['counted_cash' => 0])->assertForbidden();

    $admin = staffUser('administrator', ['branch_id' => $this->branch->id]);
    $this->actingAs($admin)->post(route('cash.close', $session), ['counted_cash' => 0])->assertSessionHasNoErrors();
    expect($session->fresh()->closed_by)->toBe($admin->id);
});

test('el fondo inicial no puede ser negativo ni la caja abrirse en otra sucursal', function () {
    $this->actingAs($this->cajero)->post(route('cash.open'), ['opening_amount' => -1])->assertSessionHasErrors('opening_amount');
    $this->actingAs($this->cajero)->post(route('cash.open'), ['opening_amount' => 10, 'branch_id' => makeBranch('Otra')->id]);

    expect(CashSession::sole()->branch_id)->toBe($this->branch->id); // se ignora: es la del cajero
});
