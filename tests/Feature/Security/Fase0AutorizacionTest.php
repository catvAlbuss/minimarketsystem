<?php

use App\Models\Buy;
use App\Models\Category;
use App\Models\Customer;
use App\Models\Promotion;
use App\Models\Provider;
use App\Models\Sale;
use App\Models\User;
use Database\Seeders\SystemSeeder;
use Inertia\Testing\AssertableInertia as Assert;

/*
 * Regresiones del bloque 2 de la Fase 0: autorización por sucursal (docs/12-fase-0-seguridad.md).
 * Escenario: sucursal A y sucursal B; el personal de A nunca puede tocar registros de B.
 */

beforeEach(function () {
    $this->seed(SystemSeeder::class);
    $this->branchA = makeBranch('A');
    $this->branchB = makeBranch('B');
});

// ── Alcance que falla cerrado (S-H6) ─────────────────────────────────────────

test('S-H6: personal no global sin sucursal no entra al panel (antes veía todas las sucursales)', function () {
    $sinSucursal = staffUser('administrator', ['branch_id' => null]);

    $this->actingAs($sinSucursal)->get(route('products.index'))->assertForbidden();
    $this->actingAs($sinSucursal)->get(route('sales.history'))->assertForbidden();
    $this->actingAs($sinSucursal)->get(route('users.index'))->assertForbidden();
});

test('S-H6: la columna role no concede alcance global; solo los roles de Spatie', function () {
    $user = User::factory()->create(['role' => 'root', 'branch_id' => $this->branchA->id]);

    expect($user->isGlobalRole())->toBeFalse()
        ->and($user->canAccessBranch($this->branchB->id))->toBeFalse();
});

// ── Rol cliente (S-H1) ───────────────────────────────────────────────────────

test('S-H1: un cliente no puede vender desde el POS ni ver el catálogo del panel', function () {
    $cliente = staffUser('cliente');
    $product = makeProduct($this->branchA);

    $this->actingAs($cliente)->post(route('sales.store'), [
        'id_customers' => Customer::first()->id,
        'igv' => 0.18,
        'total' => 0,
        'payment_method' => 'cash',
        'voucher' => 'ticket',
        'items' => [['id' => $product->id, 'quantity' => 999, 'price_unit' => 0, 'total' => 0]],
    ])->assertForbidden();

    $this->actingAs($cliente)->get(route('products.index'))->assertForbidden();
    expect(stockOf($product))->toBe(50);
});

// ── Ventas (S-H7) ────────────────────────────────────────────────────────────

test('S-H7: el cajero de A no puede gestionar ni imprimir ventas de B', function (string $route) {
    $cajeroA = staffUser('cashier', ['branch_id' => $this->branchA->id]);
    $ventaB = makeSale($this->branchB, ['status' => 'pending_activation']);

    $this->actingAs($cajeroA)
        ->{$route === 'sales.print' ? 'get' : 'post'}(route($route, $ventaB))
        ->assertForbidden();

    expect($ventaB->fresh()->status)->toBe('pending_activation');
})->with(['sales.print', 'sales.confirm', 'sales.approve', 'sales.reject', 'sales.ship', 'sales.in-transit', 'sales.deliver']);

test('S-H7: el cajero de A sí gestiona las ventas de A', function () {
    $cajeroA = staffUser('cashier', ['branch_id' => $this->branchA->id]);
    $ventaA = makeSale($this->branchA, ['status' => 'pending_activation']);

    $this->actingAs($cajeroA)->post(route('sales.reject', $ventaA))->assertRedirect();

    expect($ventaA->fresh()->status)->toBe('rejected');
});

test('S-H7: el admin de A no puede editar ni borrar ventas de B', function () {
    $adminA = staffUser('administrator', ['branch_id' => $this->branchA->id]);
    $adminA->givePermissionTo('delete sales');
    $ventaB = makeSale($this->branchB, ['total' => 50]);

    $this->actingAs($adminA)->put(route('sales.update', $ventaB), ['total' => 0])->assertForbidden();
    $this->actingAs($adminA)->delete(route('sales.destroy', $ventaB))->assertForbidden();

    expect((float) $ventaB->fresh()->total)->toBe(50.0);
});

test('S-H7: un usuario global gestiona ventas de cualquier sucursal', function () {
    $root = staffUser('root');
    $ventaB = makeSale($this->branchB, ['status' => 'pending_activation']);

    $this->actingAs($root)->post(route('sales.reject', $ventaB))->assertRedirect();

    expect($ventaB->fresh()->status)->toBe('rejected');
});

test('S-H7: el listado de ventas del personal de A solo muestra ventas de A', function () {
    $cajeroA = staffUser('cashier', ['branch_id' => $this->branchA->id]);
    $ventaA = makeSale($this->branchA);
    makeSale($this->branchB);

    $this->actingAs($cajeroA)->get(route('sales.history'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->has('sales.data', 1)
            ->where('sales.data.0.id', $ventaA->id));
});

test('S-H7: el POS no vende productos de otra sucursal ni mezcla sucursales', function () {
    $cajeroA = staffUser('cashier', ['branch_id' => $this->branchA->id]);
    $productoA = makeProduct($this->branchA);
    $productoB = makeProduct($this->branchB);
    $venta = fn (array $productos) => [
        'id_customers' => Customer::first()->id,
        'igv' => 0.18,
        'total' => 10,
        'payment_method' => 'cash',
        'voucher' => 'ticket',
        'items' => array_map(fn ($p) => ['id' => $p->id, 'quantity' => 1, 'price_unit' => 10, 'total' => 10], $productos),
    ];

    // ADR-010: el catálogo es compartido; lo que no maneja la sucursal del cajero no se vende en ella,
    // y la sucursal de la venta es la del cajero aunque el request pida otra.
    $this->actingAs($cajeroA)->post(route('sales.store'), $venta([$productoB]))->assertSessionHasErrors('items');
    $this->actingAs($cajeroA)->post(route('sales.store'), $venta([$productoA, $productoB]))->assertSessionHasErrors('items');
    $this->actingAs($cajeroA)->post(route('sales.store'), [...$venta([$productoB]), 'branch_id' => $this->branchB->id])->assertSessionHasErrors('items');

    $this->actingAs($cajeroA)->postJson(route('sales.store'), $venta([$productoA]))->assertOk();
    expect(Sale::latest('id')->first()->branch_id)->toBe($this->branchA->id)
        ->and(stockOf($productoB))->toBe(50);
});

// ── Promociones (S-H11) ──────────────────────────────────────────────────────

test('S-H11: borrar "2x1" en A no borra el "2x1" de B, y el cajero de A no toca promociones de B', function () {
    $adminA = staffUser('administrator', ['branch_id' => $this->branchA->id]);
    $promoA = Promotion::create(['branch_id' => $this->branchA->id, 'id_products' => makeProduct($this->branchA)->id, 'name_promotion' => '2x1', 'price' => 5, 'state' => 'active']);
    $promoB = Promotion::create(['branch_id' => $this->branchB->id, 'id_products' => makeProduct($this->branchB)->id, 'name_promotion' => '2x1', 'price' => 5, 'state' => 'active']);

    $this->actingAs($adminA)->delete(route('promotions.destroy', $promoB))->assertForbidden();
    $this->actingAs($adminA)->delete(route('promotions.destroy', $promoA))->assertRedirect();

    expect(Promotion::find($promoA->id))->toBeNull()
        ->and(Promotion::find($promoB->id))->not->toBeNull();
});

test('S-H11: no se crea una promoción con productos de otra sucursal', function () {
    $cajeroA = staffUser('cashier', ['branch_id' => $this->branchA->id]);

    $this->actingAs($cajeroA)->post(route('promotions.store'), [
        'item' => [['id' => makeProduct($this->branchB)->id]],
        'name_promotion' => 'Robada',
        'price' => 1,
        'state' => 'active',
        'branch_id' => $this->branchB->id, // se ignora: la promoción es de la sucursal del usuario
    ])->assertSessionHasErrors('item');

    expect(Promotion::where('name_promotion', 'Robada')->exists())->toBeFalse();
});

// ── Productos (S-M2) ─────────────────────────────────────────────────────────

test('S-M2: el admin de A edita los productos que maneja su sucursal, no los que solo maneja B', function () {
    $adminA = staffUser('administrator', ['branch_id' => $this->branchA->id]);
    $productoA = makeProduct($this->branchA);
    $productoB = makeProduct($this->branchB);

    $datos = fn ($product, $categoryId) => [
        'id_categories' => $categoryId,
        'name' => 'Editado',
        'description' => 'x',
        'unit_price' => 1,
        'higher_price' => 1,
        'stock' => 1,
        'expiration_date' => now()->addYear()->toDateString(),
        'promotion_discount' => 0,
        'state' => 'active',
    ];

    // ADR-010: las categorías son del catálogo del minimarket, compartidas por todas las sucursales.
    $this->actingAs($adminA)
        ->put(route('products.update', $productoA), $datos($productoA, $productoB->id_categories))
        ->assertSessionHasNoErrors();
    $this->actingAs($adminA)
        ->put(route('products.update', $productoB), $datos($productoB, $productoB->id_categories))
        ->assertForbidden();

    expect($productoA->fresh()->id_categories)->toBe($productoB->id_categories)
        ->and($productoB->fresh()->name)->not->toBe('Editado')
        // El stock de la ficha es el de la sucursal del admin: B no cambia.
        ->and(stockOf($productoA, $this->branchA))->toBe(1)
        ->and(stockOf($productoB, $this->branchB))->toBe(50);
});

// ── Compras (S-M3, S-M4) ─────────────────────────────────────────────────────

test('S-M3/S-M4: compras por sucursal; quien registra es el usuario autenticado', function () {
    $adminA = staffUser('administrator', ['branch_id' => $this->branchA->id]);
    $otro = staffUser('cashier', ['branch_id' => $this->branchB->id]);
    $provider = Provider::create([
        'id_products' => makeProduct($this->branchA)->id, 'ruc' => '20123456789', 'company_name' => 'Distribuidora',
        'contact_person' => 'Ana', 'phone' => 999999999, 'email' => 'd@example.com', 'address' => 'Lima',
        'category' => 'wholesaler', 'description_products' => 'Abarrotes', 'status' => 'active',
    ]);
    $compraB = Buy::create(['branch_id' => $this->branchB->id, 'id_provider' => $provider->id, 'id_users' => $otro->id,
        'voucher_number' => 'B-1', 'total' => 100, 'payment_method' => 'cash', 'payment_status' => 'pending']);

    $this->actingAs($adminA)->put(route('buys.update', $compraB), [])->assertForbidden();
    $this->actingAs($adminA)->get(route('buys.index'))
        ->assertInertia(fn (Assert $page) => $page->has('buys.data', 0));

    $this->actingAs($adminA)->post(route('buys.store'), [
        'id_provider' => $provider->id,
        'id_users' => $otro->id, // se ignora
        'voucher_number' => 'A-1',
        'total' => 50,
        'payment_method' => 'cash',
        'payment_status' => 'pending',
    ])->assertRedirect();

    $compraA = Buy::where('voucher_number', 'A-1')->sole();
    expect($compraA->id_users)->toBe($adminA->id)
        ->and($compraA->branch_id)->toBe($this->branchA->id);
});

// ── Usuarios: escalada de privilegios (S-H9) ────────────────────────────────

test('S-H9: un admin general no puede crear root ni editar a root; el rol se sincroniza con Spatie', function () {
    $adminGeneral = staffUser('administrator_general');
    $root = staffUser('root');
    $datos = [
        'name' => 'Nuevo', 'lastname' => 'Usuario', 'dni' => 12345678, 'phone' => 987654321,
        'address' => 'Lima', 'email' => 'nuevo@example.com', 'password' => 'Clave-Segura-123',
        'password_confirmation' => 'Clave-Segura-123', 'children' => 0, 'affiliate' => 'AFP',
        'insured' => 'EsSalud', 'work_modality' => 'fullTime', 'entry_date' => now()->toDateString(),
        'retention' => 'no', 'entry_to_payroll' => 'no', 'state' => 'active', 'branch_id' => $this->branchA->id,
    ];

    $this->actingAs($adminGeneral)->post(route('users.store'), [...$datos, 'role' => 'root'])->assertSessionHasErrors('role');
    $this->actingAs($adminGeneral)->put(route('users.update', $root), [...$datos, 'email' => $root->email, 'role' => 'cashier'])->assertForbidden();

    $this->actingAs($adminGeneral)->post(route('users.store'), [...$datos, 'role' => 'cashier'])->assertRedirect();
    expect(User::where('email', 'nuevo@example.com')->sole()->getRoleNames()->all())->toBe(['cashier'])
        ->and($root->fresh()->hasRole('root'))->toBeTrue();
});

// ── Dashboard y reportes (S-H2, S-M9) ────────────────────────────────────────

test('S-H2: el cliente ve solo los pedidos de su ficha de cliente', function () {
    $cliente = staffUser('cliente');
    $suFicha = Customer::create(['user_id' => $cliente->id, 'dni' => '45678912', 'name' => 'Rosa', 'last_name' => 'Quispe',
        'birthday' => '1990-01-01', 'email' => 'rosa@example.com', 'phone' => '987654321', 'address' => 'Lima']);
    // Otro cliente cuya ficha tiene el mismo id que el usuario: antes se mostraban sus pedidos.
    $suPedido = makeSale($this->branchA, ['id_customers' => $suFicha->id]);
    makeSale($this->branchA);

    $this->actingAs($cliente)->get(route('dashboard'))
        ->assertInertia(fn (Assert $page) => $page
            ->component('CustomerDashboard')
            ->where('ordersCount', 1)
            ->where('myOrders.0.id', $suPedido->id));
});

test('S-M9: los rankings de analytics del admin de A no incluyen ventas de B', function () {
    $adminA = staffUser('administrator', ['branch_id' => $this->branchA->id]);
    makeSale($this->branchA);
    $ventaB = makeSale($this->branchB);
    $productoB = $ventaB->saleDetails()->first()->id_products;

    $ids = collect($this->actingAs($adminA)->getJson(route('analytics.top-products'))->json('data'))->pluck('id_products');

    expect($ids)->toHaveCount(1)->not->toContain($productoB);
});

// ── Integridad: borrar una categoría arrastraba productos y detalles de venta ──

test('una categoría con productos no se elimina (perdería historial de ventas)', function () {
    $root = staffUser('root');
    $venta = makeSale($this->branchA);
    $categoria = $venta->saleDetails()->first()->product->category;

    $this->actingAs($root)->delete(route('categories.destroy', $categoria))->assertSessionHasErrors('delete');

    expect($categoria->fresh())->not->toBeNull()
        ->and($venta->saleDetails()->count())->toBe(1);
});

test('una categoría vacía sí se elimina', function () {
    $adminA = staffUser('administrator', ['branch_id' => $this->branchA->id]);
    $adminA->givePermissionTo('delete categories');
    $categoria = Category::create(['name' => 'Vacía', 'description' => 'x']);

    // ADR-010: la categoría es de todas las sucursales; solo la administración general la borra.
    $this->actingAs($adminA)->delete(route('categories.destroy', $categoria))->assertForbidden();
    $this->actingAs(staffUser('root'))->delete(route('categories.destroy', $categoria))->assertRedirect(route('categories.index'));

    expect($categoria->fresh())->toBeNull();
});
