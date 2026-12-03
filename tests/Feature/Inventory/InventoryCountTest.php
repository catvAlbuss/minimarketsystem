<?php

use App\Inventory\StockLedger;
use App\Models\GlobalProduct;
use App\Models\InventoryCount;
use App\Models\Products;
use App\Models\StockMovement;
use Database\Seeders\SystemSeeder;
use Illuminate\Support\Facades\Http;

/*
 * Conteo de inventario por escaneo (docs/04 §8): se escanea, se suma lo contado (varias personas a la
 * vez), un código nuevo se da de alta ahí mismo, y al aplicar la diferencia entra al kardex.
 */

beforeEach(function () {
    $this->seed(SystemSeeder::class);
    $this->branch = makeBranch('Tienda');
    $this->admin = staffUser('administrator', ['branch_id' => $this->branch->id]);
    $this->inca = makeProduct($this->branch, ['code' => '7750182002363', 'name' => 'Inca Kola 500 ml', 'stock' => 10]);
    $this->inca->syncBarcodes([['barcode' => '17750182002360', 'units_per_pack' => 12]]);
    Http::preventStrayRequests();
});

function abrirConteo(): InventoryCount
{
    test()->actingAs(test()->admin)->post(route('inventory.counts.store'))->assertRedirect();

    return InventoryCount::query()->where('status', 'open')->sole();
}

test('cada escaneo suma lo contado; el código del paquete cuenta sus unidades', function () {
    $conteo = abrirConteo();
    $escanear = fn (string $code, int $quantity = 1) => $this->postJson(route('inventory.counts.scan', $conteo), ['code' => $code, 'quantity' => $quantity]);

    $escanear('7750182002363', 5)->assertOk()->assertJsonPath('status', 'counted')->assertJsonPath('counted', 5)->assertJsonPath('system', 10);
    $escanear('17750182002360')->assertJsonPath('added', 12)->assertJsonPath('counted', 17);

    // Otra persona cuenta en el mismo conteo de la sucursal: se suma, no se pisa.
    $this->actingAs(staffUser('administrator', ['branch_id' => $this->branch->id]))->post(route('inventory.counts.store'));
    expect(InventoryCount::count())->toBe(1);
    $escanear('7750182002363', 3)->assertJsonPath('counted', 20);

    $this->putJson(route('inventory.counts.lines.update', [$conteo, $this->inca]), ['counted' => 18])->assertJsonPath('counted', 18);
});

test('un código desconocido trae el nombre de Open Food Facts una sola vez para todas las tiendas', function () {
    Http::fake(['world.openfoodfacts.org/*' => Http::response(['status' => 1, 'product' => [
        'product_name_es' => 'Gaseosa Fanta Kola Inglesa', 'brands' => 'Fanta,Coca-Cola', 'quantity' => '500 ml',
        'image_front_small_url' => 'https://images.openfoodfacts.org/images/products/775/018/200/2370/front_es.12.200.jpg',
    ]])]);
    $conteo = abrirConteo();

    foreach ([1, 2] as $_) {
        $this->postJson(route('inventory.counts.scan', $conteo), ['code' => '7750182002370', 'quantity' => 1])
            ->assertJsonPath('status', 'unknown')
            ->assertJsonPath('valid', true)
            ->assertJsonPath('suggestion.name', 'Gaseosa Fanta Kola Inglesa 500 ml')
            ->assertJsonPath('suggestion.brand', 'Fanta');
    }

    Http::assertSentCount(1);
    expect(GlobalProduct::find('7750182002370')->name)->toBe('Gaseosa Fanta Kola Inglesa');
});

test('si Open Food Facts no lo tiene o no responde, se pide el nombre a mano sin error', function () {
    Http::fake(['world.openfoodfacts.org/*' => Http::sequence()->push(['status' => 0], 404)->pushStatus(503)]);
    $conteo = abrirConteo();

    $this->postJson(route('inventory.counts.scan', $conteo), ['code' => '7751271021784', 'quantity' => 1])->assertJsonPath('suggestion', null);
    $this->postJson(route('inventory.counts.scan', $conteo), ['code' => '7754487000062', 'quantity' => 1])->assertJsonPath('suggestion', null);
    // Un código interno o con dígito verificador malo no se consulta afuera.
    $this->postJson(route('inventory.counts.scan', $conteo), ['code' => 'GRANEL-1', 'quantity' => 1])->assertJsonPath('status', 'unknown');
    $this->postJson(route('inventory.counts.scan', $conteo), ['code' => '7750182002364', 'quantity' => 1])->assertJsonPath('valid', false);

    Http::assertSentCount(2);
});

test('el alta rápida crea el producto contado; sin precio queda inactivo y solo acepta la foto sugerida', function () {
    $conteo = abrirConteo();
    $alta = fn (array $datos) => $this->postJson(route('inventory.counts.products.store', $conteo), [
        'code' => '7750182002370', 'name' => 'Fanta Kola Inglesa 500 ml', 'unit_price' => 2.5, 'counted' => 24, ...$datos,
    ]);

    $alta(['image_url' => 'https://evil.example.com/x.jpg'])->assertJsonValidationErrors('image_url');
    $alta(['code' => '7750182002363'])->assertJsonValidationErrors(['code' => 'Ese código ya pertenece a otro producto.']);
    $alta(['image_url' => 'https://images.openfoodfacts.org/images/products/x.jpg'])->assertOk()
        ->assertJsonPath('status', 'created')->assertJsonPath('counted', 24)->assertJsonPath('system', 0);

    $fanta = Products::with('category')->where('code', '7750182002370')->sole();
    expect($fanta->state)->toBe('active')
        ->and($fanta->category->name)->toBe('General')
        ->and($fanta->image)->toBe('https://images.openfoodfacts.org/images/products/x.jpg')
        ->and(stockOf($fanta, $this->branch))->toBe(0);

    $this->postJson(route('inventory.counts.products.store', $conteo), ['code' => 'GRANEL-1', 'name' => 'Arroz a granel', 'unit_price' => 0, 'counted' => 3])->assertOk();
    expect(Products::where('code', 'GRANEL-1')->value('state'))->toBe('inactive');
});

test('al aplicar, la diferencia entra al kardex y lo vendido mientras se contaba no se descuenta dos veces', function () {
    $sobrante = makeProduct($this->branch, ['stock' => 4]);
    $noContado = makeProduct($this->branch, ['stock' => 7]);
    $conteo = abrirConteo();

    $this->postJson(route('inventory.counts.scan', $conteo), ['code' => '7750182002363', 'quantity' => 8]);   // había 10: faltan 2
    $this->postJson(route('inventory.counts.scan', $conteo), ['code' => $sobrante->code, 'quantity' => 6]);   // había 4: sobran 2
    // Después de contarla, se venden 3 Inca Kola: no son faltante del conteo.
    app(StockLedger::class)->move($this->inca->id, $this->branch->id, -3, StockMovement::SALE);

    $this->post(route('inventory.counts.apply', $conteo), ['uncounted' => 'keep'])
        ->assertRedirect()->assertSessionHas('success', 'Conteo aplicado: se ajustó el stock de 2 productos.');

    expect(stockOf($this->inca, $this->branch))->toBe(5)
        ->and(stockOf($sobrante, $this->branch))->toBe(6)
        ->and(stockOf($noContado, $this->branch))->toBe(7)
        ->and(StockMovement::where('reference_type', $conteo->getMorphClass())->where('reference_id', $conteo->id)->pluck('quantity', 'product_id')->all())
        ->toEqual([$this->inca->id => -2, $sobrante->id => 2])
        ->and($conteo->fresh()->status)->toBe('applied');

    // Cerrado: ya no recibe escaneos.
    $this->postJson(route('inventory.counts.scan', $conteo), ['code' => '7750182002363', 'quantity' => 1])->assertForbidden();
});

test('en un conteo de toda la tienda, lo no contado puede quedar en 0', function () {
    $noContado = makeProduct($this->branch, ['stock' => 7]);
    $conteo = abrirConteo();
    $this->postJson(route('inventory.counts.scan', $conteo), ['code' => '7750182002363', 'quantity' => 10]);

    $this->post(route('inventory.counts.apply', $conteo), ['uncounted' => 'zero'])->assertSessionHas('success', 'Conteo aplicado: se ajustó el stock de 1 producto.');

    expect(stockOf($noContado, $this->branch))->toBe(0)->and(stockOf($this->inca, $this->branch))->toBe(10);
});

test('otra sucursal no ve ni escanea el conteo, y la caja no puede contar', function () {
    $conteo = abrirConteo();
    $otra = makeBranch('Otra');

    $this->actingAs(staffUser('administrator', ['branch_id' => $otra->id]))
        ->postJson(route('inventory.counts.scan', $conteo), ['code' => '7750182002363', 'quantity' => 1])->assertForbidden();
    $this->getJson(route('inventory.counts.review', $conteo))->assertForbidden();
    $this->actingAs(staffUser('cashier', ['branch_id' => $this->branch->id]))->get(route('inventory.counts.index'))->assertForbidden();
});

test('anular un conteo no toca el stock', function () {
    $conteo = abrirConteo();
    $this->postJson(route('inventory.counts.scan', $conteo), ['code' => '7750182002363', 'quantity' => 1]);

    $this->post(route('inventory.counts.cancel', $conteo))->assertSessionHas('success');

    expect(stockOf($this->inca, $this->branch))->toBe(10)->and($conteo->fresh()->status)->toBe('cancelled');
});
