<?php

use App\Http\Controllers\BranchController;
use App\Http\Controllers\BuyController;
use App\Http\Controllers\BuyDetailController;
use App\Http\Controllers\CategoryController;
use App\Http\Controllers\CustomerController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\ProductsController;
use App\Http\Controllers\PromotionController;
use App\Http\Controllers\ProviderController;
use App\Http\Controllers\SaleController;
use App\Http\Controllers\UserController;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;
use Laravel\Fortify\Features;

Route::get('/', function () {
    return Inertia::render('Welcome', [
        'canRegister' => Features::enabled(Features::registration()),
        // Clave pública del CAPTCHA del checkout; null = desactivado.
        'turnstileSiteKey' => config('services.turnstile.site_key'),
    ]);
})->name('home');

Route::middleware(['auth', 'verified'])->group(function (): void {
    Route::get('dashboard', [DashboardController::class, 'index'])->name('dashboard');

    // ==================== CLIENTE ONLY ====================
    // Customer-specific routes - view own orders, invoices, purchase history
    // No requieren permisos especiales, solo autenticación (ya filtran por usuario actual)
    Route::get('my-orders', [SaleController::class, 'myOrders'])->name('sales.my-orders');
    Route::get('my-invoices', [SaleController::class, 'myInvoices'])->name('sales.my-invoices');
    Route::get('my-deliveries', [SaleController::class, 'myDeliveries'])->name('sales.my-deliveries');

    // ==================== PANEL DEL PERSONAL ====================
    // Solo usuarios globales o con sucursal asignada (S-H6). Además de estos permisos de Spatie,
    // cada acción sobre un registro pasa por su Policy, que compara la sucursal (S-H7).
    Route::middleware('branch.assigned')->group(function (): void {

        Route::middleware(['permission:view products'])->group(function (): void {
            Route::resource('products', ProductsController::class)->only(['index', 'show']);
        });

        // ==================== SALES & VENTAS (Cajero, Asistente, Admin, etc.) ====================
        Route::middleware(['permission:view sales'])->group(function (): void {
            Route::get('sales/{sale}/payment-capture', [SaleController::class, 'paymentCapture'])->name('sales.payment-capture');
            Route::resource('sales', SaleController::class)->only(['index', 'show']);
        });

        Route::middleware(['permission:create sales'])->group(function (): void {
            Route::resource('sales', SaleController::class)->only(['create', 'store']);
        });

        Route::middleware(['permission:confirm sales'])->group(function (): void {
            Route::get('sales/{sale}/print', [SaleController::class, 'print'])->name('sales.print');
            Route::post('sales/{sale}/confirm', [SaleController::class, 'confirm'])->name('sales.confirm');
            // Aprobar/rechazar ventas online
            Route::post('sales/{sale}/approve', [SaleController::class, 'approve'])->name('sales.approve');
            Route::post('sales/{sale}/reject', [SaleController::class, 'reject'])->name('sales.reject');
            // Gestionar envíos
            Route::post('sales/{sale}/ship', [SaleController::class, 'ship'])->name('sales.ship');
            Route::post('sales/{sale}/in-transit', [SaleController::class, 'inTransit'])->name('sales.in-transit');
            Route::post('sales/{sale}/deliver', [SaleController::class, 'deliver'])->name('sales.deliver');
        });

        Route::middleware(['permission:edit sales'])->group(function (): void {
            Route::resource('sales', SaleController::class)->only(['edit', 'update']);
        });

        Route::middleware(['permission:delete sales'])->group(function (): void {
            Route::resource('sales', SaleController::class)->only(['destroy']);
        });

        // ==================== COMPRAS / BUYS (Asistente, Cajero, Admin) ====================
        Route::middleware(['permission:view buys'])->group(function (): void {
            Route::resource('buys', BuyController::class)->only(['index']);
            Route::resource('buy_details', BuyDetailController::class)->only(['index']);
        });

        Route::middleware(['permission:create buys'])->group(function (): void {
            Route::resource('buys', BuyController::class)->only(['create', 'store']);
            Route::post('buys/order', [BuyController::class, 'order'])->name('buys.order');
        });

        Route::middleware(['permission:edit buys'])->group(function (): void {
            Route::resource('buys', BuyController::class)->only(['edit', 'update']);
        });

        Route::middleware(['permission:delete buys'])->group(function (): void {
            Route::resource('buys', BuyController::class)->only(['destroy']);
        });

        // ==================== INVENTARIO / PRODUCTS MANAGEMENT ====================
        Route::middleware(['permission:create products'])->group(function (): void {
            Route::resource('products', ProductsController::class)->only(['create', 'store']);
        });

        Route::middleware(['permission:edit products'])->group(function (): void {
            Route::resource('products', ProductsController::class)->only(['edit', 'update']);
        });

        Route::middleware(['permission:delete products'])->group(function (): void {
            Route::resource('products', ProductsController::class)->only(['destroy']);
        });

        // ==================== CATEGORÍAS (Admin, Logistic, etc.) ====================
        Route::middleware(['permission:view categories'])->group(function (): void {
            Route::resource('categories', CategoryController::class)->only(['index', 'show']);
        });

        Route::middleware(['permission:create categories'])->group(function (): void {
            Route::resource('categories', CategoryController::class)->only(['create', 'store']);
        });

        Route::middleware(['permission:edit categories'])->group(function (): void {
            Route::resource('categories', CategoryController::class)->only(['edit', 'update']);
        });

        Route::middleware(['permission:delete categories'])->group(function (): void {
            Route::resource('categories', CategoryController::class)->only(['destroy']);
        });

        // ==================== PROMOCIONES (Cajero, Asistente, Admin) ====================
        Route::middleware(['permission:view promotions'])->group(function (): void {
            Route::resource('promotions', PromotionController::class)->only(['index', 'show']);
        });

        Route::middleware(['permission:create promotions'])->group(function (): void {
            Route::resource('promotions', PromotionController::class)->only(['create', 'store']);
        });

        Route::middleware(['permission:edit promotions'])->group(function (): void {
            Route::resource('promotions', PromotionController::class)->only(['edit', 'update']);
        });

        Route::middleware(['permission:delete promotions'])->group(function (): void {
            Route::resource('promotions', PromotionController::class)->only(['destroy']);
        });

        // ==================== PROVEEDORES (Asistente, Cajero, Logistic, Admin) ====================
        Route::middleware(['permission:view providers'])->group(function (): void {
            Route::resource('providers', ProviderController::class)->only(['index', 'show']);
        });

        Route::middleware(['permission:create providers'])->group(function (): void {
            Route::resource('providers', ProviderController::class)->only(['create', 'store']);
        });

        Route::middleware(['permission:edit providers'])->group(function (): void {
            Route::resource('providers', ProviderController::class)->only(['edit', 'update']);
        });

        Route::middleware(['permission:delete providers'])->group(function (): void {
            Route::resource('providers', ProviderController::class)->only(['destroy']);
        });

        // ==================== CLIENTES (Cajero, Admin) ====================
        Route::middleware(['permission:view customers'])->group(function (): void {
            Route::resource('customers', CustomerController::class)->only(['index', 'show']);
            Route::get('customers-api/search', [CustomerController::class, 'search'])->name('customers.search');
        });

        Route::middleware(['permission:create customers'])->group(function (): void {
            Route::resource('customers', CustomerController::class)->only(['create', 'store']);
        });

        Route::middleware(['permission:edit customers'])->group(function (): void {
            Route::resource('customers', CustomerController::class)->only(['edit', 'update']);
        });

        Route::middleware(['permission:delete customers'])->group(function (): void {
            Route::resource('customers', CustomerController::class)->only(['destroy']);
        });

        // ==================== SUCURSALES (Global roles only) ====================
        Route::middleware(['permission:view branches'])->group(function (): void {
            Route::resource('branches', BranchController::class)->only(['index']);
        });

        Route::middleware(['permission:create branches'])->group(function (): void {
            Route::resource('branches', BranchController::class)->only(['create', 'store']);
        });

        Route::middleware(['permission:edit branches'])->group(function (): void {
            Route::resource('branches', BranchController::class)->only(['edit', 'update']);
        });

        Route::middleware(['permission:delete branches'])->group(function (): void {
            Route::resource('branches', BranchController::class)->only(['destroy']);
        });

        // ==================== USUARIOS/PERSONAL (Admin roles only) ====================
        Route::middleware(['permission:view users'])->group(function (): void {
            Route::resource('users', UserController::class)->only(['index', 'show']);
        });

        Route::middleware(['permission:create users'])->group(function (): void {
            Route::resource('users', UserController::class)->only(['create', 'store']);
        });

        Route::middleware(['permission:edit users'])->group(function (): void {
            Route::resource('users', UserController::class)->only(['edit', 'update']);
        });

        Route::middleware(['permission:delete users'])->group(function (): void {
            Route::resource('users', UserController::class)->only(['destroy']);
        });

        // ==================== REPORTES Y ANALYTICS (Admin, Management) ====================
        Route::middleware(['permission:view reports'])->group(function (): void {
            Route::get('reports/sales', [DashboardController::class, 'salesReport'])->name('reports.sales');
            Route::get('reports/products', [DashboardController::class, 'productsReport'])->name('reports.products');
            Route::get('reports/providers', [DashboardController::class, 'providersReport'])->name('reports.providers');
            Route::get('reports/staff', [DashboardController::class, 'staffReport'])->name('reports.staff');
        });

        Route::middleware(['permission:view analytics'])->group(function (): void {
            Route::get('analytics/top-products', [DashboardController::class, 'topProducts'])->name('analytics.top-products');
            Route::get('analytics/top-combos', [DashboardController::class, 'topCombos'])->name('analytics.top-combos');
            Route::get('analytics/staff-performance', [DashboardController::class, 'staffPerformance'])->name('analytics.staff-performance');
        });

    }); // branch.assigned
});

require __DIR__.'/settings.php';
