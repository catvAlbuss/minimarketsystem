<?php

use App\Http\Controllers\AlcoholSettingsController;
use App\Http\Controllers\BrandingController;
use App\Http\Controllers\DocumentLookupSettingsController;
use App\Http\Controllers\PaymentSettingsController;
use App\Http\Controllers\Settings\PasswordController;
use App\Http\Controllers\Settings\ProfileController;
use App\Http\Controllers\Settings\TwoFactorAuthenticationController;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

Route::middleware(['auth'])->group(function () {
    Route::redirect('settings', '/settings/profile');

    Route::get('settings/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('settings/profile', [ProfileController::class, 'update'])->name('profile.update');
});

Route::middleware(['auth', 'verified'])->group(function () {
    Route::delete('settings/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');

    Route::get('settings/password', [PasswordController::class, 'edit'])->name('user-password.edit');

    Route::put('settings/password', [PasswordController::class, 'update'])
        ->middleware('throttle:6,1')
        ->name('user-password.update');

    Route::get('settings/appearance', function () {
        return Inertia::render('settings/Appearance');
    })->name('appearance.edit');

    Route::get('settings/two-factor', [TwoFactorAuthenticationController::class, 'show'])
        ->name('two-factor.show');

    // Marca de la tienda (logo, color, portada): administración general del minimarket.
    Route::get('settings/branding', [BrandingController::class, 'edit'])->name('branding.edit');
    Route::post('settings/branding', [BrandingController::class, 'update'])->name('branding.update');

    // Venta de alcohol: horario del distrito y ley seca (docs/04 §12).
    Route::get('settings/alcohol', [AlcoholSettingsController::class, 'edit'])->name('alcohol.edit');
    Route::put('settings/alcohol', [AlcoholSettingsController::class, 'update'])->name('alcohol.update');

    // Pagos en línea con las llaves de Culqi del minimarket (docs/14).
    Route::get('settings/payments', [PaymentSettingsController::class, 'edit'])->name('payments.edit');
    Route::put('settings/payments', [PaymentSettingsController::class, 'update'])->name('payments.update');

    // Consultas de DNI con la cuenta del minimarket en json.pe o apisperu (docs/11 §3).
    Route::get('settings/document-lookup', [DocumentLookupSettingsController::class, 'edit'])->name('document-lookup.edit');
    Route::put('settings/document-lookup', [DocumentLookupSettingsController::class, 'update'])
        ->middleware('throttle:10,1')
        ->name('document-lookup.update');
});
