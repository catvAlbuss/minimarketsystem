<?php

use App\Http\Controllers\StorefrontController;
use Illuminate\Support\Facades\Route;

Route::prefix('storefront')
    ->middleware('throttle:api')
    ->name('storefront.')
    ->group(function () {
        // Catálogo público: el navegador lo reutiliza 60 s y luego lo revalida con ETag (304 sin cuerpo).
        // Varía por host (cada minimarket es su propio origen), y no lleva datos de ningún usuario.
        Route::middleware('cache.headers:public;max_age=60;etag')->group(function (): void {
            Route::get('/branches', [StorefrontController::class, 'branches'])->name('branches');
            Route::get('/categories', [StorefrontController::class, 'categories'])->name('categories');
            Route::get('/products', [StorefrontController::class, 'products'])->name('products');
            Route::get('/promotions', [StorefrontController::class, 'promotions'])->name('promotions');
        });
        // RUC para la factura del carrito: solo el padrón público de SUNAT (sin datos personales ni costo).
        Route::get('/ruc/{ruc}', [StorefrontController::class, 'ruc'])
            ->where('ruc', '[0-9]{11}')
            ->middleware('throttle:storefront-ruc')
            ->name('ruc');
        Route::post('/checkout', [StorefrontController::class, 'checkout'])
            ->middleware('throttle:storefront-checkout')
            ->name('checkout');
    });
