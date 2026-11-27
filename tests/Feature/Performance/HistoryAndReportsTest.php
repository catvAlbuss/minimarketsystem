<?php

use App\Http\Controllers\BuyController;
use App\Http\Controllers\SaleController;
use App\Models\Buy;
use App\Models\Customer;
use App\Models\Provider;
use App\Models\Sale;
use App\Reports\ReportPeriod;
use Database\Seeders\SystemSeeder;
use Inertia\Testing\AssertableInertia as Assert;

/*
 * Fase 2.4: historial y reportes siempre acotados por fecha y paginados sin contar toda la historia.
 * Antes cada carga del panel y de los reportes agregaba todas las ventas del minimarket.
 */

beforeEach(function () {
    $this->seed(SystemSeeder::class);
    $this->branch = makeBranch('Tienda');
    $this->root = staffUser('root');
});

function saleOn(string $date, object $test, array $attributes = []): Sale
{
    $test->travelTo(Carbon\Carbon::parse($date.' 12:00:00'));
    $sale = makeSale($test->branch, ['status' => 'completed', 'total' => 10, ...$attributes]);
    $test->travelBack();

    return $sale;
}

test('el reporte de ventas cubre los últimos 30 días por defecto y el rango pedido, acotado a un año', function () {
    saleOn(now()->subDays(3)->toDateString(), $this);
    saleOn(now()->subDays(60)->toDateString(), $this);
    saleOn(now()->subDays(5)->toDateString(), $this, ['status' => 'expired']);

    $this->actingAs($this->root)->get(route('reports.sales'))
        ->assertInertia(fn (Assert $page) => $page->has('salesByDay', 1)
            ->where('period.to', now()->toDateString())
            ->where('period.from', now()->subDays(ReportPeriod::DEFAULT_DAYS - 1)->toDateString()));

    $this->actingAs($this->root)->get(route('reports.sales', ['from' => now()->subDays(90)->toDateString(), 'to' => now()->toDateString()]))
        ->assertInertia(fn (Assert $page) => $page->has('salesByDay', 2));

    $this->actingAs($this->root)->get(route('reports.sales', ['from' => '2000-01-01', 'to' => now()->toDateString()]))
        ->assertInertia(fn (Assert $page) => $page->where('period.from', now()->subDays(ReportPeriod::MAX_DAYS - 1)->toDateString()));
});

test('el rendimiento del mes no suma el mismo mes de años anteriores (antes usaba whereMonth)', function () {
    saleOn(now()->startOfMonth()->toDateString(), $this);
    saleOn(now()->startOfMonth()->subYear()->toDateString(), $this);

    $data = $this->actingAs($this->root)->getJson(route('analytics.staff-performance'))->assertOk()->json('data');

    expect(collect($data)->sum('sales_count'))->toBe(1);
});

test('productos más vendidos: solo ventas del período', function () {
    $reciente = saleOn(now()->subDays(2)->toDateString(), $this);
    saleOn(now()->subDays(200)->toDateString(), $this);

    $this->actingAs($this->root)->get(route('reports.products'))
        ->assertInertia(fn (Assert $page) => $page->has('topProducts', 1)
            ->where('topProducts.0.id_products', $reciente->saleDetails()->value('id_products')));
});

test('historial: 30 días por defecto, paginado sin contar y búsqueda por comprobante o DNI', function () {
    foreach (range(1, SaleController::HISTORY_PER_PAGE + 2) as $n) {
        saleOn(now()->subDays(1)->toDateString(), $this);
    }
    saleOn(now()->subDays(45)->toDateString(), $this, ['voucher_number' => 'VIEJA-1']);
    $rosa = Customer::create(['dni' => '45678912', 'name' => 'Rosa', 'last_name' => 'Q', 'birthday' => '1990-01-01',
        'email' => 'rosa@example.com', 'phone' => '999999999', 'address' => 'Lima']);
    $deRosa = saleOn(now()->toDateString(), $this, ['id_customers' => $rosa->id]);

    $this->actingAs($this->root)->get(route('sales.history'))
        ->assertInertia(fn (Assert $page) => $page->has('sales.data', SaleController::HISTORY_PER_PAGE)
            ->whereNot('sales.next_page_url', null)
            ->missing('sales.total')
            ->missing('sales.data.0.sale_details.0.product.category.branch'));

    $this->actingAs($this->root)->get(route('sales.history', ['search' => '45678912']))
        ->assertInertia(fn (Assert $page) => $page->has('sales.data', 1)->where('sales.data.0.id', $deRosa->id));

    // Una venta fuera del rango por defecto se encuentra pidiendo su fecha.
    $this->actingAs($this->root)->get(route('sales.history', ['search' => 'VIEJA-1']))
        ->assertInertia(fn (Assert $page) => $page->has('sales.data', 0));
    $this->actingAs($this->root)->get(route('sales.history', ['search' => 'VIEJA-1', 'date_from' => now()->subDays(60)->toDateString()]))
        ->assertInertia(fn (Assert $page) => $page->has('sales.data', 1));
});

test('el panel suma ventas de hoy y del mes, sin pedidos rechazados ni expirados', function () {
    saleOn(now()->toDateString(), $this, ['total' => 25]);
    saleOn(now()->toDateString(), $this, ['total' => 99, 'status' => 'rejected']);
    saleOn(now()->subYear()->toDateString(), $this, ['total' => 1000]);

    $this->actingAs($this->root)->get(route('dashboard'))
        ->assertInertia(fn (Assert $page) => $page->where('stats.today_sales', 1)
            ->where('stats.today_revenue', 25)
            ->where('stats.month_revenue', 25)
            ->missing('stats.total_revenue'));
});

test('compras: paginadas sin contar el total', function () {
    $provider = Provider::create(['id_products' => makeProduct($this->branch)->id, 'ruc' => '20123456789', 'company_name' => 'Distribuidora',
        'contact_person' => 'Ana', 'phone' => 999999999, 'email' => 'd@example.com', 'address' => 'Lima', 'category' => 'wholesaler',
        'description_products' => 'Abarrotes', 'status' => 'active']);
    foreach (range(1, BuyController::PER_PAGE + 1) as $n) {
        Buy::create(['branch_id' => $this->branch->id, 'id_provider' => $provider->id, 'id_users' => $this->root->id,
            'voucher_number' => "F001-{$n}", 'total' => 10, 'payment_method' => 'cash', 'payment_status' => 'pending']);
    }

    $this->actingAs($this->root)->get(route('buys.index'))
        ->assertInertia(fn (Assert $page) => $page->has('buys.data', BuyController::PER_PAGE)->whereNot('buys.next_page_url', null));
});
