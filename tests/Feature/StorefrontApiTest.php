<?php

use App\Models\Branch;
use App\Models\Promotion;
use App\Models\Sale;
use App\Models\SaleDetail;
use Database\Seeders\SystemSeeder;
use Illuminate\Support\Facades\Schema;

beforeEach(function () {
    $this->seed(SystemSeeder::class);
    $this->branch = Branch::query()->where('name', 'Sucursal General')->firstOrFail();
});

it('tiene el catálogo compartido y el stock por sucursal (ADR-010)', function () {
    expect(Schema::hasTable('inventory_stocks'))->toBeTrue()
        ->and(Schema::hasColumn('categories', 'id_branches'))->toBeFalse()
        ->and(Schema::hasColumn('products', 'stock'))->toBeFalse()
        ->and(Schema::hasColumn('promotions', 'branch_id'))->toBeTrue()
        ->and(Schema::hasColumn('products', 'image'))->toBeTrue()
        ->and(Schema::hasColumn('promotions', 'image'))->toBeTrue();
});

it('filters products by branch and only offers', function () {
    $otherBranch = makeBranch('Sucursal Secundaria');
    makeProduct($this->branch, ['name' => 'Yogurt', 'unit_price' => 5, 'promotion_discount' => 20, 'stock' => 10]);
    makeProduct($this->branch, ['name' => 'Leche', 'unit_price' => 6, 'promotion_discount' => 0, 'stock' => 10]);
    makeProduct($otherBranch, ['name' => 'Gaseosa', 'unit_price' => 4, 'promotion_discount' => 30, 'stock' => 10]);

    $this->getJson('/api/storefront/products?branch_id='.$this->branch->id.'&only_offers=1')
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.name', 'Yogurt');
});

it('groups promotions by name for storefront response', function () {
    $p1 = makeProduct($this->branch, ['name' => 'Papas', 'stock' => 8]);
    $p2 = makeProduct($this->branch, ['name' => 'Galletas', 'stock' => 9]);

    foreach ([$p1, $p2] as $product) {
        Promotion::create(['branch_id' => $this->branch->id, 'id_products' => $product->id, 'name_promotion' => 'Combo Snack',
            'image' => '/img/combo.jpg', 'price' => 4.5, 'state' => 'active']);
    }

    $this->getJson('/api/storefront/promotions')
        ->assertOk()
        ->assertJsonPath('data.0.name_promotion', 'Combo Snack')
        ->assertJsonPath('data.0.items_count', 2);
});

it('creates sale and sale details on checkout and discounts stock', function () {
    $product = makeProduct($this->branch, ['name' => 'Pan', 'unit_price' => 10, 'promotion_discount' => 10, 'stock' => 5]);

    $this->postJson('/api/storefront/checkout', [...contacto(),
        'branch_id' => $this->branch->id,
        'items' => [['product_id' => $product->id, 'quantity' => 2]],
        'payment_method' => 'cash',
        'voucher' => 'ticket',
    ])->assertCreated();

    expect(Sale::query()->count())->toBe(1)
        ->and(SaleDetail::query()->count())->toBe(1)
        ->and(stockOf($product, $this->branch))->toBe(3);
});

it('returns conflict when checkout has insufficient stock', function () {
    $product = makeProduct($this->branch, ['name' => 'Detergente', 'stock' => 1]);

    $this->postJson('/api/storefront/checkout', [...contacto(),
        'branch_id' => $this->branch->id,
        'items' => [['product_id' => $product->id, 'quantity' => 2]],
    ])->assertStatus(409);
});
