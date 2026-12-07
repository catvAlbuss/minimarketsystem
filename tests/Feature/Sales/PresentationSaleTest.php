<?php

use App\Models\Customer;
use App\Models\Products;
use App\Models\Sale;
use App\Models\SaleDetail;
use Database\Seeders\SystemSeeder;

/*
 * Presentaciones de venta (docs/04 §11): la cerveza se vende por unidad, six pack y caja, cada una con
 * su precio. El stock va en unidades (un six pack descuenta 6); precio y unidades los pone el servidor.
 */

beforeEach(function () {
    $this->seed(SystemSeeder::class);
    $this->branch = makeBranch('Tienda');
    $this->cajero = staffUser('cashier', ['branch_id' => $this->branch->id]);
    $this->pilsen = makeProduct($this->branch, ['code' => '7751271000017', 'name' => 'Cerveza Pilsen 355 ml', 'unit_price' => 3.80, 'cost_price' => 2.50, 'stock' => 30]);
    $this->pilsen->syncBarcodes([
        ['barcode' => '17751271000014', 'units_per_pack' => 6, 'label' => 'Six pack', 'price' => 20],
        ['barcode' => null, 'units_per_pack' => 24, 'label' => 'Caja', 'price' => 75],
    ]);
    [$this->sixPack, $this->caja] = [$this->pilsen->presentations()->first(), $this->pilsen->presentations()->get()->last()];
});

function venderEnCaja(object $test, array $items)
{
    return $test->actingAs($test->cajero)->postJson(route('sales.store'), [
        'id_customers' => Customer::first()->id, 'payment_method' => 'cash', 'voucher' => 'ticket', 'items' => $items,
    ]);
}

test('el six pack se cobra a su precio y descuenta 6 unidades; la unidad suelta, a su precio', function () {
    venderEnCaja($this, [
        ['id' => $this->pilsen->id, 'quantity' => 2, 'presentation_id' => $this->sixPack->id, 'price_unit' => 1],
        ['id' => $this->pilsen->id, 'quantity' => 3],
    ])->assertOk()->assertJsonPath('total', 51.4);

    expect(stockOf($this->pilsen))->toBe(15);

    $pack = SaleDetail::query()->whereNotNull('presentation_id')->sole();
    expect($pack->quantity)->toBe(12)
        ->and((float) $pack->sub_total)->toBe(40.0)
        ->and($pack->presentation_name)->toBe('Six pack')
        ->and($pack->soldQuantity())->toBe(2)
        ->and($pack->displayName())->toBe('Cerveza Pilsen 355 ml · Six pack x6')
        ->and((float) $pack->unit_cost)->toBe(2.5); // ganancia: 12 × 2.50 de costo contra S/ 40
});

test('el ticket muestra los paquetes vendidos, no las unidades', function () {
    venderEnCaja($this, [['id' => $this->pilsen->id, 'quantity' => 2, 'presentation_id' => $this->sixPack->id]])->assertOk();

    $this->actingAs($this->cajero)->get(route('sales.ticket', Sale::query()->sole()))
        ->assertOk()
        ->assertSee('Cerveza Pilsen 355 ml · Six pack x6')
        ->assertSee('2 x S/ 20.00');
});

test('no alcanza el stock en unidades: 2 cajas son 48 y hay 30', function () {
    venderEnCaja($this, [['id' => $this->pilsen->id, 'quantity' => 2, 'presentation_id' => $this->caja->id]])->assertConflict();
    venderEnCaja($this, [
        ['id' => $this->pilsen->id, 'quantity' => 1, 'presentation_id' => $this->caja->id],
        ['id' => $this->pilsen->id, 'quantity' => 7],
    ])->assertConflict();

    expect(stockOf($this->pilsen))->toBe(30);
});

test('no se cobra el paquete de otro producto ni un sabor como si fuera paquete', function () {
    $agua = makeProduct($this->branch, ['name' => 'Agua 625 ml', 'unit_price' => 1.2, 'stock' => 40]);
    $agua->syncBarcodes([['barcode' => '7750885004886', 'units_per_pack' => 1, 'label' => 'Con gas']]);

    venderEnCaja($this, [['id' => $agua->id, 'quantity' => 1, 'presentation_id' => $this->caja->id]])
        ->assertJsonValidationErrors('items');
    venderEnCaja($this, [['id' => $agua->id, 'quantity' => 1, 'presentation_id' => $agua->barcodes()->value('id')]])
        ->assertJsonValidationErrors('items');

    expect(Sale::count())->toBe(0);
});

test('un paquete sin precio propio cobra sus unidades al precio de la unidad (con la promoción)', function () {
    $this->pilsen->update(['promotion_discount' => 10]); // unidad a S/ 3.42
    $this->pilsen->syncBarcodes([['barcode' => '17751271000021', 'units_per_pack' => 6, 'label' => null, 'price' => null]]);
    $pack = $this->pilsen->presentations()->sole();

    venderEnCaja($this, [['id' => $this->pilsen->id, 'quantity' => 1, 'presentation_id' => $pack->id]])
        ->assertOk()->assertJsonPath('total', 20.52);
    expect(SaleDetail::query()->sole()->presentation_name)->toBe('Pack x6');
});

test('escanear el código del six pack lo trae como paquete, con el precio de cada presentación', function () {
    $this->actingAs($this->cajero)->getJson(route('sales.scan', ['code' => '17751271000014']))
        ->assertOk()
        ->assertJsonPath('presentation_id', $this->sixPack->id)
        ->assertJsonPath('units_per_pack', 6)
        ->assertJsonPath('product.sale_presentations.0.name', 'Six pack')
        ->assertJsonPath('product.sale_presentations.0.price', 20)
        ->assertJsonPath('product.sale_presentations.1.units', 24)
        ->assertJsonMissingPath('product.presentations');

    $this->actingAs($this->cajero)->getJson(route('sales.scan', ['code' => '7751271000017']))
        ->assertJsonPath('presentation_id', null);
});

test('al anular la venta vuelven las unidades del paquete', function () {
    venderEnCaja($this, [['id' => $this->pilsen->id, 'quantity' => 1, 'presentation_id' => $this->caja->id]])->assertOk();
    expect(stockOf($this->pilsen))->toBe(6);

    $this->actingAs(staffUser('root'))->delete(route('sales.destroy', Sale::query()->sole()));

    expect(stockOf($this->pilsen))->toBe(30);
});

test('en la ficha, un paquete puede no tener código y un sabor sí lo necesita', function () {
    $root = staffUser('root');
    $ficha = fn (array $barcodes) => [
        'code' => '7751271000017', 'name' => 'Cerveza Pilsen 355 ml', 'unit_price' => 3.80, 'higher_price' => 0,
        'stock' => 30, 'promotion_discount' => 0, 'state' => 'active', 'branch_id' => $this->branch->id, 'barcodes' => $barcodes,
    ];

    $this->actingAs($root)->put(route('products.update', $this->pilsen), $ficha([
        ['barcode' => '', 'units_per_pack' => 6, 'label' => 'Six pack', 'price' => '20.00'],
        ['barcode' => '', 'units_per_pack' => 24, 'label' => 'Caja', 'price' => '75'],
    ]))->assertSessionHasNoErrors();
    expect(Products::find($this->pilsen->id)->presentations()->pluck('price', 'label')->map(fn ($p) => (float) $p)->all())
        ->toBe(['Six pack' => 20.0, 'Caja' => 75.0]);

    $this->actingAs($root)->put(route('products.update', $this->pilsen), $ficha([
        ['barcode' => '', 'units_per_pack' => 1, 'label' => 'Fresa', 'price' => ''],
    ]))->assertSessionHasErrors(['barcodes.0.barcode' => 'Escanea el código del sabor. Si es un paquete, pon en «Trae» cuántas unidades tiene.']);
});
