<?php

use App\Actions\Products\CreateProduct;
use App\Models\Category;
use App\Tenancy\TenantContext;
use Database\Seeders\SystemSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

/*
 * Escaneo en la pantalla de Productos (docs/04 §8): un código registrado abre su ficha, uno nuevo se da de
 * alta con el nombre sugerido (Open Food Facts o, si no lo tiene, el que usan otros minimarkets de Hyper).
 * La categoría se puede crear sin salir de la ficha.
 */

const OFF_SIN_PRODUCTO = ['status' => 0, 'status_verbose' => 'product not found'];

beforeEach(function () {
    $this->seed(SystemSeeder::class);
    $this->branch = makeBranch('Tienda');
    $this->admin = staffUser('administrator', ['branch_id' => $this->branch->id]);
    $this->inca = makeProduct($this->branch, ['code' => '7750182002363', 'name' => 'Inca Kola 500 ml']);
    $this->inca->syncBarcodes([['barcode' => '17750182002360', 'units_per_pack' => 12]]);
    Http::preventStrayRequests();
});

/** Da de alta un producto en otro minimarket (con su sucursal), como lo haría su dueño. */
function altaEnOtraTienda(string $slug, string $code, string $name): void
{
    $tenant = test()->createTenant($slug);
    app(TenantContext::class)->run($tenant, function () use ($code, $name) {
        test()->seed(SystemSeeder::class);
        app(CreateProduct::class)->handle(['code' => $code, 'name' => $name, 'unit_price' => 3, 'higher_price' => 0, 'promotion_discount' => 0, 'stock' => 0], null, makeBranch('Única')->id);
    });
}

test('un código ya registrado (o el de su paquete) devuelve el producto sin consultar internet', function () {
    foreach (['7750182002363', '17750182002360'] as $code) {
        $this->actingAs($this->admin)->getJson(route('products.barcode', ['code' => $code]))
            ->assertOk()
            ->assertJsonPath('product.id', $this->inca->id)
            ->assertJsonPath('product.code', '7750182002363')
            ->assertJsonPath('suggestion', null);
    }

    Http::assertNothingSent();
});

test('un código nuevo trae el nombre de Open Food Facts; uno mal leído no consulta nada', function () {
    Http::fake(['world.openfoodfacts.org/*' => Http::response(['status' => 1, 'product' => [
        'product_name_es' => 'Gaseosa Fanta Kola Inglesa', 'brands' => 'Fanta', 'quantity' => '500 ml',
    ]])]);

    $this->actingAs($this->admin)->getJson(route('products.barcode', ['code' => '7750182002370']))
        ->assertJsonPath('product', null)
        ->assertJsonPath('valid', true)
        ->assertJsonPath('suggestion.name', 'Gaseosa Fanta Kola Inglesa 500 ml')
        ->assertJsonPath('suggestion.source', 'openfoodfacts');

    $this->actingAs($this->admin)->getJson(route('products.barcode', ['code' => '7750182002371']))
        ->assertJsonPath('valid', false)
        ->assertJsonPath('suggestion', null);

    Http::assertSentCount(1);
});

test('la caja no consulta códigos para dar de alta productos', function () {
    $cajero = staffUser('cashier', ['branch_id' => $this->branch->id]);

    $this->actingAs($cajero)->getJson(route('products.barcode', ['code' => '7750182002363']))->assertForbidden();
});

test('si Open Food Facts no lo tiene, se sugiere el nombre en el que coinciden dos minimarkets', function () {
    Http::fake(['world.openfoodfacts.org/*' => Http::response(OFF_SIN_PRODUCTO)]);
    $consultar = fn () => $this->actingAs($this->admin)->getJson(route('products.barcode', ['code' => '7754487000062']));

    altaEnOtraTienda('norte', '7754487000062', 'Galleta Casino Menta  6 x 43 g');
    $consultar()->assertJsonPath('suggestion', null);

    altaEnOtraTienda('sur', '7754487000062', 'galleta casino menta 6 x 43 g');
    altaEnOtraTienda('este', '7754487000062', 'Casino');
    $consultar()->assertJsonPath('suggestion.source', 'hyper')
        ->assertJsonPath('suggestion.name', fn (string $name) => mb_strtoupper($name) === 'GALLETA CASINO MENTA 6 X 43 G');
});

test('el catálogo colaborativo solo guarda códigos comerciales, nunca precios ni códigos internos', function () {
    app(CreateProduct::class)->handle(['code' => 'PAN-001', 'name' => 'Pan francés', 'unit_price' => 0.2, 'higher_price' => 0, 'promotion_discount' => 0, 'stock' => 0], null, $this->branch->id);
    app(CreateProduct::class)->handle(['code' => '7750885004886', 'name' => 'Leche Gloria 400 g', 'unit_price' => 4.5, 'higher_price' => 0, 'promotion_discount' => 0, 'stock' => 0], null, $this->branch->id);

    $aportes = DB::table('global_product_contributions')->get();
    expect($aportes)->toHaveCount(1)
        ->and($aportes->first()->ean)->toBe('7750885004886')
        ->and((array) $aportes->first())->not->toHaveKey('unit_price');
});

test('desde la ficha del producto se crea una categoría y queda lista para elegirla', function () {
    $this->dueno = staffUser('root');
    $this->actingAs($this->dueno)->postJson(route('categories.quick'), ['name' => '  Lácteos '])
        ->assertCreated()
        ->assertJsonPath('name', 'Lácteos');

    $this->actingAs($this->dueno)->postJson(route('categories.quick'), ['name' => 'Lácteos'])
        ->assertJsonValidationErrors(['name' => 'Ya existe una categoría con ese nombre.']);

    expect(Category::query()->where('name', 'Lácteos')->count())->toBe(1);
});

test('la caja no crea categorías', function () {
    $cajero = staffUser('cashier', ['branch_id' => $this->branch->id]);

    $this->actingAs($cajero)->postJson(route('categories.quick'), ['name' => 'Snacks'])->assertForbidden();
    expect(Category::query()->where('name', 'Snacks')->exists())->toBeFalse();
});
