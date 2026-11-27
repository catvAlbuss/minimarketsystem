<?php

use Database\Seeders\SystemSeeder;
use Inertia\Testing\AssertableInertia as Assert;

/*
 * Los reportes existían en el servidor pero sus páginas Vue no: respondían 200 y fallaban en el
 * navegador. assertInertia()->component() verifica que la página exista (inertia.testing.ensure_pages_exist).
 */

beforeEach(function () {
    $this->seed(SystemSeeder::class);
    $this->branchA = makeBranch('A');
    $this->branchB = makeBranch('B');
});

test('cada reporte renderiza una página que existe', function (string $route, string $component) {
    $this->actingAs(staffUser('root'))->get(route($route))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component($component));
})->with([
    ['reports.sales', 'reports/SalesReport'],
    ['reports.products', 'reports/ProductsReport'],
    ['reports.providers', 'reports/ProvidersReport'],
    ['reports.staff', 'reports/StaffReport'],
]);

test('el reporte de ventas del admin de A solo suma ventas de A y excluye rechazadas', function () {
    $adminA = staffUser('administrator', ['branch_id' => $this->branchA->id]);
    makeSale($this->branchA, ['total' => 30]);
    makeSale($this->branchA, ['total' => 99, 'status' => 'rejected']);
    makeSale($this->branchB, ['total' => 500]);

    $this->actingAs($adminA)->get(route('reports.sales'))
        ->assertInertia(fn (Assert $page) => $page
            ->has('salesByDay', 1)
            ->where('salesByDay.0.count', 1)
            ->where('salesByDay.0.total', fn ($total) => (float) $total === 30.0));
});

test('el reporte de personal no expone datos personales ni de planilla', function () {
    $cajero = staffUser('cashier', ['branch_id' => $this->branchA->id]);
    makeSale($this->branchA, ['id_users' => $cajero->id]);

    $this->actingAs(staffUser('root'))->get(route('reports.staff'))
        ->assertInertia(fn (Assert $page) => $page
            ->has('staffPerformance', 1, fn (Assert $row) => $row
                ->where('name', $cajero->name)
                ->missing('email')
                ->missing('dni')
                ->missing('address')
                ->etc()));
});

test('un cajero no ve reportes', function () {
    $this->actingAs(staffUser('cashier', ['branch_id' => $this->branchA->id]))
        ->get(route('reports.sales'))
        ->assertForbidden();
});
