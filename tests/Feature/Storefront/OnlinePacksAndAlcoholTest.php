<?php

use App\Models\Branch;
use App\Models\Sale;
use App\Models\SaleDetail;
use App\Tenancy\TenantContext;
use Database\Seeders\SystemSeeder;

/*
 * Tienda online (docs/04 §11 y §12): el cliente pide el paquete x20 de agua a su precio y el stock baja en
 * unidades; las bebidas alcohólicas piden confirmar la mayoría de edad y respetan horario y ley seca.
 * Un carrito por unidades, sin alcohol, funciona igual que antes.
 */

beforeEach(function () {
    $this->seed(SystemSeeder::class);
    $this->branch = Branch::query()->where('name', 'Sucursal General')->firstOrFail();
    $this->agua = makeProduct($this->branch, ['name' => 'Agua San Carlos 625 ml', 'unit_price' => 1.50, 'stock' => 100]);
    $this->agua->syncBarcodes([['barcode' => null, 'units_per_pack' => 20, 'label' => 'Paquete', 'price' => 25]]);
    $this->paquete = $this->agua->presentations()->sole();
    $this->cerveza = makeProduct($this->branch, ['name' => 'Cerveza Pilsen 355 ml', 'unit_price' => 4, 'stock' => 50]);
    $this->cerveza->update(['is_alcoholic' => true]);
});

function pedirOnline(object $test, array $items, array $extra = [])
{
    return $test->postJson('/api/storefront/checkout', [...contacto(),
        'branch_id' => $test->branch->id, 'payment_method' => 'cash', 'voucher' => 'ticket', 'items' => $items, ...$extra,
    ]);
}

function reglasDeAlcohol(array $rules): void
{
    app(TenantContext::class)->getOrFail()->update(['alcohol_rules' => $rules]);
}

test('el catálogo muestra el paquete con el precio del servidor y si es bebida alcohólica', function () {
    $this->getJson('/api/storefront/products?search=Agua')
        ->assertOk()
        ->assertJsonPath('data.0.presentations.0.name', 'Paquete')
        ->assertJsonPath('data.0.presentations.0.units', 20)
        ->assertJsonPath('data.0.presentations.0.price', 25)
        ->assertJsonPath('data.0.is_alcoholic', false);
});

test('2 paquetes x20 se cobran a su precio y apartan 40 unidades', function () {
    pedirOnline($this, [
        ['product_id' => $this->agua->id, 'quantity' => 2, 'presentation_id' => $this->paquete->id],
        ['product_id' => $this->agua->id, 'quantity' => 3],
    ])->assertCreated()->assertJsonPath('data.total', 54.5)
        // Como se pidió: 2 paquetes, no 40 unidades.
        ->assertJsonPath('data.items.0.quantity', 2)
        ->assertJsonPath('data.items.0.name', 'Agua San Carlos 625 ml · Paquete x20');

    expect(stockOf($this->agua, $this->branch))->toBe(57);
    $pack = SaleDetail::query()->whereNotNull('presentation_id')->sole();
    expect($pack->quantity)->toBe(40)
        ->and((float) $pack->sub_total)->toBe(50.0)
        ->and($pack->displayName())->toBe('Agua San Carlos 625 ml · Paquete x20');

    $this->get(route('orders.track', Sale::sole()->tracking_token))->assertOk();
});

test('el tope por pedido cuenta paquetes, no unidades', function () {
    // 3 paquetes = 60 unidades, pero son 3 artículos: no choca con el máximo de 20 por producto.
    pedirOnline($this, [['product_id' => $this->agua->id, 'quantity' => 2, 'presentation_id' => $this->paquete->id]])->assertCreated();
});

test('un paquete de otro producto se rechaza y no aparta stock', function () {
    pedirOnline($this, [['product_id' => $this->cerveza->id, 'quantity' => 1, 'presentation_id' => $this->paquete->id]], ['adult_confirmed' => true])
        ->assertUnprocessable();

    expect(Sale::count())->toBe(0)->and(stockOf($this->cerveza, $this->branch))->toBe(50);
});

test('sin confirmar la mayoría de edad no se pide alcohol; confirmándola, sí', function () {
    pedirOnline($this, [['product_id' => $this->cerveza->id, 'quantity' => 2]])
        ->assertUnprocessable()->assertJsonValidationErrors('adult_confirmed');

    pedirOnline($this, [['product_id' => $this->cerveza->id, 'quantity' => 2]], ['adult_confirmed' => true])->assertCreated();
});

test('fuera del horario del distrito no se pide alcohol online, pero el agua sí', function () {
    reglasDeAlcohol(['hours_from' => '08:00', 'hours_to' => '23:00']);
    $this->travelTo(now()->setTimezone('America/Lima')->setTime(23, 30)->utc());

    pedirOnline($this, [['product_id' => $this->cerveza->id, 'quantity' => 1]], ['adult_confirmed' => true])
        ->assertUnprocessable()->assertJsonValidationErrors('items');
    pedirOnline($this, [['product_id' => $this->agua->id, 'quantity' => 1]])->assertCreated();
});
