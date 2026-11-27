<?php

use App\Http\Controllers\Platform\AuthController;
use App\Http\Controllers\Platform\TenantController;
use Illuminate\Support\Facades\Route;

/*
 * Panel de la plataforma Hyper (Fase 3.1): solo en admin.{base_domain}, con el guard "platform".
 * ResolveTenantFromHost impide que estas rutas respondan en el dominio de una tienda, y que las rutas
 * de una tienda respondan aquí.
 */
Route::domain(config('tenancy.platform_host'))->name('platform.')->group(function (): void {
    Route::middleware('guest:platform')->group(function (): void {
        Route::get('login', [AuthController::class, 'create'])->name('login');
        Route::post('login', [AuthController::class, 'store'])->middleware('throttle:5,1')->name('login.store');
    });

    Route::middleware('auth:platform')->group(function (): void {
        Route::post('logout', [AuthController::class, 'destroy'])->name('logout');
        Route::get('/', [TenantController::class, 'index'])->name('dashboard');
        Route::post('tenants', [TenantController::class, 'store'])->name('tenants.store');
        Route::get('tenants/{tenant}', [TenantController::class, 'show'])->name('tenants.show');
        Route::post('tenants/{tenant}/status', [TenantController::class, 'updateStatus'])->name('tenants.status');
        Route::post('tenants/{tenant}/domains', [TenantController::class, 'addDomain'])->name('tenants.domains.store');
        Route::put('tenants/{tenant}/plan', [TenantController::class, 'changePlan'])->name('tenants.plan');
        Route::post('tenants/{tenant}/payments', [TenantController::class, 'recordPayment'])->name('tenants.payments.store');
    });
});
