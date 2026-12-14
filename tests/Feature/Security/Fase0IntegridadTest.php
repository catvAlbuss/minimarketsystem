<?php

use App\Models\Category;
use App\Models\Customer;
use App\Models\Products;
use App\Models\Sale;
use App\Models\SaleDetail;
use App\Models\User;
use Database\Seeders\SystemSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\DB;

/*
 * Regresiones del bloque 5 de la Fase 0: integridad de ventas y stock (docs/12-fase-0-seguridad.md).
 * La tienda física (POS) y la online venden del MISMO inventario.
 */

beforeEach(function () {
    $this->seed(SystemSeeder::class);
    $this->branch = makeBranch('Tienda');
    $this->product = makeProduct($this->branch, ['unit_price' => 10, 'stock' => 5]);
    $this->cajero = staffUser('cashier', ['branch_id' => $this->branch->id]);
});

function posSale(array $items, array $overrides = []): array
{
    return [
        'id_customers' => Customer::first()->id,
        'igv' => 0,
        'total' => 0.01,              // lo que diga el navegador se ignora
        'payment_method' => 'cash',
        'voucher' => 'ticket',
        'items' => $items,
        ...$overrides,
    ];
}

// ── POS: precios y stock del servidor (S-H1) ─────────────────────────────────

test('S-H1: el POS calcula precios y totales en el servidor (IGV incluido, no se suma encima)', function () {
    $this->actingAs($this->cajero)->postJson(route('sales.store'), posSale([
        ['id' => $this->product->id, 'quantity' => 2, 'price_unit' => 0.01, 'total' => 0.02],
    ], ['igv' => 0.18]))->assertOk()->assertJsonPath('total', 20); // 2 × 10, el IGV ya está en el precio

    $sale = Sale::latest('id')->first();
    expect((float) $sale->total)->toBe(20.0)
        ->and((float) $sale->igv)->toBe(0.18)
        ->and((float) $sale->saleDetails->first()->sub_total)->toBe(20.0)
        ->and($sale->id_users)->toBe($this->cajero->id)
        ->and(stockOf($this->product))->toBe(3);
});

test('precio único: la caja cobra lo mismo que la tienda online, con la misma promoción', function () {
    $this->product->update(['promotion_discount' => 20]); // 10 → 8

    $this->actingAs($this->cajero)->postJson(route('sales.store'), posSale([['id' => $this->product->id, 'quantity' => 1]]))
        ->assertJsonPath('total', 8);
    $this->postJson('/api/storefront/checkout', [...contacto(), 'items' => [['product_id' => $this->product->id, 'quantity' => 1]]])
        ->assertJsonPath('data.total', 8);

    $posDetail = Sale::where('status', 'completed')->latest('id')->first()->saleDetails->first();
    expect((float) $posDetail->discount)->toBe(2.0);

    $this->actingAs($this->cajero)->get(route('sales.index'))
        ->assertInertia(fn ($page) => $page->where('products.0.final_price', 8));
});

test('el ticket PDF muestra el total cobrado y, si se activa, el IGV desglosado', function () {
    $this->actingAs($this->cajero)->postJson(route('sales.store'), posSale([['id' => $this->product->id, 'quantity' => 2]]))->assertOk();
    $sale = Sale::latest('id')->first()->load(['customer', 'user', 'saleDetails.product']);

    $render = fn (): string => view('pdf.sale_ticket', ['sale' => $sale, 'storeName' => 'Bodega Rosa'])->render();

    expect($render())->toContain('Bodega Rosa')->toContain('S/ 20.00')->not->toContain('IGV');

    config(['tickets.show_igv' => true]);
    $html = $render();

    expect($html)->toContain('S/ 20.00')   // total cobrado
        ->toContain('S/ 16.95')            // op. gravada = 20 / 1.18
        ->toContain('S/ 3.05')             // IGV incluido
        ->not->toContain('S/ 23.60');      // antes se sumaba el 18 % encima
});

test('S-H1: el POS no deja el stock en negativo, tampoco repitiendo el producto en varias líneas', function () {
    $this->actingAs($this->cajero)->postJson(route('sales.store'), posSale([
        ['id' => $this->product->id, 'quantity' => 6],
    ]))->assertConflict();

    $this->actingAs($this->cajero)->postJson(route('sales.store'), posSale([
        ['id' => $this->product->id, 'quantity' => 3],
        ['id' => $this->product->id, 'quantity' => 3],
    ]))->assertConflict();

    expect(stockOf($this->product))->toBe(5)
        ->and(Sale::count())->toBe(0);
});

test('S-H1: el POS no vende productos desactivados', function () {
    $this->product->update(['state' => 'inactive']);

    $this->actingAs($this->cajero)->postJson(route('sales.store'), posSale([['id' => $this->product->id, 'quantity' => 1]]))
        ->assertUnprocessable();
});

test('caja y web comparten inventario: lo que vende la caja ya no se puede pedir online', function () {
    $this->actingAs($this->cajero)->postJson(route('sales.store'), posSale([['id' => $this->product->id, 'quantity' => 5]]))
        ->assertOk();

    $this->postJson('/api/storefront/checkout', [...contacto(),
        'items' => [['product_id' => $this->product->id, 'quantity' => 1]],
        'payment_method' => 'cash',
    ])->assertConflict();

    expect(stockOf($this->product))->toBe(0);
});

test('un pedido online pendiente reserva stock que la caja ya no puede vender', function () {
    $this->postJson('/api/storefront/checkout', [...contacto(),
        'items' => [['product_id' => $this->product->id, 'quantity' => 2]],
        'payment_method' => 'cash',
    ])->assertCreated();

    $this->actingAs($this->cajero)->postJson(route('sales.store'), posSale([['id' => $this->product->id, 'quantity' => 4]]))
        ->assertConflict();

    expect(stockOf($this->product))->toBe(3);
});

test('A1: pedidos online sin pagar no pueden dejar sin stock a la tienda física', function () {
    setStock($this->product, $this->branch, 100);
    $this->withoutMiddleware(ThrottleRequests::class);
    $pedido = [...contacto(), 'items' => [['product_id' => $this->product->id, 'quantity' => 20]], 'payment_method' => 'cash'];

    // Un script hace pedidos hasta que el servidor lo frena: como máximo aparta la mitad del inventario.
    $aceptados = collect(range(1, 6))->filter(
        fn () => $this->postJson('/api/storefront/checkout', $pedido)->status() === 201
    )->count();

    expect($aceptados)->toBe(2) // 40 unidades; la tercera llevaría la reserva a 60 > 50
        ->and(stockOf($this->product))->toBe(60);

    // La caja sigue vendiendo.
    $this->actingAs($this->cajero)->postJson(route('sales.store'), posSale([['id' => $this->product->id, 'quantity' => 1]]))
        ->assertOk();
});

// ── Transiciones de estado (S-M5) ────────────────────────────────────────────

test('S-M5: rechazar dos veces devuelve el stock una sola vez', function () {
    $sale = makeSale($this->branch, ['status' => 'pending_activation']);
    $productId = $sale->saleDetails()->first()->id_products;
    $stockInicial = stockOf(Products::find($productId));

    $this->actingAs($this->cajero)->post(route('sales.reject', $sale));
    $this->actingAs($this->cajero)->post(route('sales.reject', $sale))->assertSessionHas('error');

    expect(stockOf(Products::find($productId)))->toBe($stockInicial + 1);
});

test('S-M5: una venta expirada no se puede rechazar (no devuelve stock otra vez)', function () {
    $sale = makeSale($this->branch, ['status' => 'pending_activation']);
    $productId = $sale->saleDetails()->first()->id_products;
    $stockInicial = stockOf(Products::find($productId));

    expect($sale->transitionTo('expired', ['pending_activation'], releaseStock: true))->toBeTrue();
    $this->actingAs($this->cajero)->post(route('sales.reject', $sale))->assertSessionHas('error');

    expect(stockOf(Products::find($productId)))->toBe($stockInicial + 1);
});

test('S-M5: borrar una venta rechazada no devuelve el stock por segunda vez', function () {
    $root = staffUser('root');
    $sale = makeSale($this->branch, ['status' => 'pending_activation']);
    $productId = $sale->saleDetails()->first()->id_products;
    $stockInicial = stockOf(Products::find($productId));

    $this->actingAs($root)->post(route('sales.reject', $sale));
    $this->actingAs($root)->delete(route('sales.destroy', $sale))->assertRedirect();

    expect(stockOf(Products::find($productId)))->toBe($stockInicial + 1)
        ->and(Sale::find($sale->id))->toBeNull();
});

test('una venta registrada no permite cambiar su total ni su IGV', function () {
    $root = staffUser('root');
    $sale = makeSale($this->branch, ['total' => 50, 'igv' => 0.18]);

    $this->actingAs($root)->put(route('sales.update', $sale), [
        'id_customers' => $sale->id_customers,
        'payment_method' => 'yape',
        'voucher' => 'ticket',
        'total' => 1,
        'igv' => 0,
    ])->assertRedirect();

    $sale->refresh();
    expect((float) $sale->total)->toBe(50.0)
        ->and((float) $sale->igv)->toBe(0.18)
        ->and($sale->payment_method)->toBe('yape');
});

// ── El historial no se borra en cascada (S-H10) ──────────────────────────────

test('S-H10: dar de baja a un empleado conserva sus ventas y su nombre en el historial', function () {
    $root = staffUser('root');
    $sale = makeSale($this->branch, ['id_users' => $this->cajero->id]);

    $this->actingAs($root)->delete(route('users.destroy', $this->cajero))->assertRedirect();

    expect(User::find($this->cajero->id))->toBeNull()
        ->and(Sale::find($sale->id))->not->toBeNull()
        ->and(Sale::find($sale->id)->user->name)->toBe($this->cajero->name);
});

test('S-H10: dar de baja un empleado le impide iniciar sesión', function () {
    $this->cajero->delete();

    $this->post(route('login.store'), ['email' => $this->cajero->email, 'password' => 'password']);

    $this->assertGuest();
});

test('S-H10: eliminar un cliente o un producto conserva las ventas y sus líneas', function () {
    $root = staffUser('root');
    $customer = Customer::create(['dni' => '45678912', 'name' => 'Rosa', 'last_name' => 'Quispe', 'birthday' => '1990-01-01',
        'email' => 'rosa@example.com', 'phone' => '987654321', 'address' => 'Lima']);
    $sale = makeSale($this->branch, ['id_customers' => $customer->id]);
    $product = $sale->saleDetails()->first()->product;

    $this->actingAs($root)->delete(route('customers.destroy', $customer))->assertRedirect();
    $this->actingAs($root)->delete(route('products.destroy', $product))->assertRedirect();

    $sale = Sale::with(['customer', 'saleDetails.product'])->find($sale->id);
    expect($sale)->not->toBeNull()
        ->and($sale->customer->name)->toBe('Rosa')
        ->and($sale->saleDetails)->toHaveCount(1)
        ->and($sale->saleDetails->first()->product->name)->toBe($product->name)
        ->and(Products::find($product->id))->toBeNull(); // ya no está en el catálogo
});

test('S-H10: la base de datos impide borrar físicamente un producto con ventas', function () {
    $sale = makeSale($this->branch);
    $product = $sale->saleDetails()->first()->product;

    // Savepoint: en PostgreSQL un error aborta la transacción del test y no se podría seguir consultando.
    expect(fn () => DB::transaction(fn () => $product->forceDelete()))->toThrow(QueryException::class);
    expect(SaleDetail::where('id_sales', $sale->id)->count())->toBe(1);
});

test('una categoría con productos eliminados tampoco se puede borrar', function () {
    $admin = staffUser('root');
    $category = Category::find($this->product->id_categories);
    $this->product->delete();

    $this->actingAs($admin)->delete(route('categories.destroy', $category))->assertSessionHasErrors('delete');

    expect($category->fresh())->not->toBeNull();
});

test('un DNI de cliente eliminado no recupera la ficha desde el checkout público', function () {
    $customer = Customer::create(['dni' => '45678912', 'name' => 'Rosa', 'last_name' => 'Quispe', 'birthday' => '1990-01-01',
        'email' => 'rosa@example.com', 'phone' => '987654321', 'address' => 'Lima']);
    $customer->delete();

    $this->postJson('/api/storefront/checkout', [
        'items' => [['product_id' => $this->product->id, 'quantity' => 1]],
        ...contacto(['dni' => '45678912', 'name' => 'Rosa', 'last_name' => 'Quispe']),
    ])->assertCreated();

    expect(Sale::latest('id')->first()->customer->email)->toBe('guest@minimarket.local')
        ->and($customer->fresh()->trashed())->toBeTrue();
});
