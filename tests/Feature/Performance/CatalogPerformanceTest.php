<?php

use App\Console\Commands\GeneratePerformanceCatalog;
use App\Http\Controllers\BuyController;
use App\Http\Controllers\SaleController;
use App\Models\Customer;
use App\Models\InventoryStock;
use App\Models\Products;
use App\Models\StockMovement;
use Database\Seeders\SystemSeeder;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;

/*
 * Fase 2.4 (docs/08-rendimiento.md): la caja, el inventario y la tienda responden igual con un
 * catálogo grande que con uno chico. Antes la caja enviaba el catálogo completo en cada carga.
 */

beforeEach(function () {
    $this->seed(SystemSeeder::class);
    $this->branch = makeBranch('Tienda');
    $this->cajero = staffUser('cashier', ['branch_id' => $this->branch->id]);
});

function posQueryCount(object $test): int
{
    DB::flushQueryLog();
    DB::enableQueryLog();
    $test->actingAs($test->cajero)->get(route('sales.index'))->assertOk();
    DB::disableQueryLog();

    return count(DB::getQueryLog());
}

test('la caja muestra una página de productos, no el catálogo completo', function () {
    $this->artisan('catalog:generate', ['tenant' => 'test', '--products' => SaleController::POS_RESULTS + 5, '--branch' => $this->branch->id])
        ->assertSuccessful();

    $this->actingAs($this->cajero)->get(route('sales.index'))
        ->assertInertia(fn (Assert $page) => $page->component('sales/index')
            ->has('products', SaleController::POS_RESULTS)
            ->where('products_has_more', true)
            // Solo el cliente genérico: antes viajaban todos los clientes del minimarket.
            ->where('customers', fn ($customers) => collect($customers)->pluck('id')->all() === [Customer::where('email', Customer::GUEST_EMAIL)->value('id')])
            ->missing('users'));
});

test('cargar la caja hace las mismas consultas con 10 productos que con 300', function () {
    $this->artisan('catalog:generate', ['tenant' => 'test', '--products' => 10, '--branch' => $this->branch->id]);
    posQueryCount($this); // la primera carga llena la caché de permisos
    $conPocos = posQueryCount($this);

    $this->artisan('catalog:generate', ['tenant' => 'test', '--products' => 290, '--branch' => $this->branch->id]);

    expect(posQueryCount($this))->toBe($conPocos);
});

test('buscar en caja: sin tildes ni mayúsculas, y los comodines se buscan literales', function () {
    makeProduct($this->branch, ['name' => 'Azúcar Rubia 1 kg']);
    makeProduct($this->branch, ['name' => 'Arroz Extra 5 kg']);
    makeProduct($this->branch, ['name' => 'Descuento 100% natural']);

    $nombres = fn (string $search) => collect($this->actingAs($this->cajero)->get(route('sales.index', ['search' => $search]))
        ->viewData('page')['props']['products'])->pluck('name')->all();

    expect($nombres('AZUCAR'))->toBe(['Azúcar Rubia 1 kg'])
        ->and($nombres('%'))->toBe(['Descuento 100% natural'])
        ->and($nombres('_'))->toBe([]);
});

test('un escaneo trae exactamente su producto aunque otros contengan esos dígitos', function () {
    $escaneado = makeProduct($this->branch, ['code' => '7750182006088', 'name' => 'Leche Gloria']);
    makeProduct($this->branch, ['code' => '77501820060881', 'name' => 'Leche Gloria Six Pack']);

    $this->actingAs($this->cajero)->get(route('sales.index', ['search' => '7750182006088']))
        ->assertInertia(fn (Assert $page) => $page->has('products', 1)->where('products.0.id', $escaneado->id));
});

test('el personal de una sucursal no ve el catálogo de otra aunque la pida en la URL', function () {
    $otra = makeBranch('Otra');
    makeProduct($otra, ['name' => 'Solo en la otra']);
    makeProduct($this->branch, ['name' => 'De mi sucursal']);

    $this->actingAs($this->cajero)->get(route('sales.index', ['branch_id' => $otra->id]))
        ->assertInertia(fn (Assert $page) => $page->where('current_branch_id', $this->branch->id)
            ->has('products', 1)->where('products.0.name', 'De mi sucursal'));
});

test('la tienda online busca sin tildes', function () {
    makeProduct($this->branch, ['name' => 'Café Altomayo 250 g']);

    $this->getJson('/api/storefront/products?search=cafe')->assertOk()->assertJsonPath('data.0.name', 'Café Altomayo 250 g');
});

test('el catálogo generado deja el kardex cuadrado', function () {
    $this->artisan('catalog:generate', ['tenant' => 'test', '--products' => 25, '--branch' => $this->branch->id])->assertSuccessful();

    $productos = Products::where('code', 'like', GeneratePerformanceCatalog::CODE_PREFIX.'%')->get();
    expect($productos)->toHaveCount(25)
        ->and((int) StockMovement::whereIn('product_id', $productos->pluck('id'))->sum('quantity'))->toBe((int) InventoryStock::whereIn('product_id', $productos->pluck('id'))->sum('quantity'));
});

test('compras lista los productos por reponer con tope, los más urgentes primero', function () {
    $this->artisan('catalog:generate', ['tenant' => 'test', '--products' => 800, '--branch' => $this->branch->id]);
    $admin = staffUser('administrator', ['branch_id' => $this->branch->id]);

    $this->actingAs($admin)->get(route('buys.index'))
        ->assertInertia(fn (Assert $page) => $page->has('low_stock_products', BuyController::LOW_STOCK_LIMIT)
            ->where('low_stock_products.0.stock', 0)
            ->missing('low_stock_products.0.description'));
});

test('una venta en caja hace las mismas consultas con 1 línea que con 20 (cajas simultáneas bloquean menos tiempo)', function () {
    $productos = collect(range(1, 20))->map(fn () => makeProduct($this->branch, ['stock' => 100]));
    $guest = Customer::where('email', Customer::GUEST_EMAIL)->value('id');
    $vender = function (array $items) use ($guest): int {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->actingAs($this->cajero)->postJson(route('sales.store'), [
            'id_customers' => $guest, 'payment_method' => 'cash', 'voucher' => 'ticket', 'items' => $items,
        ])->assertOk();
        DB::disableQueryLog();

        return count(DB::getQueryLog());
    };

    $vender([['id' => $productos[0]->id, 'quantity' => 1]]); // calienta la caché de permisos
    $unaLinea = $vender([['id' => $productos[0]->id, 'quantity' => 1]]);
    $veinteLineas = $vender($productos->map(fn ($p) => ['id' => $p->id, 'quantity' => 2])->all());

    expect($veinteLineas)->toBe($unaLinea)
        ->and(StockMovement::where('type', StockMovement::SALE)->count())->toBe(22)
        ->and(stockOf($productos[19]))->toBe(98);
});
