<?php

use App\Catalog\ProductCodeResolver;
use App\Models\InventoryCount;
use Database\Seeders\SystemSeeder;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia as Assert;

/*
 * Productos repetitivos (docs/04 §10): «¿Es otro sabor de algo que ya vendes?». Un código nuevo se
 * cobra como un producto que ya existe (mismo precio y stock), con su nombre corto (Fresa). El aviso
 * de stock bajo sale del mínimo de cada producto, no de un 5 fijo.
 */

beforeEach(function () {
    $this->seed(SystemSeeder::class);
    $this->branch = makeBranch('Tienda');
    $this->admin = staffUser('administrator', ['branch_id' => $this->branch->id]);
    $this->casino = makeProduct($this->branch, ['code' => '7750168001229', 'name' => 'Galleta Casino 43 g', 'unit_price' => 1, 'stock' => 20]);
    $this->inca = makeProduct($this->branch, ['code' => '7750182002363', 'name' => 'Inca Kola 500 ml', 'unit_price' => 2.5]);
    // Sin SSR: Http::preventStrayRequests también bloquearía la llamada al servidor SSR de Vite.
    config(['inertia.ssr.enabled' => false]);
    Http::preventStrayRequests();
});

function agregarSabor(object $test, int $productId, string $code, ?string $label = 'Fresa')
{
    return $test->actingAs($test->admin)->postJson(route('products.barcodes.attach', $productId), ['code' => $code, 'label' => $label]);
}

test('«Sí, otro sabor»: el código nuevo se cobra como el producto, con su nombre corto, y el escaneo lo ve al instante', function () {
    $resolver = app(ProductCodeResolver::class);
    expect($resolver->resolve('7750168001236'))->toBeNull(); // queda en caché como «no existe»

    agregarSabor($this, $this->casino->id, '7750168001236')
        ->assertCreated()
        ->assertJsonPath('product.name', 'Galleta Casino 43 g')
        ->assertJsonPath('label', 'Fresa');

    expect($resolver->resolve('7750168001236'))->toBe(['product_id' => $this->casino->id, 'units_per_pack' => 1, 'presentation_id' => null])
        ->and($this->casino->barcodes()->value('label'))->toBe('Fresa');

    $cajero = staffUser('cashier', ['branch_id' => $this->branch->id]);
    $this->actingAs($cajero)->getJson(route('sales.scan', ['code' => '7750168001236']))
        ->assertOk()->assertJsonPath('product.id', $this->casino->id)->assertJsonPath('product.stock', 20);
});

test('no se agrega un código de otro producto, uno mal leído ni el principal del mismo producto', function () {
    $this->inca->syncBarcodes([['barcode' => '17750182002360', 'units_per_pack' => 6, 'label' => 'Pack x6']]);

    agregarSabor($this, $this->casino->id, '7750182002363')->assertJsonValidationErrors(['code' => 'ya pertenece a otro producto']);
    agregarSabor($this, $this->casino->id, '17750182002360')->assertJsonValidationErrors(['code' => 'ya pertenece a otro producto']);
    agregarSabor($this, $this->casino->id, '7750168001237')->assertJsonValidationErrors(['code' => 'no es válido']);
    agregarSabor($this, $this->casino->id, '7750168001229')->assertJsonValidationErrors(['code' => 'código principal']);

    expect($this->casino->barcodes()->count())->toBe(0);
});

test('la caja no une códigos a productos', function () {
    $cajero = staffUser('cashier', ['branch_id' => $this->branch->id]);

    $this->actingAs($cajero)->postJson(route('products.barcodes.attach', $this->casino->id), ['code' => '7750168001236'])->assertForbidden();
});

test('el código nuevo trae los productos parecidos por nombre; sin nombre sugerido, el último registrado', function () {
    Http::fake(['world.openfoodfacts.org/*' => Http::sequence()
        ->push(['status' => 1, 'product' => ['product_name_es' => 'Galleta Casino Fresa', 'quantity' => '43 g']])
        ->push(['status' => 0])]);

    $this->actingAs($this->admin)->getJson(route('products.barcode', ['code' => '7750168001236']))
        ->assertJsonPath('similar.0.id', $this->casino->id)
        ->assertJsonPath('similar.0.unit_price', 1)
        ->assertJsonCount(1, 'similar');

    $this->actingAs($this->admin)->getJson(route('products.barcode', ['code' => '7750168001243']))
        ->assertJsonPath('suggestion', null)
        ->assertJsonPath('similar.0.id', $this->inca->id);
});

test('en el conteo, «otro sabor» también se ofrece a quien puede editar productos', function () {
    Http::fake(['world.openfoodfacts.org/*' => Http::response(['status' => 1, 'product' => ['product_name_es' => 'Galleta Casino Menta']])]);
    $this->actingAs($this->admin)->post(route('inventory.counts.store'));
    $conteo = InventoryCount::query()->sole();

    $this->postJson(route('inventory.counts.scan', $conteo), ['code' => '7750168001243', 'quantity' => 4])
        ->assertJsonPath('status', 'unknown')
        ->assertJsonPath('similar.0.name', 'Galleta Casino 43 g');

    agregarSabor($this, $this->casino->id, '7750168001243', 'Menta')->assertCreated();
    $this->postJson(route('inventory.counts.scan', $conteo), ['code' => '7750168001243', 'quantity' => 4])
        ->assertJsonPath('status', 'counted')->assertJsonPath('product.id', $this->casino->id);
});

test('el aviso de stock bajo usa el mínimo de cada producto', function () {
    $this->casino->update(['low_stock_at' => 24]);   // 20 en stock: ya hay que pedir
    $this->inca->update(['low_stock_at' => 2]);      // stock por defecto de makeProduct, por encima de 2

    $this->actingAs($this->admin)->get(route('buys.index'))
        ->assertInertia(fn (Assert $page) => $page->where('low_stock_products', fn ($productos) => collect($productos)->pluck('id')->all() === [$this->casino->id]));
});

test('el mínimo y el nombre de cada sabor se guardan desde la ficha', function () {
    $root = staffUser('root');
    $this->actingAs($root)->put(route('products.update', $this->casino), [
        'code' => '7750168001229', 'name' => 'Galleta Casino 43 g', 'unit_price' => 1, 'higher_price' => 0,
        'stock' => 20, 'promotion_discount' => 0, 'state' => 'active', 'branch_id' => $this->branch->id,
        'low_stock_at' => 12,
        'barcodes' => [['barcode' => '7750168001236', 'units_per_pack' => 1, 'label' => ' Fresa ']],
    ])->assertSessionHasNoErrors();

    $casino = $this->casino->fresh();
    expect($casino->low_stock_at)->toBe(12)
        ->and($casino->barcodes()->value('label'))->toBe('Fresa');
});
