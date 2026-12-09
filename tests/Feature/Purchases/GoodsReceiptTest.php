<?php

use App\Models\Buy;
use App\Models\BuyDetail;
use Database\Seeders\SystemSeeder;
use Inertia\Testing\AssertableInertia as Assert;

/*
 * «Llegó mercadería» (docs/04 §14): escanear lo que llegó, cuántas y cuánto se pagó. Entra al stock en el
 * acto, el costo se promedia y queda lo invertido. Lotes con costos distintos (10, 20, 5) se promedian;
 * si un lote sube tanto que la ganancia baja, se avisa con un precio sugerido.
 */

beforeEach(function () {
    $this->seed(SystemSeeder::class);
    config(['inertia.ssr.enabled' => false]);
    $this->branch = makeBranch('Tienda');
    $this->admin = staffUser('administrator', ['branch_id' => $this->branch->id]);
    $this->gaseosa = makeProduct($this->branch, ['code' => '7750182002363', 'name' => 'Inca Kola 500 ml', 'unit_price' => 3, 'cost_price' => 0, 'stock' => 0]);
    $this->gaseosa->syncBarcodes([['barcode' => '17750182002360', 'units_per_pack' => 12, 'label' => 'Paquete', 'price' => null]]);
    $this->paquete = $this->gaseosa->presentations()->sole();
});

function ingresar(object $test, array $items, array $extra = [])
{
    return $test->actingAs($test->admin)->postJson(route('buys.receive.store'), ['items' => $items, ...$extra]);
}

test('sin proveedor: 2 paquetes x12 a S/ 24 el paquete entran 24 unidades al stock con su costo', function () {
    ingresar($this, [['id_products' => $this->gaseosa->id, 'presentation_id' => $this->paquete->id, 'quantity' => 2, 'cost_mode' => 'pack', 'cost' => 24]])
        ->assertCreated()
        ->assertJsonPath('data.total', 48);

    $buy = Buy::sole();
    expect($buy->id_provider)->toBeNull()
        ->and($buy->received_at)->not->toBeNull()
        ->and(stockOf($this->gaseosa, $this->branch))->toBe(24)
        ->and((float) $this->gaseosa->fresh()->cost_price)->toBe(2.0)
        ->and(BuyDetail::sole()->orderedQuantity())->toBe(2);
});

test('lotes con costos distintos se promedian: 10 u. a S/ 1, luego 10 u. a S/ 2', function () {
    ingresar($this, [['id_products' => $this->gaseosa->id, 'quantity' => 10, 'cost_mode' => 'unit', 'cost' => 1]])->assertCreated();
    ingresar($this, [['id_products' => $this->gaseosa->id, 'quantity' => 10, 'cost_mode' => 'total', 'cost' => 20]])->assertCreated();

    expect((float) $this->gaseosa->fresh()->cost_price)->toBe(1.5)
        ->and(stockOf($this->gaseosa, $this->branch))->toBe(20)
        ->and((float) Buy::query()->sum('total'))->toBe(30.0);
});

test('si el lote sale más caro y la ganancia baja, avisa con un precio sugerido', function () {
    ingresar($this, [['id_products' => $this->gaseosa->id, 'quantity' => 10, 'cost' => 2]])
        ->assertCreated()->assertJsonCount(0, 'data.alerts');

    ingresar($this, [['id_products' => $this->gaseosa->id, 'quantity' => 10, 'cost' => 2.5]])
        ->assertCreated()
        ->assertJsonPath('data.alerts.0.kind', 'rise')
        ->assertJsonPath('data.alerts.0.lot_unit_cost', 2.5)
        ->assertJsonPath('data.alerts.0.previous_cost', 2)
        // Mantiene la ganancia de 33 %: 2.50 / (1 − 1/3) = 3.75 → 3.80.
        ->assertJsonPath('data.alerts.0.suggested_price', 3.8);
});

test('si el lote cuesta más que el precio de venta, avisa que se vende a pérdida', function () {
    ingresar($this, [['id_products' => $this->gaseosa->id, 'quantity' => 5, 'cost' => 3.2]])
        ->assertCreated()
        ->assertJsonPath('data.alerts.0.kind', 'loss');
});

test('el aviso permite cambiar solo el precio de venta', function () {
    $this->actingAs($this->admin)->patchJson(route('products.price', $this->gaseosa), ['unit_price' => 3.8])
        ->assertOk()->assertJsonPath('data.unit_price', 3.8);

    expect((float) $this->gaseosa->fresh()->unit_price)->toBe(3.8);
});

test('el historial muestra lo que costó cada lote, el más reciente primero', function () {
    ingresar($this, [['id_products' => $this->gaseosa->id, 'quantity' => 10, 'cost' => 1]]);
    $this->travel(1)->minutes();
    ingresar($this, [['id_products' => $this->gaseosa->id, 'presentation_id' => $this->paquete->id, 'quantity' => 1, 'cost_mode' => 'pack', 'cost' => 30]]);

    $this->actingAs($this->admin)->getJson(route('products.purchases', $this->gaseosa))
        ->assertOk()
        ->assertJsonPath('data.0.presentation', '1 × Paquete')
        ->assertJsonPath('data.0.unit_cost', 2.5)
        ->assertJsonPath('data.1.unit_cost', 1);
});

test('escanear el código del paquete trae el producto ya por paquetes', function () {
    $this->actingAs($this->admin)->getJson(route('buys.receive.product', ['code' => '17750182002360']))
        ->assertOk()
        ->assertJsonPath('data.id', $this->gaseosa->id)
        ->assertJsonPath('data.presentation_id', $this->paquete->id)
        ->assertJsonPath('data.presentations.0.units', 12);

    $this->actingAs($this->admin)->getJson(route('buys.receive.product', ['code' => '7759999999999']))->assertNotFound();
});

test('sin costo escrito entra igual al stock con el costo que ya tenía', function () {
    $this->gaseosa->update(['cost_price' => 2]);

    ingresar($this, [['id_products' => $this->gaseosa->id, 'quantity' => 6]])->assertCreated()->assertJsonPath('data.total', 12);

    expect(stockOf($this->gaseosa, $this->branch))->toBe(6)->and((float) $this->gaseosa->fresh()->cost_price)->toBe(2.0);
});

test('la caja de otro producto se rechaza y no entra nada', function () {
    $otro = makeProduct($this->branch, ['code' => '7751271000024', 'name' => 'Agua', 'stock' => 0]);

    ingresar($this, [['id_products' => $otro->id, 'presentation_id' => $this->paquete->id, 'quantity' => 1, 'cost' => 5]])
        ->assertUnprocessable();

    expect(Buy::count())->toBe(0)->and(stockOf($otro, $this->branch))->toBe(0);
});

test('sin permiso de compras no se registra mercadería; la pantalla abre para quien sí', function () {
    $logistica = staffUser('logistic', ['branch_id' => $this->branch->id]);
    $this->actingAs($logistica)->postJson(route('buys.receive.store'), ['items' => [['id_products' => $this->gaseosa->id, 'quantity' => 1]]])
        ->assertForbidden();

    $this->actingAs($this->admin)->get(route('buys.receive'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('buys/Receive')->where('branch_id', $this->branch->id));
});

test('las compras directas salen como «Compras directas» y se editan sin proveedor', function () {
    ingresar($this, [['id_products' => $this->gaseosa->id, 'quantity' => 10, 'cost' => 1]])->assertCreated();
    $buy = Buy::sole();

    $this->actingAs($this->admin)->put(route('buys.update', $buy), [
        'id_provider' => null, 'total' => $buy->total, 'payment_method' => 'yape', 'payment_status' => 'delivered',
    ])->assertSessionHasNoErrors();
    expect($buy->fresh()->id_provider)->toBeNull()->and($buy->fresh()->payment_method)->toBe('yape');

    $this->actingAs(staffUser('managment'))->get(route('dashboard'))
        ->assertInertia(fn (Assert $page) => $page->where('executive.providers.0.name', 'Compras directas (sin proveedor)'));
});
