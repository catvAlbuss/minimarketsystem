<?php

use App\Http\Controllers\BranchController;
use App\Http\Controllers\BuyController;
use App\Http\Controllers\BuyDetailController;
use App\Http\Controllers\CashSessionController;
use App\Http\Controllers\CategoryController;
use App\Http\Controllers\CustomerController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\ExpenseController;
use App\Http\Controllers\GoodsReceiptController;
use App\Http\Controllers\ImpersonationController;
use App\Http\Controllers\InventoryController;
use App\Http\Controllers\InventoryCountController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\OrderTrackingController;
use App\Http\Controllers\ProductsController;
use App\Http\Controllers\PromotionController;
use App\Http\Controllers\ProviderController;
use App\Http\Controllers\SaleController;
use App\Http\Controllers\StockTransferController;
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

// Seguimiento del pedido online sin cuenta (enlace del correo o de la pantalla de gracias).
Route::get('pedido/{token}', [OrderTrackingController::class, 'show'])
    ->middleware('throttle:60,1')
    ->name('orders.track');

// "Entrar como" (soporte de la plataforma): token de un solo uso emitido por el panel.
Route::get('impersonate/{token}', [ImpersonationController::class, 'consume'])->middleware('throttle:10,1')->name('impersonation.consume');
Route::post('impersonate/stop', [ImpersonationController::class, 'stop'])->middleware('auth')->name('impersonation.stop');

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
        /*
         * Cada módulo es una página (index) con modales para crear y editar: solo se registran las
         * acciones que existen. Antes se registraban create/show/edit vacíos y, por el orden,
         * /products/create caía en show() y /users/create daba error 500 (S-M6).
         */

        // ── Ventas ──────────────────────────────────────────────────────────
        // ── Notificaciones de la barra superior ─────────────────────────────
        Route::get('notifications/{notification}', [NotificationController::class, 'open'])->name('notifications.open');
        Route::post('notifications/read-all', [NotificationController::class, 'readAll'])->name('notifications.read-all');

        // ── Caja: turnos con apertura y cierre (arqueo) ─────────────────────
        Route::middleware('permission:create sales')->group(function (): void {
            Route::get('cash', [CashSessionController::class, 'index'])->name('cash.index');
            Route::post('cash/open', [CashSessionController::class, 'open'])->name('cash.open');
            Route::post('cash/{session}/close', [CashSessionController::class, 'close'])->name('cash.close');
            Route::post('expenses', [ExpenseController::class, 'store'])->name('expenses.store');
        });
        // Ticket de la venta: imprimir en la ticketera o enviar por correo (opcional).
        Route::get('sales/{sale}/ticket', [SaleController::class, 'ticket'])->middleware('permission:view sales')->name('sales.ticket');
        Route::post('sales/{sale}/email-ticket', [SaleController::class, 'emailTicket'])
            ->middleware(['permission:create sales', 'throttle:20,1'])->name('sales.email-ticket');
        Route::get('sales/scan', [SaleController::class, 'scan'])->middleware('permission:create sales')->name('sales.scan');
        Route::get('sales/history', [SaleController::class, 'history'])->middleware('permission:view sales')->name('sales.history');
        Route::get('sales/{sale}/payment-capture', [SaleController::class, 'paymentCapture'])->middleware('permission:view sales')->name('sales.payment-capture');
        Route::middleware('permission:confirm sales')->group(function (): void {
            Route::get('sales/{sale}/print', [SaleController::class, 'print'])->name('sales.print');
            Route::post('sales/{sale}/confirm', [SaleController::class, 'confirm'])->name('sales.confirm');
            Route::post('sales/{sale}/approve', [SaleController::class, 'approve'])->name('sales.approve');
            Route::post('sales/{sale}/reject', [SaleController::class, 'reject'])->name('sales.reject');
            Route::post('sales/{sale}/ship', [SaleController::class, 'ship'])->name('sales.ship');
            Route::post('sales/{sale}/in-transit', [SaleController::class, 'inTransit'])->name('sales.in-transit');
            Route::post('sales/{sale}/deliver', [SaleController::class, 'deliver'])->name('sales.deliver');
        });
        Route::resource('sales', SaleController::class)
            ->only(['index', 'store', 'update', 'destroy'])
            ->middlewareFor('index', 'permission:view sales')
            ->middlewareFor('store', 'permission:create sales')
            ->middlewareFor('update', 'permission:edit sales')
            ->middlewareFor('destroy', 'permission:delete sales');

        // ── Compras ─────────────────────────────────────────────────────────
        Route::post('buys/order', [BuyController::class, 'order'])->middleware('permission:create buys')->name('buys.order');
        // «Llegó mercadería»: escanear, cuántas y cuánto costó; entra al stock en el acto (docs/04 §14).
        Route::get('buys/receive', [GoodsReceiptController::class, 'create'])->middleware('permission:create buys')->name('buys.receive');
        Route::get('buys/receive/product', [GoodsReceiptController::class, 'product'])
            ->middleware(['permission:create buys', 'throttle:inventory-scan'])->name('buys.receive.product');
        Route::post('buys/receive', [GoodsReceiptController::class, 'store'])->middleware('permission:create buys')->name('buys.receive.store');
        Route::get('buy_details', [BuyDetailController::class, 'index'])->middleware('permission:view buys')->name('buy_details.index');
        Route::resource('buys', BuyController::class)
            ->only(['index', 'store', 'update', 'destroy'])
            ->middlewareFor('index', 'permission:view buys')
            ->middlewareFor('store', 'permission:create buys')
            ->middlewareFor('update', 'permission:edit buys')
            ->middlewareFor('destroy', 'permission:delete buys');

        // ── Catálogo y personas: mismo patrón para cada módulo ──────────────
        $modules = [
            'products' => [ProductsController::class, 'products'],
            'categories' => [CategoryController::class, 'categories'],
            'promotions' => [PromotionController::class, 'promotions'],
            'providers' => [ProviderController::class, 'providers'],
            'customers' => [CustomerController::class, 'customers'],
            'branches' => [BranchController::class, 'branches'],
            'users' => [UserController::class, 'users'],
        ];

        // Buscador de productos de los formularios (promociones, proveedores, compras).
        Route::get('products/lookup', [ProductsController::class, 'lookup'])
            ->middleware('permission:view products|view promotions|view providers|view buys')
            ->name('products.lookup');

        // Código escaneado en Productos: ¿ya existe o es nuevo (con nombre sugerido)?
        Route::get('products/barcode', [ProductsController::class, 'barcode'])
            ->middleware(['permission:create products|edit products', 'throttle:inventory-scan'])
            ->name('products.barcode');

        // «Es otro sabor de este»: el código nuevo se cobra como un producto que ya existe.
        Route::post('products/{product}/barcodes', [ProductsController::class, 'attachBarcode'])
            ->middleware(['permission:edit products', 'throttle:inventory-scan'])
            ->whereNumber('product')
            ->name('products.barcodes.attach');

        // Precio de venta desde el aviso de costo, e historial de lo que costó cada lote.
        Route::patch('products/{product}/price', [ProductsController::class, 'updatePrice'])
            ->middleware('permission:edit products')->whereNumber('product')->name('products.price');
        Route::get('products/{product}/purchases', [ProductsController::class, 'purchases'])
            ->middleware('permission:view buys')->whereNumber('product')->name('products.purchases');

        // Categoría nueva desde la ficha del producto.
        Route::post('categories/quick', [CategoryController::class, 'quickStore'])
            ->middleware('permission:create categories')
            ->name('categories.quick');

        // Búsqueda de cliente por DNI/RUC en caja: POST (con CSRF) porque puede registrar al cliente.
        Route::post('customers/lookup', [CustomerController::class, 'lookup'])
            ->middleware(['permission:create customers', 'throttle:document-lookup'])
            ->name('customers.lookup');

        foreach ($modules as $name => [$controller, $permission]) {
            Route::resource($name, $controller)
                ->only(['index', 'store', 'update', 'destroy'])
                ->middlewareFor('index', "permission:view {$permission}")
                ->middlewareFor('store', "permission:create {$permission}")
                ->middlewareFor('update', "permission:edit {$permission}")
                ->middlewareFor('destroy', "permission:delete {$permission}");
        }

        // ── Inventario ──────────────────────────────────────────────────────
        Route::get('inventory/kardex', [InventoryController::class, 'kardex'])->middleware('permission:view inventory')->name('inventory.kardex');
        // Transferencias entre sucursales (planes con sedes, ADR-010).
        // Conteo de inventario por escaneo (docs/04 §8).
        Route::middleware('permission:manage inventory')->group(function (): void {
            Route::get('inventory/counts', [InventoryCountController::class, 'index'])->name('inventory.counts.index');
            Route::post('inventory/counts', [InventoryCountController::class, 'store'])->name('inventory.counts.store');
            Route::post('inventory/counts/{count}/scan', [InventoryCountController::class, 'scan'])->middleware('throttle:inventory-scan')->name('inventory.counts.scan');
            Route::put('inventory/counts/{count}/lines/{product}', [InventoryCountController::class, 'setLine'])->name('inventory.counts.lines.update');
            Route::post('inventory/counts/{count}/products', [InventoryCountController::class, 'createProduct'])->name('inventory.counts.products.store');
            Route::get('inventory/counts/{count}/review', [InventoryCountController::class, 'review'])->name('inventory.counts.review');
            Route::post('inventory/counts/{count}/apply', [InventoryCountController::class, 'apply'])->name('inventory.counts.apply');
            Route::post('inventory/counts/{count}/cancel', [InventoryCountController::class, 'cancel'])->name('inventory.counts.cancel');
        });
        Route::get('inventory/transfers', [StockTransferController::class, 'index'])->middleware('permission:view inventory')->name('inventory.transfers.index');
        Route::middleware('permission:manage inventory')->group(function (): void {
            Route::post('inventory/transfers', [StockTransferController::class, 'store'])->name('inventory.transfers.store');
            Route::post('inventory/transfers/{transfer}/receive', [StockTransferController::class, 'receive'])->name('inventory.transfers.receive');
            Route::post('inventory/transfers/{transfer}/cancel', [StockTransferController::class, 'cancel'])->name('inventory.transfers.cancel');
        });

        // ── Reportes y analítica ────────────────────────────────────────────
        Route::middleware('permission:view reports')->group(function (): void {
            Route::get('reports/sales', [DashboardController::class, 'salesReport'])->name('reports.sales');
            Route::get('reports/products', [DashboardController::class, 'productsReport'])->name('reports.products');
            Route::get('reports/providers', [DashboardController::class, 'providersReport'])->name('reports.providers');
            Route::get('reports/staff', [DashboardController::class, 'staffReport'])->name('reports.staff');
        });

        Route::middleware('permission:view analytics')->group(function (): void {
            Route::get('analytics/top-products', [DashboardController::class, 'topProducts'])->name('analytics.top-products');
            Route::get('analytics/top-combos', [DashboardController::class, 'topCombos'])->name('analytics.top-combos');
            Route::get('analytics/staff-performance', [DashboardController::class, 'staffPerformance'])->name('analytics.staff-performance');
        });
    }); // branch.assigned
});

require __DIR__.'/settings.php';
require __DIR__.'/platform.php';
require __DIR__.'/signup.php';
