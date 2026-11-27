<?php

use App\Http\Controllers\CustomerController;
use App\Http\Controllers\ProductsController;
use App\Models\Customer;
use App\Models\User;
use Database\Seeders\SystemSeeder;
use Inertia\Testing\AssertableInertia as Assert;

/*
 * Fase 2.4: los listados y selectores cuestan lo mismo con 10 registros que con 100 000.
 * Antes promociones y proveedores recibían el catálogo completo, y clientes y personal se enviaban
 * enteros (los clientes del storefront incluidos).
 */

beforeEach(function () {
    $this->seed(SystemSeeder::class);
    $this->branch = makeBranch('Tienda');
    $this->admin = staffUser('administrator', ['branch_id' => $this->branch->id]);
});

test('promociones y proveedores ya no reciben el catálogo en las props', function (string $route) {
    makeProduct($this->branch);

    $this->actingAs(staffUser('root'))->get(route($route))
        ->assertInertia(fn (Assert $page) => $page->missing('products'));
})->with(['promotions.index', 'providers.index']);

test('el buscador de productos: tope, búsqueda, ids elegidos y solo la sucursal del usuario', function () {
    $azucar = makeProduct($this->branch, ['name' => 'Azúcar Rubia']);
    makeProduct(makeBranch('Otra'), ['name' => 'Azúcar de otra sucursal']);
    foreach (range(1, ProductsController::LOOKUP_RESULTS + 3) as $n) {
        makeProduct($this->branch, ['name' => "Fideo {$n}"]);
    }

    $lookup = fn (array $query) => $this->actingAs($this->admin)->getJson(route('products.lookup', $query))->assertOk()->json('data');

    expect($lookup([]))->toHaveCount(ProductsController::LOOKUP_RESULTS)
        ->and(collect($lookup(['search' => 'azucar']))->pluck('name')->all())->toBe(['Azúcar Rubia'])
        ->and(collect($lookup(['ids' => [$azucar->id]]))->pluck('id')->all())->toBe([$azucar->id])
        ->and($lookup(['ids' => [$azucar->id]])[0])->toHaveKeys(['code', 'description', 'unit_price', 'promotion_discount']);

    $this->actingAs(staffUser('cliente'))->getJson(route('products.lookup'))->assertForbidden();
});

test('clientes: paginados, con búsqueda por nombre sin tildes o por DNI exacto, y totales del servidor', function () {
    foreach (range(1, CustomerController::PER_PAGE + 10) as $n) {
        Customer::create(['dni' => str_pad((string) (10000000 + $n), 8, '0'), 'name' => "Cliente {$n}", 'last_name' => 'Prueba',
            'birthday' => '1990-01-01', 'email' => "c{$n}@example.com", 'phone' => '999999999', 'address' => 'Lima', 'state' => 'active']);
    }
    Customer::create(['dni' => '45678912', 'name' => 'Rosa', 'last_name' => 'Ñahui Pérez', 'birthday' => '1990-01-01',
        'email' => 'rosa@example.com', 'phone' => '999999999', 'address' => 'Lima', 'state' => 'inactive']);
    $total = Customer::count();

    $root = staffUser('root');
    $this->actingAs($root)->get(route('customers.index'))
        ->assertInertia(fn (Assert $page) => $page->has('customers.data', CustomerController::PER_PAGE)
            ->whereNot('customers.next_page_url', null)
            ->where('stats.total', $total)
            ->where('stats.active', $total - 1));

    foreach (['perez', '45678912'] as $search) {
        $this->actingAs($root)->get(route('customers.index', ['search' => $search]))
            ->assertInertia(fn (Assert $page) => $page->has('customers.data', 1)->where('customers.data.0.name', 'Rosa'));
    }
});

test('los listados del personal no incluyen a los clientes del storefront', function () {
    staffUser('cliente', ['name' => 'Comprador Online']);
    $root = staffUser('root');

    $this->actingAs($root)->get(route('users.index'))
        ->assertInertia(fn (Assert $page) => $page->where('users', fn ($users) => collect($users)->pluck('name')->doesntContain('Comprador Online')
            && collect($users)->every(fn ($u) => ! array_key_exists('password', (array) $u) && ! array_key_exists('two_factor_secret', (array) $u))));

    $this->actingAs($root)->get(route('branches.index'))
        ->assertInertia(fn (Assert $page) => $page->where('users', fn ($users) => collect($users)->pluck('name')->doesntContain('Comprador Online')));

    expect(User::query()->staff()->pluck('name'))->not->toContain('Comprador Online');
});
