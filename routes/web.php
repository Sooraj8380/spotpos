<?php

use App\Http\Controllers\Admin\Auth\LoginController;
use App\Http\Controllers\Admin\Auth\RegisterController;
use App\Http\Controllers\Admin\DashboardController;
use App\Http\Controllers\Admin\EventController;
use App\Http\Controllers\Admin\OrderAnalyticsController;
use App\Http\Controllers\Admin\OrderController;
use App\Http\Controllers\Admin\PaymentController;
use App\Http\Controllers\Admin\ProductController;
use App\Http\Controllers\Admin\SalesAnalyticsController;
use App\Http\Controllers\Admin\SettingController;
use App\Http\Controllers\Admin\StallCounterController;
use App\Http\Controllers\Admin\TokenController;
use App\Http\Controllers\Admin\UserController;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\ShopController;
use App\Support\PublicMedia;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Route;

// Public Main Landing Page (/) + legacy /?event= redirect
Route::get('/', [HomeController::class, 'index'])->name('home');

Route::prefix('shop')->name('shop.')->group(function (): void {
    Route::get('/', [ShopController::class, 'index'])->name('index');
    Route::get('/checkout', [ShopController::class, 'checkout'])->name('checkout');
    Route::get('/orders/{orderNumber}', [ShopController::class, 'showOrder'])->name('orders.show');
});

Route::get('/login', fn () => redirect()->route('admin.login'))->name('login');
Route::get('/register', fn () => redirect()->route('admin.login'))->name('register');

Route::prefix('admin')->middleware('prevent.back')->group(function (): void {
    // Guest Admin Authentication Routes
    Route::middleware('guest')->group(function (): void {
        Route::get('/login', [LoginController::class, 'showLoginForm'])->name('admin.login');
        Route::post('/login', [LoginController::class, 'login'])->name('admin.login.submit');
        // Route::get('/register', [RegisterController::class, 'showRegistrationForm'])->name('admin.register');
        // Route::post('/register', [RegisterController::class, 'register'])->name('admin.register.submit');
    });

    // Protected Admin Panel Routes
    Route::middleware(['auth', 'admin'])->name('admin.')->group(function (): void {
        Route::post('/logout', [LoginController::class, 'logout'])->name('logout');

        // Spot Counter Console & Event-Scoped Print Queue
        Route::get('/stall/counter', [StallCounterController::class, 'index'])->name('stall.counter');
        Route::get('/stall/logs', [StallCounterController::class, 'logs'])->name('stall.logs');
        Route::post('/stall/switch-event', [StallCounterController::class, 'switchEvent'])->name('stall.switch-event');
        Route::get('/stall/feed', [StallCounterController::class, 'feed'])->name('stall.feed');
        Route::get('/stall/print-queue', [StallCounterController::class, 'printQueue'])->name('stall.print-queue');
        Route::get('/stall/print-agent/download', [StallCounterController::class, 'downloadPrintAgent'])->name('stall.print-agent.download');
        Route::post('/stall/print-test', [StallCounterController::class, 'sendTestPrint'])->name('stall.print-test');
        Route::post('/stall/print-jobs/{printerJob}/ack', [StallCounterController::class, 'ackPrintJob'])->name('stall.print-jobs.ack');
        Route::post('/stall/print-jobs/{printerJob}/retry', [StallCounterController::class, 'retryPrintJob'])->name('stall.print-jobs.retry');
        Route::get('/stall/products', [StallCounterController::class, 'products'])->name('stall.products.index');
        Route::patch('/stall/events/{event}/products/{product}/toggle-stock', [StallCounterController::class, 'toggleProductStock'])->name('stall.products.toggle-stock');

        Route::get('/dashboard', [DashboardController::class, 'index'])->name('dashboard');

        // Orders (Event-scoped for Stall Handlers)
        Route::get('/orders', [OrderController::class, 'index'])->name('orders.index');
        Route::get('/orders/export', [OrderController::class, 'export'])->name('orders.export');
        Route::get('/orders/{order}', [OrderController::class, 'show'])->name('orders.show');
        Route::patch('/orders/{order}/status', [OrderController::class, 'updateStatus'])->name('orders.update-status');
        Route::post('/orders/{order}/print-receipt', [OrderController::class, 'printReceipt'])->name('orders.print-receipt');
        Route::post('/orders/{order}/reprint-token', [OrderController::class, 'reprintToken'])->name('orders.reprint-token');
        Route::post('/orders/{order}/resend-whatsapp', [OrderController::class, 'resendWhatsApp'])->name('orders.resend-whatsapp');
        Route::get('/orders/{order}/receipt/preview', [OrderController::class, 'previewReceipt'])->name('orders.receipt.preview');

        // Tokens & Thermal Printer (Event-scoped for Stall Handlers)
        Route::get('/tokens', [TokenController::class, 'index'])->name('tokens.index');
        Route::get('/tokens/order-management', [TokenController::class, 'orderManagement'])->name('tokens.order-management');
        Route::get('/tokens/order-management/feed', [TokenController::class, 'orderManagementFeed'])->name('tokens.order-management.feed');
        Route::redirect('/tokens/order-managemnet', '/admin/tokens/order-management')->name('tokens.order-managemnet');
        Route::get('/tokens/{token}', [TokenController::class, 'show'])->name('tokens.show');
        Route::patch('/tokens/{token}/status', [TokenController::class, 'updateStatus'])->name('tokens.update-status');
        Route::patch('/tokens/{token}/delivery-status', [TokenController::class, 'updateDeliveryStatus'])->name('tokens.delivery-status');
        Route::post('/tokens/{token}/print', [TokenController::class, 'print'])->name('tokens.print');
        Route::get('/tokens/{token}/receipt', [TokenController::class, 'previewReceipt'])->name('tokens.receipt');

        // Payments (Event-scoped view & sync; refund is Super Admin only)
        Route::get('/payments', [PaymentController::class, 'index'])->name('payments.index');
        Route::get('/payments/{payment}', [PaymentController::class, 'show'])->name('payments.show');
        Route::post('/payments/{payment}/sync', [PaymentController::class, 'syncFromGateway'])->name('payments.sync');

        // Analytics (Super Admin Only)
        Route::middleware('strict_super_admin')->group(function (): void {
            Route::get('/analytics/orders', [OrderAnalyticsController::class, 'index'])->name('analytics.orders');
            Route::get('/analytics/sales', [SalesAnalyticsController::class, 'index'])->name('analytics.sales');
            Route::get('/analytics/sales/export', [SalesAnalyticsController::class, 'export'])->name('analytics.sales.export');
        });

        // Super Admin Only Routes (Products, Events, Stall Handlers/Users, Refunds, Settings)
        Route::middleware('super_admin')->group(function (): void {
            // Products
            Route::patch('/products/{product}/toggle-stock', [ProductController::class, 'toggleStockStatus'])->name('products.toggle-stock');
            Route::resource('/products', ProductController::class);

            // Events
            Route::patch('/events/{event}/toggle-active', [EventController::class, 'toggleActive'])->name('events.toggle-active');
            Route::patch('/events/{event}/products/{product}/toggle-stock', [EventController::class, 'toggleProductStock'])->name('events.products.toggle-stock');
            Route::get('/events/{event}/orders', [EventController::class, 'orders'])->name('events.orders');
            Route::get('/events/{event}/tokens', [EventController::class, 'tokens'])->name('events.tokens');
            Route::get('/events/{event}/payments', [EventController::class, 'payments'])->name('events.payments');
            Route::middleware('strict_super_admin')->group(function (): void {
                Route::get('/events/{event}/order-analytics', [EventController::class, 'orderAnalytics'])->name('events.order-analytics');
                Route::get('/events/{event}/sales-analytics', [EventController::class, 'salesAnalytics'])->name('events.sales-analytics');
            });
            Route::get('/events/{event}/qr/download', [EventController::class, 'downloadQr'])->name('events.qr.download');
            Route::resource('/events', EventController::class);

            // Stall Handlers & Admin Users
            Route::patch('/users/{user}/toggle-active', [UserController::class, 'toggleActive'])->name('users.toggle-active');
            Route::post('/users/{user}/unlock', [UserController::class, 'unlock'])->name('users.unlock');
            Route::get('/users/{user}/assign', [UserController::class, 'assign'])->name('users.assign');
            Route::patch('/users/{user}/assign-events', [UserController::class, 'assignEvents'])->name('users.assign-events');
            Route::resource('/users', UserController::class)->except(['destroy']);

            // Payment Refunds
            Route::post('/payments/{payment}/refund', [PaymentController::class, 'refund'])->name('payments.refund');

            // Settings
            Route::get('/settings', [SettingController::class, 'index'])->name('settings.index');
            Route::put('/settings', [SettingController::class, 'update'])->name('settings.update');
        });
    });
});

Route::get('/media/{path}', fn (string $path) => PublicMedia::response($path))
    ->where('path', '.*')
    ->name('media.show');

Route::get('/storage/{path}', fn (string $path) => PublicMedia::response($path))
    ->where('path', '.*')
    ->name('storage.fallback');

Route::get('/clear-cache', function () {
    Artisan::call('cache:clear');
    Artisan::call('config:clear');
    Artisan::call('route:clear');
    Artisan::call('view:clear');

    return 'Cache Cleared!';
})->middleware(['auth', 'admin', 'super_admin'])->name('admin.clear-cache');
