<?php

use App\Models\Buy;
use App\Models\CashSession;
use App\Models\Customer;
use App\Models\Expense;
use App\Models\Provider;
use App\Models\SaleDetail;
use Database\Seeders\SystemSeeder;
use Inertia\Testing\AssertableInertia as Assert;

/*
 * Rentabilidad para gerencia: costo de lo vendido, gastos externos y ganancia neta; panel por rol.
 */

beforeEach(function () {
    $this->seed(SystemSeeder::class);
    $this->branch = makeBranch('Tienda');
    // Precio al público S/ 10 (IGV incluido), costo S/ 6.
    $this->producto = makeProduct($this->branch, ['unit_price' => 10, 'cost_price' => 6, 'stock' => 100]);
    $this->cajero = staffUser('cashier', ['branch_id' => $this->branch->id]);
});

function vender(object $test, int $cantidad, string $metodo = 'cash')
{
    return $test->actingAs($test->cajero)->postJson(route('sales.store'), [
        'id_customers' => Customer::first()->id, 'payment_method' => $metodo, 'voucher' => 'ticket',
        'items' => [['id' => $test->producto->id, 'quantity' => $cantidad]],
    ])->assertOk();
}

test('cada venta guarda el costo y el nombre del producto de ese momento', function () {
    vender($this, 2);
    $this->producto->update(['cost_price' => 99, 'name' => 'Otro nombre']);

    $detalle = SaleDetail::sole();
    expect((float) $detalle->unit_cost)->toBe(6.0)
        ->and($detalle->product_name)->not->toBe('Otro nombre');
});

test('al recibir una compra el costo del producto pasa a ser el promedio ponderado', function () {
    $provider = Provider::create(['id_products' => $this->producto->id, 'ruc' => '20123456789', 'company_name' => 'Distribuidora',
        'contact_person' => 'Ana', 'phone' => 999999999, 'email' => 'd@example.com', 'address' => 'Lima', 'category' => 'wholesaler',
        'description_products' => 'Abarrotes', 'status' => 'active']);
    $admin = staffUser('administrator', ['branch_id' => $this->branch->id]);

    // 100 unidades a S/ 6 + 100 a S/ 8 = promedio S/ 7.
    $this->actingAs($admin)->post(route('buys.order'), [
        'id_provider' => $provider->id, 'items' => [['id_products' => $this->producto->id, 'quantity' => 100, 'unit_cost' => 8]],
    ])->assertSessionHasNoErrors();
    $buy = Buy::sole();
    expect((float) $buy->total)->toBe(800.0);

    $this->actingAs($admin)->put(route('buys.update', $buy), [
        'id_provider' => $provider->id, 'total' => $buy->total, 'payment_method' => 'cash', 'payment_status' => 'delivered',
    ])->assertSessionHasNoErrors();

    expect((float) $this->producto->fresh()->cost_price)->toBe(7.0)
        ->and(stockOf($this->producto, $this->branch))->toBe(200);
});

test('un gasto pagado desde la caja se descuenta del efectivo esperado en el arqueo', function () {
    $this->actingAs($this->cajero)->post(route('cash.open'), ['opening_amount' => 50]);
    vender($this, 3); // S/ 30 en efectivo

    $this->actingAs($this->cajero)->post(route('expenses.store'), [
        'category' => 'food', 'amount' => 12.5, 'description' => 'Almuerzo', 'from_cash' => true,
    ])->assertSessionHasNoErrors();
    $this->actingAs($this->cajero)->post(route('expenses.store'), [
        'category' => 'transport', 'amount' => 500, 'description' => 'Más de lo que hay', 'from_cash' => true,
    ])->assertSessionHasErrors('amount');

    $session = CashSession::sole();
    expect($session->expectedCash())->toBe(67.5); // 50 + 30 − 12.5

    $this->actingAs($this->cajero)->post(route('cash.close', $session), ['counted_cash' => 67.5]);
    expect((float) $session->fresh()->difference)->toBe(0.0)
        ->and($session->fresh()->totals['expenses']['total'])->toBe(12.5);
});

test('sin caja abierta el cajero no registra gastos; la administración sí, fuera de la caja', function () {
    $this->actingAs($this->cajero)->post(route('expenses.store'), [
        'category' => 'food', 'amount' => 10, 'description' => 'Almuerzo', 'from_cash' => true,
    ])->assertSessionHasErrors('from_cash');
    $this->actingAs($this->cajero)->post(route('expenses.store'), [
        'category' => 'services', 'amount' => 10, 'description' => 'Luz', 'from_cash' => false,
    ])->assertForbidden();

    $admin = staffUser('administrator', ['branch_id' => $this->branch->id]);
    $this->actingAs($admin)->post(route('expenses.store'), [
        'category' => 'services', 'amount' => 80, 'description' => 'Luz del mes', 'from_cash' => false,
    ])->assertSessionHasNoErrors();

    expect(Expense::sole()->cash_session_id)->toBeNull()->and(Expense::sole()->branch_id)->toBe($this->branch->id);
});

test('gerencia ve la ganancia neta: ventas − costo − gastos, por sede y con el cuadre de caja', function () {
    vender($this, 5); // ingreso 50, costo 30
    $admin = staffUser('administrator', ['branch_id' => $this->branch->id]);
    $this->actingAs($admin)->post(route('expenses.store'), ['category' => 'food', 'amount' => 8, 'description' => 'Almuerzo', 'from_cash' => false]);

    $this->actingAs(staffUser('managment'))->get(route('dashboard'))
        ->assertInertia(fn (Assert $page) => $page->where('view', 'executive')
            ->where('executive.today.revenue', 50)
            ->where('executive.today.cost', 30)
            ->where('executive.today.gross', 20)
            ->where('executive.today.expenses', 8)
            ->where('executive.today.net', 12)
            ->where('executive.branches', fn ($branches) => collect($branches)->firstWhere('id', $this->branch->id)['net'] === 12)
            ->has('executive.days', 14));
});

test('cada rol ve su panel: caja ve su turno, logística el stock', function () {
    $this->actingAs($this->cajero)->post(route('cash.open'), ['opening_amount' => 20]);
    vender($this, 1);

    $this->actingAs($this->cajero)->get(route('dashboard'))
        ->assertInertia(fn (Assert $page) => $page->where('view', 'cashier')
            ->where('cashier.session.expected_cash', 30)
            ->where('cashier.my_sales_today', 1)
            ->where('executive', null));

    $logistica = staffUser('logistic', ['branch_id' => $this->branch->id]);
    setStock($this->producto, $this->branch, 2);
    $this->actingAs($logistica)->get(route('dashboard'))
        ->assertInertia(fn (Assert $page) => $page->where('view', 'logistics')->has('logistics.low_stock', 1));
});

test('«Tu inversión»: lo invertido este mes, lo que vale el almacén y los productos sin costo', function () {
    $sinCosto = makeProduct($this->branch, ['code' => '7751271000024', 'name' => 'Pan', 'unit_price' => 1, 'cost_price' => 0, 'stock' => 10]);
    $admin = staffUser('administrator', ['branch_id' => $this->branch->id]);
    // Llegan 20 a S/ 6: invertido 120; el almacén queda en 120 unidades a S/ 6 (más 10 panes sin costo).
    $this->actingAs($admin)->postJson(route('buys.receive.store'), [
        'items' => [['id_products' => $this->producto->id, 'quantity' => 20, 'cost' => 6]],
    ])->assertCreated();

    $this->actingAs(staffUser('managment'))->get(route('dashboard'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('executive.investment.month', 120)
            ->where('executive.investment.stock.at_cost', 720)
            ->where('executive.investment.stock.at_price', 1210)
            ->where('executive.investment.stock.to_earn', 490)
            ->where('executive.investment.stock.without_cost', 1));

    $this->actingAs($admin)->get(route('products.index', ['without_cost' => 1]))
        ->assertInertia(fn (Assert $page) => $page
            ->has('products.data', 1)
            ->where('products.data.0.id', $sinCosto->id));
});
