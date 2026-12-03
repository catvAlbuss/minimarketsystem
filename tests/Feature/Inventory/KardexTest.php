<?php

use App\Inventory\StockLedger;
use App\Models\Buy;
use App\Models\Customer;
use App\Models\InventoryStock;
use App\Models\Products;
use App\Models\Provider;
use App\Models\Sale;
use App\Models\StockMovement;
use Database\Seeders\SystemSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

/*
 * Fase 2.2: kardex. Todo cambio de stock queda registrado y products.stock es siempre la suma de sus
 * movimientos.
 */

beforeEach(function () {
    $this->seed(SystemSeeder::class);
    $this->branch = makeBranch('Tienda');
    $this->product = makeProduct($this->branch, ['unit_price' => 10, 'stock' => 50]);
    $this->admin = staffUser('administrator', ['branch_id' => $this->branch->id]);
    $this->cajero = staffUser('cashier', ['branch_id' => $this->branch->id]);
});

function movementsOf(Products $product): array
{
    return StockMovement::where('product_id', $product->id)->orderBy('id')->get()
        ->map(fn (StockMovement $m) => [$m->type, $m->quantity, $m->balance_after])->all();
}

/** El saldo de cada producto en cada sucursal es la suma de sus movimientos en esa sucursal. */
function assertStockMatchesKardex(): void
{
    InventoryStock::query()->get()->each(fn (InventoryStock $s) => expect((int) StockMovement::where('product_id', $s->product_id)
        ->where('branch_id', $s->branch_id)->sum('quantity'))
        ->toBe($s->quantity, "El kardex del producto {$s->product_id} no cuadra en la sucursal {$s->branch_id}"));
}

test('una venta en caja queda en el kardex con su documento y quién la hizo', function () {
    $this->actingAs($this->cajero)->postJson(route('sales.store'), [
        'id_customers' => Customer::first()->id, 'payment_method' => 'cash', 'voucher' => 'ticket',
        'items' => [['id' => $this->product->id, 'quantity' => 3]],
    ])->assertOk();

    $movement = StockMovement::where('type', StockMovement::SALE)->sole();
    expect(movementsOf($this->product))->toBe([['initial', 50, 50], ['sale', -3, 47]])
        ->and($movement->reference)->toBeInstanceOf(Sale::class)
        ->and($movement->user_id)->toBe($this->cajero->id)
        ->and($movement->branch_id)->toBe($this->branch->id);
});

test('un pedido online y su rechazo quedan en el kardex', function () {
    $this->postJson('/api/storefront/checkout', [...contacto(), 'items' => [['product_id' => $this->product->id, 'quantity' => 4]]])->assertCreated();
    $sale = Sale::latest('id')->first();

    $this->actingAs($this->cajero)->post(route('sales.reject', $sale));

    expect(movementsOf($this->product))->toBe([['initial', 50, 50], ['online_order', -4, 46], ['release', 4, 50]])
        ->and(StockMovement::where('type', 'release')->sole()->reason)->toBe('Pedido rechazado');
});

test('la expiración de un pedido devuelve el stock con su motivo', function () {
    $this->postJson('/api/storefront/checkout', [...contacto(), 'items' => [['product_id' => $this->product->id, 'quantity' => 2]]])->assertCreated();
    $this->travel(3)->hours();

    $this->artisan('storefront:expire-pending');

    expect(StockMovement::where('type', 'release')->sole()->reason)->toBe('Pedido expirado sin confirmar');
    assertStockMatchesKardex();
});

test('cambiar el stock desde la ficha del producto es un ajuste registrado (antes se sobrescribía sin rastro)', function () {
    $this->actingAs($this->admin)->put(route('products.update', $this->product), [
        'id_categories' => $this->product->id_categories, 'name' => $this->product->name, 'description' => 'x',
        'unit_price' => 10, 'higher_price' => 9, 'stock' => 45, 'expiration_date' => now()->addYear()->toDateString(),
        'promotion_discount' => 0, 'state' => 'active',
    ])->assertSessionHasNoErrors();

    $ajuste = StockMovement::where('type', StockMovement::ADJUSTMENT)->sole();
    expect([$ajuste->quantity, $ajuste->balance_after, $ajuste->user_id])->toBe([-5, 45, $this->admin->id])
        ->and(stockOf($this->product))->toBe(45);
});

test('el alta de un producto registra su saldo inicial', function () {
    $this->actingAs($this->admin)->post(route('products.store'), [
        'id_categories' => $this->product->id_categories, 'code' => 'NUEVO-1', 'name' => 'Nuevo', 'description' => 'x',
        'unit_price' => 5, 'higher_price' => 4, 'stock' => 12, 'expiration_date' => now()->addYear()->toDateString(),
        'promotion_discount' => 0, 'state' => 'active',
    ])->assertSessionHasNoErrors();

    expect(movementsOf(Products::where('code', 'NUEVO-1')->sole()))->toBe([['initial', 12, 12]]);
});

test('un minimarket nuevo crea su primer producto solo con nombre, código, precio y stock', function () {
    // Sin categorías propias, sin descripción, sin vencimiento y sin costo: antes, validación imposible
    // (no había categoría que elegir) y un 500 por el costo NULL.
    $this->actingAs($this->admin)->post(route('products.store'), [
        'code' => '7750182002363', 'name' => 'Inca Kola 500 ml', 'unit_price' => 3.5, 'higher_price' => 0,
        'stock' => 24, 'promotion_discount' => 0, 'state' => 'active',
        'id_categories' => '', 'description' => '', 'expiration_date' => '', 'cost_price' => '',
    ])->assertSessionHasNoErrors();

    $producto = Products::with('category')->where('code', '7750182002363')->sole();
    expect($producto->category->name)->toBe('General')
        ->and($producto->expiration_date)->toBeNull()
        ->and((float) $producto->cost_price)->toBe(0.0)
        ->and(movementsOf($producto))->toBe([['initial', 24, 24]]);
});

test('los datos que faltan se piden con un mensaje que concuerda', function () {
    $this->actingAs($this->admin)->post(route('products.store'), ['code' => 'X-1', 'unit_price' => 1, 'higher_price' => 0, 'stock' => 0, 'promotion_discount' => 0, 'state' => 'active'])
        ->assertSessionHasErrors(['name' => 'Falta el nombre.']);
});

test('recibir una compra suma su stock una sola vez; después no se deshace ni se borra', function () {
    $provider = Provider::create([
        'id_products' => $this->product->id, 'ruc' => '20123456789', 'company_name' => 'Distribuidora', 'contact_person' => 'Ana',
        'phone' => 999999999, 'email' => 'd@example.com', 'address' => 'Lima', 'category' => 'wholesaler',
        'description_products' => 'Abarrotes', 'status' => 'active',
    ]);
    $this->actingAs($this->admin)->post(route('buys.order'), [
        'id_provider' => $provider->id, 'items' => [['id_products' => $this->product->id, 'quantity' => 24]],
    ])->assertSessionHasNoErrors();
    $buy = Buy::sole();
    expect(stockOf($this->product))->toBe(50); // pedida, aún no recibida

    $recibir = fn (string $estado) => $this->actingAs($this->admin)->put(route('buys.update', $buy), [
        'id_provider' => $provider->id, 'total' => $buy->total, 'payment_method' => 'cash', 'payment_status' => $estado,
    ]);

    $recibir('delivered')->assertSessionHasNoErrors();
    $recibir('delivered')->assertSessionHasNoErrors(); // dos veces: no suma de nuevo
    $recibir('pending')->assertSessionHasErrors('payment_status');
    $this->actingAs(staffUser('root'))->delete(route('buys.destroy', $buy))->assertSessionHasErrors('delete');

    expect(movementsOf($this->product))->toBe([['initial', 50, 50], ['purchase', 24, 74]])
        ->and(StockMovement::where('type', 'purchase')->sole()->reference->is($buy))->toBeTrue()
        ->and($buy->fresh()->received_at)->not->toBeNull();
});

test('el kardex cuadra con el stock tras un día mezclado de operaciones', function () {
    $otro = makeProduct($this->branch, ['stock' => 30]);
    $venta = fn (array $items) => $this->actingAs($this->cajero)->postJson(route('sales.store'), [
        'id_customers' => Customer::first()->id, 'payment_method' => 'cash', 'voucher' => 'ticket', 'items' => $items,
    ]);

    $venta([['id' => $this->product->id, 'quantity' => 5], ['id' => $otro->id, 'quantity' => 2]])->assertOk();
    $venta([['id' => $otro->id, 'quantity' => 40]])->assertConflict(); // rechazada: no deja rastro
    $this->postJson('/api/storefront/checkout', [...contacto(), 'items' => [['product_id' => $otro->id, 'quantity' => 3]]])->assertCreated();
    $this->actingAs(staffUser('root'))->delete(route('sales.destroy', Sale::where('status', 'completed')->first()));
    app(StockLedger::class)->move($this->product->id, $this->branch->id, -1, StockMovement::ADJUSTMENT, null, 'Merma');

    assertStockMatchesKardex();
    expect(stockOf($this->product))->toBe(49)
        ->and(stockOf($otro))->toBe(27);
});

test('el kardex no permite saldos negativos ni modificar movimientos', function () {
    expect(fn () => app(StockLedger::class)->move($this->product->id, $this->branch->id, -51, StockMovement::ADJUSTMENT))
        ->toThrow(ConflictHttpException::class);

    $movement = StockMovement::first();
    expect(fn () => $movement->update(['quantity' => 999]))->toThrow(LogicException::class)
        ->and(fn () => $movement->delete())->toThrow(LogicException::class);
});

test('pantalla de kardex: por sucursal y solo con permiso de inventario', function () {
    $otraSucursal = makeBranch('Otra');
    makeProduct($otraSucursal, ['name' => 'De otra sucursal']);

    $this->actingAs($this->cajero)->get(route('inventory.kardex'))->assertForbidden();

    $this->actingAs($this->admin)->get(route('inventory.kardex'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('inventory/Kardex')
            ->has('movements.data', 1)
            ->where('movements.data.0.product.name', $this->product->name));
});

test('al cambiar la imagen de un producto, la anterior se borra solo después de guardar', function () {
    Storage::fake('public');
    $datos = [
        'id_categories' => $this->product->id_categories, 'name' => $this->product->name, 'description' => 'x',
        'unit_price' => 10, 'higher_price' => 9, 'stock' => 50, 'expiration_date' => now()->addYear()->toDateString(),
        'promotion_discount' => 0, 'state' => 'active',
    ];

    $this->actingAs($this->admin)->put(route('products.update', $this->product), [...$datos, 'image' => UploadedFile::fake()->image('a.jpg')]);
    $primera = $this->product->fresh()->getRawOriginal('image');
    $this->actingAs($this->admin)->put(route('products.update', $this->product), [...$datos, 'image' => UploadedFile::fake()->image('b.jpg')]);
    $segunda = $this->product->fresh()->getRawOriginal('image');

    Storage::disk('public')->assertMissing($primera);
    Storage::disk('public')->assertExists($segunda);
    expect(Storage::disk('public')->allFiles())->toHaveCount(1);
});

test('editar una compra guarda su comprobante y su fecha (antes se validaban pero no se guardaban)', function () {
    $provider = Provider::create([
        'id_products' => $this->product->id, 'ruc' => '20123456789', 'company_name' => 'Distribuidora', 'contact_person' => 'Ana',
        'phone' => 999999999, 'email' => 'd@example.com', 'address' => 'Lima', 'category' => 'wholesaler',
        'description_products' => 'Abarrotes', 'status' => 'active',
    ]);
    $buy = Buy::create(['branch_id' => $this->branch->id, 'id_provider' => $provider->id, 'id_users' => $this->admin->id,
        'voucher_number' => 'F001-1', 'total' => 10, 'payment_method' => 'cash', 'payment_status' => 'pending']);

    $this->actingAs($this->admin)->put(route('buys.update', $buy), [
        'id_provider' => $provider->id, 'total' => 10, 'payment_method' => 'cash', 'payment_status' => 'pending',
        'voucher_number' => 'F001-999', 'date_time' => '2026-11-20 10:00:00',
    ])->assertSessionHasNoErrors();

    expect($buy->fresh()->voucher_number)->toBe('F001-999')
        ->and($buy->fresh()->date_time)->toStartWith('2026-11-20');
});
