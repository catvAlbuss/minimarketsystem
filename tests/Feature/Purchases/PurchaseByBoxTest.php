<?php

use App\Models\Buy;
use App\Models\BuyDetail;
use App\Models\Provider;
use Database\Seeders\SystemSeeder;
use Inertia\Testing\AssertableInertia as Assert;

/*
 * Compras por caja (docs/04 §11): «3 cajas x24 a S/ 25 la caja» entra como 72 unidades al stock y el
 * costo promedio sale de S/ 75, no del costo por unidad redondeado. Pedir por unidad sigue igual.
 */

beforeEach(function () {
    $this->seed(SystemSeeder::class);
    config(['inertia.ssr.enabled' => false]);
    $this->branch = makeBranch('Tienda');
    $this->admin = staffUser('administrator', ['branch_id' => $this->branch->id]);
    $this->agua = makeProduct($this->branch, ['code' => '7751271000017', 'name' => 'Agua San Carlos 625 ml', 'unit_price' => 1.50, 'cost_price' => 0, 'stock' => 0]);
    $this->agua->syncBarcodes([['barcode' => null, 'units_per_pack' => 24, 'label' => 'Caja', 'price' => null]]);
    $this->caja = $this->agua->presentations()->sole();
    $this->provider = Provider::create(['id_products' => $this->agua->id, 'ruc' => '20123456789', 'company_name' => 'Distribuidora',
        'contact_person' => 'Ana', 'phone' => 999999999, 'email' => 'd@example.com', 'address' => 'Lima', 'category' => 'wholesaler',
        'description_products' => 'Bebidas', 'status' => 'active']);
});

function pedir(object $test, array $item)
{
    return $test->actingAs($test->admin)->post(route('buys.order'), [
        'id_provider' => $test->provider->id, 'items' => [['id_products' => $test->agua->id, ...$item]],
    ]);
}

function recibir(object $test): void
{
    $buy = Buy::sole();
    $test->actingAs($test->admin)->put(route('buys.update', $buy), [
        'id_provider' => $test->provider->id, 'total' => $buy->total, 'payment_method' => 'cash', 'payment_status' => 'delivered',
    ])->assertSessionHasNoErrors();
}

test('3 cajas x24 a S/ 25 la caja: 72 unidades al stock y costo exacto por unidad', function () {
    pedir($this, ['quantity' => 3, 'presentation_id' => $this->caja->id, 'unit_cost' => 25])->assertSessionHasNoErrors();

    $line = BuyDetail::sole();
    expect($line->quantity)->toBe(72)
        ->and((float) $line->sub_total)->toBe(75.0)
        ->and($line->presentation_name)->toBe('Caja')
        ->and($line->orderedQuantity())->toBe(3)
        ->and((float) Buy::sole()->total)->toBe(75.0);

    recibir($this);

    expect(stockOf($this->agua, $this->branch))->toBe(72)
        ->and(round((float) $this->agua->fresh()->cost_price, 4))->toBe(round(75 / 72, 4));
});

test('pedir por unidad sigue igual que antes', function () {
    pedir($this, ['quantity' => 10, 'unit_cost' => 1.1])->assertSessionHasNoErrors();

    $line = BuyDetail::sole();
    expect($line->quantity)->toBe(10)
        ->and($line->presentation_id)->toBeNull()
        ->and((float) $line->sub_total)->toBe(11.0);

    recibir($this);
    expect(stockOf($this->agua, $this->branch))->toBe(10)
        ->and((float) $this->agua->fresh()->cost_price)->toBe(1.1);
});

test('sin costo escrito, la caja vale el costo actual por sus unidades', function () {
    $this->agua->update(['cost_price' => 1]);

    pedir($this, ['quantity' => 2, 'presentation_id' => $this->caja->id])->assertSessionHasNoErrors();

    expect((float) BuyDetail::sole()->sub_total)->toBe(48.0);
});

test('no se puede pedir con la caja de otro producto', function () {
    $otro = makeProduct($this->branch, ['code' => '7751271000024', 'name' => 'Gaseosa', 'stock' => 0]);
    $otro->syncBarcodes([['barcode' => null, 'units_per_pack' => 100, 'label' => 'Paca', 'price' => null]]);

    pedir($this, ['quantity' => 1, 'presentation_id' => $otro->presentations()->sole()->id])->assertSessionHasErrors('items');

    expect(Buy::count())->toBe(0);
});

test('la lista de reposición trae las cajas de cada producto', function () {
    $this->actingAs($this->admin)->get(route('buys.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('low_stock_products.0.presentations.0.name', 'Caja')
            ->where('low_stock_products.0.presentations.0.units', 24));
});
