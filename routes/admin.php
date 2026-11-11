<?php

use App\Http\Controllers\Admin\ActivityLogController;
use App\Http\Controllers\Admin\AnnouncementController;
use App\Http\Controllers\Admin\CancellationController;
use App\Http\Controllers\Admin\CannedReplyController;
use App\Http\Controllers\Admin\CategoryController;
use App\Http\Controllers\Admin\ConfigOptionController;
use App\Http\Controllers\Admin\CouponController;
use App\Http\Controllers\Admin\DashboardController;
use App\Http\Controllers\Admin\FaqController;
use App\Http\Controllers\Admin\GatewayController;
use App\Http\Controllers\Admin\HealthController;
use App\Http\Controllers\Admin\InvoiceController;
use App\Http\Controllers\Admin\NotificationTemplateController;
use App\Http\Controllers\Admin\OrderController;
use App\Http\Controllers\Admin\ProductController;
use App\Http\Controllers\Admin\ReportController;
use App\Http\Controllers\Admin\ServerAdminController;
use App\Http\Controllers\Admin\ServiceController;
use App\Http\Controllers\Admin\SettingController;
use App\Http\Controllers\Admin\TestimonialController;
use App\Http\Controllers\Admin\ThemeController;
use App\Http\Controllers\Admin\TicketController;
use App\Http\Controllers\Admin\UserController;
use Illuminate\Support\Facades\Route;

Route::prefix('admin')->name('admin.')->middleware(['auth', 'staff', 'throttle:admin'])->group(function () {
    Route::get('/', [DashboardController::class, 'index'])->name('dashboard');

    // Products
    Route::get('products/panel-options/{type}', [ProductController::class, 'panelOptionsAjax'])->name('products.panel-options');
    Route::get('products/eggs', [ProductController::class, 'eggs'])->name('products.eggs');
    Route::get('products/allocations', [ProductController::class, 'allocations'])->name('products.allocations');
    Route::resource('categories', CategoryController::class)->except(['show']);
    Route::resource('products', ProductController::class)->except(['show']);

    // Orders & invoices
    Route::get('orders', [OrderController::class, 'index'])->name('orders.index');
    Route::get('orders/{order}', [OrderController::class, 'show'])->name('orders.show');
    Route::get('invoices', [InvoiceController::class, 'index'])->name('invoices.index');
    Route::get('invoices/{invoice}', [InvoiceController::class, 'show'])->name('invoices.show');
    Route::post('invoices/{invoice}/mark-paid', [InvoiceController::class, 'markPaid'])->name('invoices.mark-paid');
    Route::post('invoices/{invoice}/cancel', [InvoiceController::class, 'cancel'])->name('invoices.cancel');
    Route::post('invoices/{invoice}/refund', [InvoiceController::class, 'refund'])->name('invoices.refund');

    // Services
    Route::get('services', [ServiceController::class, 'index'])->name('services.index');
    Route::get('services/{service}', [ServiceController::class, 'show'])->name('services.show');
    Route::post('services/{service}/suspend', [ServiceController::class, 'suspend'])->name('services.suspend');
    Route::post('services/{service}/unsuspend', [ServiceController::class, 'unsuspend'])->name('services.unsuspend');
    Route::post('services/{service}/terminate', [ServiceController::class, 'terminate'])->name('services.terminate');
    Route::post('services/{service}/retry', [ServiceController::class, 'retry'])->name('services.retry');
    Route::post('services/{service}/sync', [ServiceController::class, 'sync'])->name('services.sync');
    Route::get('cancellations', [CancellationController::class, 'index'])->name('cancellations.index');
    Route::post('cancellations/{cancellation}/approve', [CancellationController::class, 'approve'])->name('cancellations.approve');
    Route::post('cancellations/{cancellation}/reject', [CancellationController::class, 'reject'])->name('cancellations.reject');

    // Clients (read-only for support; money/roles are admin-only below)
    Route::get('users', [UserController::class, 'index'])->name('users.index');
    Route::get('users/{user}', [UserController::class, 'show'])->name('users.show');

    // Billing extras
    Route::resource('coupons', CouponController::class)->except(['show']);
    Route::resource('config-options', ConfigOptionController::class)->except(['show']);

    // Support
    Route::get('tickets', [TicketController::class, 'index'])->name('tickets.index');
    Route::get('tickets/{ticket}', [TicketController::class, 'show'])->name('tickets.show');
    Route::post('tickets/{ticket}/reply', [TicketController::class, 'reply'])->name('tickets.reply');
    Route::post('tickets/{ticket}/close', [TicketController::class, 'close'])->name('tickets.close');
    Route::resource('announcements', AnnouncementController::class)->except(['show']);
    Route::resource('faqs', FaqController::class)->except(['show']);
    Route::resource('testimonials', TestimonialController::class)->except(['show']);
    Route::get('canned-replies', [CannedReplyController::class, 'index'])->name('canned.index');
    Route::post('canned-replies', [CannedReplyController::class, 'store'])->name('canned.store');
    Route::delete('canned-replies/{cannedReply}', [CannedReplyController::class, 'destroy'])->name('canned.destroy');

    // Notification templates
    Route::get('notifications', [NotificationTemplateController::class, 'index'])->name('notifications.index');
    Route::get('notifications/{notificationTemplate}/edit', [NotificationTemplateController::class, 'edit'])->name('notifications.edit');
    Route::put('notifications/{notificationTemplate}', [NotificationTemplateController::class, 'update'])->name('notifications.update');

    // System health
    Route::get('health', [HealthController::class, 'index'])->name('health.index');

    // Reports
    Route::get('reports', [ReportController::class, 'index'])->name('reports.index');
    Route::get('reports/export/{type}', [ReportController::class, 'export'])->name('reports.export');

    Route::get('themes', [ThemeController::class, 'index'])->name('themes.index');
});

// Admin-only: secrets, money movement and user roles stay with admins.
Route::prefix('admin')->name('admin.')->middleware(['auth', 'staff:admin', 'throttle:admin'])->group(function () {
    // Clients (money + roles)
    Route::post('users/{user}/balance', [UserController::class, 'adjustBalance'])->name('users.balance');
    Route::post('users/{user}/role', [UserController::class, 'setRole'])->name('users.role');

    // Extensions (gateway secrets + panel keys)
    Route::get('gateways', [GatewayController::class, 'index'])->name('gateways.index');
    Route::get('gateways/{slug}', [GatewayController::class, 'edit'])->name('gateways.edit');
    Route::put('gateways/{slug}', [GatewayController::class, 'update'])->name('gateways.update');
    Route::post('gateways/{slug}/test', [GatewayController::class, 'test'])->name('gateways.test');
    Route::post('gateways/{slug}/webhook-auto', [GatewayController::class, 'autoWebhook'])->name('gateways.webhook-auto');
    Route::get('servers', [ServerAdminController::class, 'index'])->name('servers.index');
    Route::get('servers/{slug}', [ServerAdminController::class, 'edit'])->name('servers.edit');
    Route::put('servers/{slug}', [ServerAdminController::class, 'update'])->name('servers.update');
    Route::post('themes/{slug}/activate', [ThemeController::class, 'activate'])->name('themes.activate');

    // Settings (SMTP, Telegram, Turnstile secrets)
    Route::get('settings', [SettingController::class, 'index'])->name('settings.index');
    Route::put('settings', [SettingController::class, 'update'])->name('settings.update');
    Route::post('settings/test-mail', [SettingController::class, 'testMail'])->name('settings.test-mail');
    Route::post('settings/currencies', [SettingController::class, 'storeCurrency'])->name('settings.currencies.store');
    Route::post('settings/currencies/{currency}/toggle', [SettingController::class, 'toggleCurrency'])->name('settings.currencies.toggle');
    Route::post('settings/taxes', [SettingController::class, 'storeTax'])->name('settings.taxes.store');
    Route::delete('settings/taxes/{tax}', [SettingController::class, 'destroyTax'])->name('settings.taxes.destroy');
    Route::post('settings/locales', [SettingController::class, 'storeLocale'])->name('settings.locales.store');
    Route::delete('settings/locales/{code}', [SettingController::class, 'destroyLocale'])->name('settings.locales.destroy');
    Route::post('settings/locales/default', [SettingController::class, 'defaultLocale'])->name('settings.locales.default');

    // Audit
    Route::get('logs', [ActivityLogController::class, 'index'])->name('logs.index');
});
