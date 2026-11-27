<?php

use App\Http\Controllers\Signup\RegisterTenantController;
use Illuminate\Support\Facades\Route;

/*
 * Registro self-service de minimarkets (Fase 3.2), solo en negocios.{base_domain}.
 * ResolveTenantFromHost impide que estas rutas respondan en una tienda y viceversa.
 */
Route::domain(config('tenancy.signup_host'))->name('signup.')->group(function (): void {
    Route::get('/', [RegisterTenantController::class, 'create'])->name('create');
    Route::get('slug-disponible', [RegisterTenantController::class, 'checkSlug'])->middleware('throttle:60,1')->name('slug');
    Route::post('/', [RegisterTenantController::class, 'store'])->middleware('throttle:signup')->name('store');
});
