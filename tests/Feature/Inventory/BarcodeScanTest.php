<?php

use App\Models\InventoryStock;
use App\Models\Products;
use App\Tenancy\TenantContext;
use Database\Seeders\SystemSeeder;

/*
 * Fase 4 (docs/04): escanear en caja. Un producto tiene su código principal y códigos adicionales
 * (unidad, pack, proveedor), únicos por minimarket y con dígito verificador válido.
 */

beforeEach(function () {
    $this->seed(SystemSeeder::class);
    $this->branch = makeBranch('Tienda');
    $this->leche = makeProduct($this->branch, ['code' => 'LECHE-1L', 'name' => 'Leche 1L', 'stock' => 30]);
    $this->leche->syncBarcodes([
        ['barcode' => '4006381333931', 'units_per_pack' => 1],
        ['barcode' => '73513537', 'units_per_pack' => 6],
    ]);
    $this->cajero = staffUser('cashier', ['branch_id' => $this->branch->id]);
});

function escanear(object $test, string $code)
{
    return $test->actingAs($test->cajero)->getJson(route('sales.scan', ['code' => $code]));
}

test('el lector encuentra el producto por su EAN, por el del pack (con sus unidades) o por su código', function () {
    escanear($this, '4006381333931')->assertOk()->assertJsonPath('product.id', $this->leche->id)->assertJsonPath('units_per_pack', 1)
        ->assertJsonPath('product.stock', 30);
    escanear($this, '73513537')->assertOk()->assertJsonPath('units_per_pack', 6);
    escanear($this, 'LECHE-1L')->assertOk()->assertJsonPath('product.name', 'Leche 1L');
    escanear($this, '036000291452')->assertNotFound()->assertJsonPath('message', fn ($m) => str_contains($m, '036000291452'));
});

test('un producto que la sucursal del cajero no maneja no se encuentra en su caja', function () {
    $otra = makeProduct(makeBranch('Otra'), ['code' => 'SOLO-OTRA']);

    escanear($this, 'SOLO-OTRA')->assertNotFound();
    expect($otra->exists)->toBeTrue();
});

test('el código de otro minimarket no encuentra nada en este', function () {
    $tenantB = $this->createTenant('otra');
    app(TenantContext::class)->run($tenantB, function () {
        $this->seed(SystemSeeder::class);
        makeProduct(makeBranch('B'), ['code' => 'SOLO-B'])->syncBarcodes([['barcode' => '036000291452', 'units_per_pack' => 1]]);
    });

    escanear($this, '036000291452')->assertNotFound();
    escanear($this, 'SOLO-B')->assertNotFound();
});

test('al registrar códigos se valida el dígito verificador y que no sean de otro producto; el escaneo ve el cambio', function () {
    $root = staffUser('root');
    escanear($this, '036000291452')->assertNotFound(); // queda en caché como "no existe"

    $ficha = fn (array $barcodes) => [
        'id_categories' => $this->leche->id_categories, 'code' => 'LECHE-1L', 'name' => 'Leche 1L', 'description' => 'Prueba',
        'unit_price' => 10, 'higher_price' => 9, 'stock' => 30, 'expiration_date' => now()->addYear()->toDateString(),
        'promotion_discount' => 0, 'state' => 'active', 'barcodes' => $barcodes, 'branch_id' => $this->branch->id,
    ];

    $this->actingAs($root)->put(route('products.update', $this->leche), $ficha([['barcode' => '4006381333932', 'units_per_pack' => 1]]))
        ->assertSessionHasErrors('barcodes.0.barcode');
    $otro = makeProduct($this->branch, ['code' => 'OTRO']);
    $this->actingAs($root)->put(route('products.update', $otro), [...$ficha([['barcode' => '73513537', 'units_per_pack' => 1]]), 'code' => 'OTRO', 'name' => 'Otro'])
        ->assertSessionHasErrors('barcodes.0.barcode');

    $this->actingAs($root)->put(route('products.update', $this->leche), $ficha([['barcode' => '036000291452', 'units_per_pack' => 12]]))
        ->assertSessionHasNoErrors();

    escanear($this, '036000291452')->assertOk()->assertJsonPath('units_per_pack', 12);
    escanear($this, '73513537')->assertNotFound(); // se quitó
});

test('los códigos son parte del catálogo: el personal de una sucursal no los cambia en un producto compartido', function () {
    $otra = makeBranch('Otra');
    InventoryStock::create(['branch_id' => $otra->id, 'product_id' => $this->leche->id]);
    $admin = staffUser('administrator', ['branch_id' => $this->branch->id]);

    $this->actingAs($admin)->put(route('products.update', $this->leche), [
        'id_categories' => $this->leche->id_categories, 'code' => 'LECHE-1L', 'name' => 'Leche 1L', 'description' => 'Prueba',
        'unit_price' => 10, 'higher_price' => 9, 'stock' => 30, 'expiration_date' => substr((string) $this->leche->expiration_date, 0, 10),
        'promotion_discount' => 0, 'state' => 'active', 'barcodes' => [['barcode' => '036000291452', 'units_per_pack' => 1]],
    ])->assertForbidden();

    expect(Products::find($this->leche->id)->barcodes()->count())->toBe(2);
});
