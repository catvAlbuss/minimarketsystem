<?php

use App\Models\Products;
use App\Support\Pricing;

test('el precio final aplica la promoción y el IGV ya está incluido', function () {
    $product = new Products(['unit_price' => 12.50, 'promotion_discount' => 10]);

    expect(Pricing::finalUnitPrice($product))->toBe(11.25);
});

test('la promoción se acota entre 0 % y 100 %', function () {
    expect(Pricing::finalUnitPrice(new Products(['unit_price' => 10, 'promotion_discount' => 150])))->toBe(0.0)
        ->and(Pricing::finalUnitPrice(new Products(['unit_price' => 10, 'promotion_discount' => -5])))->toBe(10.0);
});

test('el IGV se desglosa del total, no se suma', function () {
    expect(Pricing::breakdown(118.0))->toBe(['base' => 100.0, 'igv' => 18.0])
        ->and(Pricing::breakdown(20.0))->toBe(['base' => 16.95, 'igv' => 3.05]);
});
