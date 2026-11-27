<?php

use App\Models\Branch;
use App\Models\Customer;
use Database\Seeders\SystemSeeder;
use Inertia\Testing\AssertableInertia as Assert;

/*
 * Regresiones del bloque 3 de la Fase 0: fuga de datos (docs/12-fase-0-seguridad.md).
 * Los datos personales y de planilla del personal no deben llegar al navegador de nadie.
 */

beforeEach(function () {
    $this->seed(SystemSeeder::class);
    $this->branch = Branch::where('name', 'Sucursal General')->sole();
    $this->cajero = staffUser('cashier', [
        'branch_id' => $this->branch->id,
        'dni' => 87654321,
        'address' => 'Calle Secreta 777',
        'affiliate' => 'ONP',
    ]);
});

test('S-H3/S-L2: el DNI y la dirección del cajero no aparecen en ninguna página de otros usuarios', function (string $role, string $url) {
    $sale = makeSale($this->branch, ['id_users' => $this->cajero->id]);
    $viewer = staffUser($role, ['branch_id' => $role === 'root' ? null : $this->branch->id]);

    if ($role === 'cliente') {
        $customer = Customer::create(['user_id' => $viewer->id, 'dni' => '11223344', 'name' => 'Ana', 'last_name' => 'Rojas',
            'birthday' => '1990-01-01', 'email' => 'ana@example.com', 'phone' => '999888777', 'address' => 'Lima']);
        $sale->update(['id_customers' => $customer->id, 'delivery_type' => 'delivery']);
    }

    $html = $this->actingAs($viewer)->get($url)->assertOk()->getContent();

    expect($html)->not->toContain('87654321')
        ->not->toContain('Calle Secreta 777');
})->with([
    'admin: historial de ventas' => ['administrator', '/sales/history'],
    'admin: compras' => ['administrator', '/buys'],
    'root: sucursales' => ['root', '/branches'],
    'root: dashboard' => ['root', '/dashboard'],
    'cliente: mis pedidos' => ['cliente', '/my-orders'],
    'cliente: mis envíos' => ['cliente', '/my-deliveries'],
    'cliente: dashboard' => ['cliente', '/dashboard'],
]);

test('S-L2: el usuario compartido en cada página es una lista blanca, sin datos de planilla', function () {
    $this->actingAs($this->cajero)->get(route('dashboard'))
        ->assertInertia(fn (Assert $page) => $page
            ->has('auth.user', fn (Assert $user) => $user
                ->where('id', $this->cajero->id)
                ->has('name')->has('lastname')->has('email')->has('email_verified_at')
                ->has('branch_id')->has('role')->has('avatar')
                ->has('permissions')->has('roles')
                // Nombre de su sede para la barra superior (dato del negocio, no personal).
                ->has('branch_name')
                // Nada más: ni dni, ni address, ni children, ni affiliate, ni insured, ni retention…
            ));
});

test('C4: el endpoint público que devolvía datos de clientes por DNI ya no existe', function () {
    Customer::create(['dni' => '44556677', 'name' => 'Luis', 'last_name' => 'Paz', 'birthday' => '1990-01-01',
        'email' => 'luis@example.com', 'phone' => '988777666', 'address' => 'Jr. Privado 123']);

    $this->getJson('/api/storefront/customer-by-dni?dni=44556677')->assertNotFound();
});
