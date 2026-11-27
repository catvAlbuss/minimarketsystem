<?php

use App\Models\Buy;
use App\Models\Customer;
use App\Models\InventoryStock;
use App\Models\Plan;
use App\Models\Products;
use App\Models\Provider;
use App\Models\StockMovement;
use App\Models\StockTransfer;
use Database\Seeders\SystemSeeder;
use Illuminate\Support\Facades\Cache;
use Inertia\Testing\AssertableInertia as Assert;

/*
 * Multisede (ADR-010): un catálogo por minimarket, el stock de cada sucursal y las transferencias.
 */

beforeEach(function () {
    $this->seed(SystemSeeder::class);
    $this->norte = makeBranch('Norte');
    $this->sur = makeBranch('Sur');
    $this->arroz = makeProduct($this->norte, ['name' => 'Arroz', 'stock' => 40]);
    InventoryStock::create(['branch_id' => $this->sur->id, 'product_id' => $this->arroz->id]);
    setStock($this->arroz, $this->sur, 10);

    $this->adminNorte = staffUser('administrator', ['branch_id' => $this->norte->id]);
    $this->adminSur = staffUser('administrator', ['branch_id' => $this->sur->id]);
});

/** El saldo de cada sucursal es la suma de sus movimientos en el kardex. */
function kardexCuadra(): void
{
    InventoryStock::query()->get()->each(fn (InventoryStock $s) => expect((int) StockMovement::where('product_id', $s->product_id)
        ->where('branch_id', $s->branch_id)->sum('quantity'))->toBe($s->quantity));
}

function enviar(object $test, $user, array $items, ?int $destino = null)
{
    return $test->actingAs($user)->post(route('inventory.transfers.store'), [
        'to_branch_id' => $destino ?? $test->sur->id,
        'items' => $items,
    ]);
}

test('el mismo producto tiene un stock por sucursal: vender en Norte no toca Sur', function () {
    $cajero = staffUser('cashier', ['branch_id' => $this->norte->id]);

    $this->actingAs($cajero)->postJson(route('sales.store'), [
        'id_customers' => Customer::first()->id, 'payment_method' => 'cash', 'voucher' => 'ticket',
        'items' => [['id' => $this->arroz->id, 'quantity' => 5]],
    ])->assertOk();

    expect(stockOf($this->arroz, $this->norte))->toBe(35)
        ->and(stockOf($this->arroz, $this->sur))->toBe(10);
    kardexCuadra();
});

test('un usuario global elige en qué sucursal vende la caja', function () {
    $root = staffUser('root');
    $venta = fn (array $extra) => $this->actingAs($root)->postJson(route('sales.store'), [
        'id_customers' => Customer::first()->id, 'payment_method' => 'cash', 'voucher' => 'ticket',
        'items' => [['id' => $this->arroz->id, 'quantity' => 2]], ...$extra,
    ]);

    $venta([])->assertUnprocessable()->assertJsonValidationErrors('branch_id');
    $venta(['branch_id' => $this->sur->id])->assertOk();

    expect(stockOf($this->arroz, $this->sur))->toBe(8)->and(stockOf($this->arroz, $this->norte))->toBe(40);
});

test('la caja de cada sucursal lista el catálogo con su propio stock', function () {
    makeProduct($this->sur, ['name' => 'Solo en Sur']);

    $this->actingAs(staffUser('cashier', ['branch_id' => $this->norte->id]))->get(route('sales.index'))
        ->assertInertia(fn (Assert $page) => $page->has('products', 1)
            ->where('products.0.name', 'Arroz')->where('products.0.stock', 40));
});

test('un producto dado de alta en una sucursal es del catálogo, pero solo esa sucursal lo maneja', function () {
    $this->actingAs($this->adminSur)->post(route('products.store'), [
        'id_categories' => $this->arroz->id_categories, 'code' => 'NUEVO-SUR', 'name' => 'Quinua', 'description' => 'x',
        'unit_price' => 5, 'higher_price' => 4, 'stock' => 12, 'expiration_date' => now()->addYear()->toDateString(),
        'promotion_discount' => 0, 'state' => 'active', 'branch_id' => $this->norte->id, // se ignora
    ])->assertSessionHasNoErrors();

    $quinua = Products::where('code', 'NUEVO-SUR')->sole();
    expect(stockOf($quinua, $this->sur))->toBe(12)
        ->and(InventoryStock::where('product_id', $quinua->id)->pluck('branch_id')->all())->toBe([$this->sur->id]);

    $this->actingAs($this->adminNorte)->get(route('products.index'))
        ->assertInertia(fn (Assert $page) => $page->where('products.data', fn ($data) => collect($data)->pluck('name')->doesntContain('Quinua')));
});

test('una compra recibida en Sur de un producto que solo maneja Norte lo habilita en Sur', function () {
    $fideos = makeProduct($this->norte, ['name' => 'Fideos', 'stock' => 3]);
    $provider = Provider::create(['id_products' => $fideos->id, 'ruc' => '20123456789', 'company_name' => 'Distribuidora',
        'contact_person' => 'Ana', 'phone' => 999999999, 'email' => 'd@example.com', 'address' => 'Lima', 'category' => 'wholesaler',
        'description_products' => 'Abarrotes', 'status' => 'active']);

    $this->actingAs($this->adminSur)->post(route('buys.order'), [
        'id_provider' => $provider->id, 'items' => [['id_products' => $fideos->id, 'quantity' => 24]],
    ])->assertSessionHasNoErrors();
    $buy = Buy::sole();
    expect($buy->branch_id)->toBe($this->sur->id);

    $this->actingAs($this->adminSur)->put(route('buys.update', $buy), [
        'id_provider' => $provider->id, 'total' => $buy->total, 'payment_method' => 'cash', 'payment_status' => 'delivered',
    ])->assertSessionHasNoErrors();

    expect(stockOf($fideos, $this->sur))->toBe(24)->and(stockOf($fideos, $this->norte))->toBe(3);
    kardexCuadra();
});

test('transferencia: sale del origen al enviarla, entra al destino al recibirla y queda en el kardex', function () {
    enviar($this, $this->adminNorte, [['product_id' => $this->arroz->id, 'quantity' => 15]])->assertSessionHasNoErrors();
    $transfer = StockTransfer::sole();

    // En tránsito: ya salió de Norte y aún no entra a Sur.
    expect($transfer->status)->toBe(StockTransfer::SENT)
        ->and(stockOf($this->arroz, $this->norte))->toBe(25)
        ->and(stockOf($this->arroz, $this->sur))->toBe(10);

    $this->actingAs($this->adminNorte)->post(route('inventory.transfers.receive', $transfer))->assertForbidden(); // la recibe el destino
    $this->actingAs($this->adminSur)->post(route('inventory.transfers.cancel', $transfer))->assertForbidden(); // la anula el origen
    $this->actingAs($this->adminSur)->post(route('inventory.transfers.receive', $transfer))->assertSessionHasNoErrors();
    $this->actingAs($this->adminSur)->post(route('inventory.transfers.receive', $transfer))->assertStatus(409); // no entra dos veces

    expect($transfer->fresh()->status)->toBe(StockTransfer::RECEIVED)
        ->and(stockOf($this->arroz, $this->sur))->toBe(25)
        ->and(StockMovement::where('reference_type', $transfer->getMorphClass())->pluck('type')->sort()->values()->all())
        ->toBe([StockMovement::TRANSFER_IN, StockMovement::TRANSFER_OUT]);
    kardexCuadra();
});

test('anular una transferencia en tránsito devuelve el stock al origen; después ya no se recibe', function () {
    enviar($this, $this->adminNorte, [['product_id' => $this->arroz->id, 'quantity' => 15]]);
    $transfer = StockTransfer::sole();

    $this->actingAs($this->adminNorte)->post(route('inventory.transfers.cancel', $transfer))->assertSessionHasNoErrors();
    $this->actingAs($this->adminSur)->post(route('inventory.transfers.receive', $transfer))->assertStatus(409);

    expect(stockOf($this->arroz, $this->norte))->toBe(40)->and(stockOf($this->arroz, $this->sur))->toBe(10);
    kardexCuadra();
});

test('no se envía más de lo que hay, ni a la misma sucursal; el destino puede no manejar aún el producto', function () {
    enviar($this, $this->adminNorte, [['product_id' => $this->arroz->id, 'quantity' => 41]])->assertStatus(409);
    enviar($this, $this->adminNorte, [['product_id' => $this->arroz->id, 'quantity' => 1]], $this->norte->id)->assertSessionHasErrors('to_branch_id');
    expect(StockTransfer::count())->toBe(0)->and(stockOf($this->arroz, $this->norte))->toBe(40);

    $este = makeBranch('Este');
    enviar($this, $this->adminNorte, [['product_id' => $this->arroz->id, 'quantity' => 4]], $este->id)->assertSessionHasNoErrors();
    $this->actingAs(staffUser('root'))->post(route('inventory.transfers.receive', StockTransfer::sole()))->assertSessionHasNoErrors();
    expect(stockOf($this->arroz, $este))->toBe(4);
});

test('las transferencias son solo de planes con sedes y solo con permiso de inventario', function () {
    $cajero = staffUser('cashier', ['branch_id' => $this->norte->id]);
    enviar($this, $cajero, [['product_id' => $this->arroz->id, 'quantity' => 1]])->assertForbidden();

    $plan = Plan::create(['code' => 'una-sede', 'name' => 'Una sede', 'billing_cycle' => 'monthly', 'price_cents' => 0, 'is_public' => false,
        'limits' => ['branches' => null, 'users' => null], 'features' => ['reports' => true, 'transfers' => false]]);
    $subscription = $this->tenant->subscription;
    $subscription->applyPlan($plan);
    $subscription->save();

    enviar($this, $this->adminNorte, [['product_id' => $this->arroz->id, 'quantity' => 1]])->assertForbidden();
    $this->actingAs($this->adminNorte)->get(route('inventory.transfers.index'))->assertForbidden();
    expect(stockOf($this->arroz, $this->norte))->toBe(40);
});

test('el personal ve las transferencias que salen o llegan a su sucursal', function () {
    $este = makeBranch('Este');
    enviar($this, $this->adminNorte, [['product_id' => $this->arroz->id, 'quantity' => 1]]);
    $this->actingAs(staffUser('root'))->post(route('inventory.transfers.store'), [
        'from_branch_id' => $this->norte->id, 'to_branch_id' => $este->id, 'items' => [['product_id' => $this->arroz->id, 'quantity' => 1]],
    ])->assertSessionHasNoErrors();
    expect(StockTransfer::count())->toBe(2);

    $this->actingAs($this->adminSur)->get(route('inventory.transfers.index'))
        ->assertInertia(fn (Assert $page) => $page->component('inventory/Transfers')->has('transfers.data', 1));
});

test('tienda online: con sucursal muestra su stock; sin sucursal pide elegirla si varias tienen el carrito', function () {
    $this->getJson('/api/storefront/products?branch_id='.$this->sur->id)->assertJsonPath('data.0.availability', 'in_stock');
    setStock($this->arroz, $this->sur, 0);
    Cache::flush(); // el catálogo público se cachea 60 s y el stock no lo invalida (el checkout revalida)
    $this->getJson('/api/storefront/products?branch_id='.$this->sur->id)->assertJsonCount(0, 'data');
    $this->getJson('/api/storefront/products')->assertJsonCount(1, 'data'); // disponible en alguna

    setStock($this->arroz, $this->sur, 10);
    $this->postJson('/api/storefront/checkout', [...contacto(), 'items' => [['product_id' => $this->arroz->id, 'quantity' => 1]]])
        ->assertUnprocessable()->assertJsonValidationErrors('branch_id');
    $this->postJson('/api/storefront/checkout', [...contacto(), 'branch_id' => $this->sur->id, 'items' => [['product_id' => $this->arroz->id, 'quantity' => 1]]])
        ->assertCreated();

    expect(stockOf($this->arroz, $this->sur))->toBe(9)->and(stockOf($this->arroz, $this->norte))->toBe(40);
});

// ── Revisión de seguridad de Multisede ───────────────────────────────────────

function fichaArroz(object $test, array $cambios = []): array
{
    $p = $test->arroz->fresh();

    return [
        'id_categories' => $p->id_categories, 'code' => $p->code, 'name' => $p->name, 'description' => $p->description,
        'unit_price' => $p->unit_price, 'higher_price' => $p->higher_price, 'expiration_date' => substr((string) $p->expiration_date, 0, 10),
        'promotion_discount' => $p->promotion_discount, 'state' => $p->state, 'stock' => $p->stockIn($test->norte->id), ...$cambios,
    ];
}

test('ALTO: el admin de una sucursal no cambia el precio de un producto que otra sucursal también vende', function () {
    $this->actingAs($this->adminNorte)->put(route('products.update', $this->arroz), fichaArroz($this, ['unit_price' => 0.01]))
        ->assertForbidden();
    $this->actingAs($this->adminNorte)->put(route('products.update', $this->arroz), fichaArroz($this, ['state' => 'inactive']))
        ->assertForbidden();

    // Sí ajusta el stock de su sucursal con la misma ficha.
    $this->actingAs($this->adminNorte)->put(route('products.update', $this->arroz), fichaArroz($this, ['stock' => 38]))
        ->assertSessionHasNoErrors();

    expect((float) $this->arroz->fresh()->unit_price)->toBe(10.0)
        ->and($this->arroz->fresh()->state)->toBe('active')
        ->and(stockOf($this->arroz, $this->norte))->toBe(38)
        ->and(stockOf($this->arroz, $this->sur))->toBe(10);

    // Un producto que solo maneja su sucursal sí lo edita completo.
    $propio = makeProduct($this->norte, ['name' => 'Solo Norte']);
    $this->actingAs($this->adminNorte)->put(route('products.update', $propio), [
        ...fichaArroz($this), 'id_categories' => $propio->id_categories, 'code' => $propio->code, 'name' => 'Solo Norte',
        'unit_price' => 12, 'stock' => 50,
    ])->assertSessionHasNoErrors();
    expect((float) $propio->fresh()->unit_price)->toBe(12.0);
});

test('MEDIO: guardar la ficha no sobrescribe el stock con un valor viejo', function () {
    $root = staffUser('root');
    $visto = 40;
    $this->actingAs(staffUser('cashier', ['branch_id' => $this->norte->id]))->postJson(route('sales.store'), [
        'id_customers' => Customer::first()->id, 'payment_method' => 'cash', 'voucher' => 'ticket',
        'items' => [['id' => $this->arroz->id, 'quantity' => 3]],
    ])->assertOk();

    // Solo editó la descripción: el stock que vio (40) no se aplica encima del actual (37).
    $this->actingAs($root)->put(route('products.update', $this->arroz), fichaArroz($this, [
        'description' => 'Nueva', 'stock' => $visto, 'expected_stock' => $visto, 'branch_id' => $this->norte->id,
    ]))->assertSessionHasNoErrors();
    expect(stockOf($this->arroz, $this->norte))->toBe(37);

    // Cambió el stock sobre un saldo que ya no existe: se avisa, no se pisa.
    $this->actingAs($root)->put(route('products.update', $this->arroz), fichaArroz($this, [
        'stock' => 45, 'expected_stock' => $visto, 'branch_id' => $this->norte->id,
    ]))->assertStatus(409);
    expect(stockOf($this->arroz, $this->norte))->toBe(37);
});

test('bajar de plan no congela la mercadería en tránsito; una sucursal inactiva no recibe', function () {
    enviar($this, $this->adminNorte, [['product_id' => $this->arroz->id, 'quantity' => 5]]);
    $plan = Plan::create(['code' => 'una-sede-2', 'name' => 'Una sede', 'billing_cycle' => 'monthly', 'price_cents' => 0, 'is_public' => false,
        'limits' => ['branches' => null, 'users' => null], 'features' => ['transfers' => false]]);
    $subscription = $this->tenant->subscription;
    $subscription->applyPlan($plan);
    $subscription->save();

    $this->sur->update(['state' => 'inactive']);
    $this->actingAs($this->adminSur)->post(route('inventory.transfers.receive', StockTransfer::sole()))->assertStatus(409);
    $this->actingAs($this->adminNorte)->post(route('inventory.transfers.cancel', StockTransfer::sole()))->assertSessionHasNoErrors();

    expect(stockOf($this->arroz, $this->norte))->toBe(40);
});

test('con varias sucursales, el personal de una no agrega categorías al catálogo compartido', function () {
    $this->adminNorte->givePermissionTo('create categories');
    $this->actingAs($this->adminNorte)->post(route('categories.store'), ['name' => 'Nueva', 'description' => 'x'])->assertForbidden();
    $this->actingAs(staffUser('root'))->post(route('categories.store'), ['name' => 'Nueva', 'description' => 'x'])->assertSessionHasNoErrors();
});
