<?php

use App\Inventory\StockLedger;
use App\Models\Branch;
use App\Models\Category;
use App\Models\Customer;
use App\Models\DocumentLookupSetting;
use App\Models\InventoryStock;
use App\Models\Products;
use App\Models\Sale;
use App\Models\SaleDetail;
use App\Models\StockMovement;
use App\Models\User;
use Database\Seeders\SystemUserSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/*
|--------------------------------------------------------------------------
| Test Case
|--------------------------------------------------------------------------
|
| The closure you provide to your test functions is always bound to a specific PHPUnit test
| case class. By default, that class is "PHPUnit\Framework\TestCase". Of course, you may
| need to change it using the "pest()" function to bind a different classes or traits.
|
*/

pest()->extend(TestCase::class)
    ->use(RefreshDatabase::class)
    ->in('Feature');

/*
|--------------------------------------------------------------------------
| Expectations
|--------------------------------------------------------------------------
|
| When you're writing tests, you often need to check that values meet certain conditions. The
| "expect()" function gives you access to a set of "expectations" methods that you can use
| to assert different things. Of course, you may extend the Expectation API at any time.
|
*/

expect()->extend('toBeOne', function () {
    return $this->toBe(1);
});

/*
|--------------------------------------------------------------------------
| Functions
|--------------------------------------------------------------------------
|
| While Pest is very powerful out-of-the-box, you may have some testing code specific to your
| project that you don't want to repeat in every file. Here you can also expose helpers as
| global functions to help you to reduce the number of lines of code in your test files.
|
*/

function something()
{
    // ..
}

/*
|--------------------------------------------------------------------------
| Helpers de dominio (minimarket)
|--------------------------------------------------------------------------
*/

/** Usuario del personal con su rol de Spatie (la columna `role` es solo informativa). */
function staffUser(string $role, array $attributes = []): User
{
    $user = User::factory()->create(['role' => $role, ...$attributes]);
    $user->assignRole($role);

    return $user;
}

function makeBranch(string $name = 'Sucursal'): Branch
{
    return Branch::create([
        'id_users' => User::where('email', SystemUserSeeder::EMAIL)->value('id'),
        'name' => $name.' '.uniqid(),
        'address' => 'Av. Prueba 123',
        'opening_time' => '08:00:00',
        'closing_time' => '22:00:00',
        'state' => 'active',
    ]);
}

/** Producto del catálogo que maneja la sucursal, con su stock ahí (ADR-010). */
function makeProduct(Branch $branch, array $attributes = []): Products
{
    $category = Category::create([
        'name' => 'Categoría '.uniqid(),
        'description' => 'Prueba',
    ]);

    $stock = (int) ($attributes['stock'] ?? 50);
    unset($attributes['stock']);
    $product = Products::create([
        'id_categories' => $category->id,
        'code' => 'P-'.uniqid(),
        'name' => 'Producto '.uniqid(),
        'description' => 'Prueba',
        'unit_price' => 10,
        'higher_price' => 9,
        'expiration_date' => now()->addYear()->toDateString(),
        'promotion_discount' => 0,
        'state' => 'active',
        ...$attributes,
    ]);

    // La sucursal maneja el producto; el stock entra por el kardex, como en la aplicación.
    InventoryStock::query()->create(['branch_id' => $branch->id, 'product_id' => $product->id]);
    if ($stock > 0) {
        app(StockLedger::class)->move($product->id, $branch->id, $stock, StockMovement::INITIAL);
    }

    return $product;
}

/** Fija el stock de un producto en una sucursal con un ajuste en el kardex (el invariante se mantiene). */
function setStock(Products $product, Branch $branch, int $quantity): void
{
    $delta = $quantity - $product->stockIn($branch->id);
    if ($delta !== 0) {
        app(StockLedger::class)->move($product->id, $branch->id, $delta, StockMovement::ADJUSTMENT, null, 'Ajuste de prueba');
    }
}

/** Stock de un producto: en una sucursal, o la suma de todas. */
function stockOf(Products $product, ?Branch $branch = null): int
{
    return $branch !== null
        ? $product->stockIn($branch->id)
        : (int) InventoryStock::query()->where('product_id', $product->id)->sum('quantity');
}

function salePayload(Customer $customer, User $seller, array $attributes = []): array
{
    return [
        'id_customers' => $customer->id,
        'id_users' => $seller->id,
        'voucher_number' => 'T-'.uniqid(),
        'igv' => 0.18,
        'total' => 10,
        'payment_method' => 'cash',
        'voucher' => 'ticket',
        ...$attributes,
    ];
}

/** Venta de una sucursal con un producto de esa sucursal. */
function makeSale(Branch $branch, array $attributes = []): Sale
{
    $product = makeProduct($branch);
    $sale = Sale::create(salePayload(
        Customer::firstOrFail(),
        User::where('email', SystemUserSeeder::EMAIL)->sole(),
        ['branch_id' => $branch->id, ...$attributes],
    ));
    SaleDetail::create([
        'id_sales' => $sale->id,
        'id_products' => $product->id,
        'quantity' => 1,
        'discount' => 0,
        'sub_total' => 10,
    ]);

    return $sale;
}

/**
 * Datos de contacto del checkout (obligatorios, como en las grandes cadenas): sin DNI el pedido va al
 * cliente invitado y el contacto queda en el pedido.
 *
 * @return array{customer: array<string, string>}
 */
function contacto(array $customer = []): array
{
    return ['customer' => ['name' => 'Carmen', 'last_name' => 'Rojas', 'phone' => '987654321', ...$customer]];
}

/** Conecta la cuenta de consultas de DNI del minimarket actual (json.pe por defecto). */
function conectarConsultas(string $provider = 'jsonpe', string $token = 'tkn-prueba-0123456789abcdef'): DocumentLookupSetting
{
    return DocumentLookupSetting::query()->create(['provider' => $provider, 'token' => $token, 'enabled' => true]);
}
