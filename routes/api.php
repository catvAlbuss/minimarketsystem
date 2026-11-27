<?php

use App\Http\Controllers\StorefrontController;
use Illuminate\Support\Facades\Route;

Route::prefix('storefront')
    ->middleware('throttle:api')
    ->name('storefront.')
    ->group(function () {
        Route::get('/branches', [StorefrontController::class, 'branches'])->name('branches');
        Route::get('/categories', [StorefrontController::class, 'categories'])->name('categories');
        Route::get('/products', [StorefrontController::class, 'products'])->name('products');
        Route::get('/promotions', [StorefrontController::class, 'promotions'])->name('promotions');
        Route::get('/customer-by-dni', [StorefrontController::class, 'getCustomerByDni'])->name('customer-by-dni');
        Route::post('/checkout', [StorefrontController::class, 'checkout'])->name('checkout');
    });
