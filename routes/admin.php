<?php

use App\Http\Controllers\Admin\ActivityLogController;
use App\Http\Controllers\Admin\AnnouncementController;
use App\Http\Controllers\Admin\ApiKeyController;
use App\Http\Controllers\Admin\BackupController;
use App\Http\Controllers\Admin\CancellationController;
use App\Http\Controllers\Admin\CannedReplyController;
use App\Http\Controllers\Admin\CategoryController;
use App\Http\Controllers\Admin\ConfigOptionController;
use App\Http\Controllers\Admin\CouponController;
use App\Http\Controllers\Admin\CronController;
use App\Http\Controllers\Admin\CustomFieldController;
use App\Http\Controllers\Admin\DashboardController;
use App\Http\Controllers\Admin\DeveloperDocController;
use App\Http\Controllers\Admin\EmailLogController;
use App\Http\Controllers\Admin\ExtensionController;
use App\Http\Controllers\Admin\FailedJobController;
use App\Http\Controllers\Admin\FaqController;
use App\Http\Controllers\Admin\GatewayController;
use App\Http\Controllers\Admin\HealthController;
use App\Http\Controllers\Admin\ImporterController;
use App\Http\Controllers\Admin\InvoiceController;
use App\Http\Controllers\Admin\MassMailController;
use App\Http\Controllers\Admin\NotificationTemplateController;
use App\Http\Controllers\Admin\OAuthClientController;
use App\Http\Controllers\Admin\OrderController;
use App\Http\Controllers\Admin\ProductController;
use App\Http\Controllers\Admin\ReportController;
use App\Http\Controllers\Admin\ServerAdminController;
use App\Http\Controllers\Admin\ServiceController;
use App\Http\Controllers\Admin\SessionController;
use App\Http\Controllers\Admin\SettingController;
use App\Http\Controllers\Admin\TestimonialController;
use App\Http\Controllers\Admin\ThemeController;
use App\Http\Controllers\Admin\TicketController;
use App\Http\Controllers\Admin\UpdateController;
use App\Http\Controllers\Admin\UserController;
use App\Http\Controllers\Admin\WebhookDeliveryController;
use App\Http\Controllers\Admin\WebhookEndpointController;
use Illuminate\Support\Facades\Route;

Route::prefix('admin')->name('admin.')->middleware(['auth', 'staff', 'throttle:admin'])->group(function () {
    Route::get('/', [DashboardController::class, 'index'])->name('dashboard');

    // Products & categories: read for all staff; writes are admin-only below.
    Route::get('categories', [CategoryController::class, 'index'])->name('categories.index');
    Route::get('products', [ProductController::class, 'index'])->name('products.index');

    // Orders & invoices
    Route::get('orders', [OrderController::class, 'index'])->name('orders.index');
    Route::get('orders/{order}', [OrderController::class, 'show'])->name('orders.show');
    Route::get('invoices', [InvoiceController::class, 'index'])->name('invoices.index');
    Route::get('invoices/{invoice}', [InvoiceController::class, 'show'])->name('invoices.show');
    // Money movement (mark-paid/cancel/refund) is admin+accountant below.

    // Services
    Route::get('services', [ServiceController::class, 'index'])->name('services.index');
    Route::post('services/bulk', [ServiceController::class, 'bulk'])->name('services.bulk');
    Route::get('services/{service}', [ServiceController::class, 'show'])->name('services.show');
    Route::post('services/{service}/suspend', [ServiceController::class, 'suspend'])->name('services.suspend');
    Route::post('services/{service}/unsuspend', [ServiceController::class, 'unsuspend'])->name('services.unsuspend');
    Route::post('services/{service}/sync', [ServiceController::class, 'sync'])->name('services.sync');
    // terminate/retry are admin-only below; cancellation decisions are admin+support.
    Route::get('cancellations', [CancellationController::class, 'index'])->name('cancellations.index');

    // Clients (read-only for support; money/roles are admin-only below)
    Route::get('users', [UserController::class, 'index'])->name('users.index');
    Route::get('users/{user}', [UserController::class, 'show'])->name('users.show');

    // Billing extras (coupons, config options) are admin-only below.

    // Support
    Route::get('tickets', [TicketController::class, 'index'])->name('tickets.index');
    Route::get('tickets/{ticket}', [TicketController::class, 'show'])->name('tickets.show');
    Route::post('tickets/{ticket}/assign', [TicketController::class, 'assign'])->name('tickets.assign');
    Route::post('tickets/{ticket}/reply', [TicketController::class, 'reply'])->name('tickets.reply');
    Route::post('tickets/{ticket}/close', [TicketController::class, 'close'])->name('tickets.close');
    Route::get('announcements', [AnnouncementController::class, 'index'])->name('announcements.index');
    Route::get('faqs', [FaqController::class, 'index'])->name('faqs.index');
    Route::get('testimonials', [TestimonialController::class, 'index'])->name('testimonials.index');
    Route::get('canned-replies', [CannedReplyController::class, 'index'])->name('canned.index');

    // Notification templates: list for staff, editing is admin-only below.
    Route::get('notifications', [NotificationTemplateController::class, 'index'])->name('notifications.index');

    // System health
    Route::get('health', [HealthController::class, 'index'])->name('health.index');

    // Reports (financial data + CSV export) are admin+accountant below.

    Route::get('themes', [ThemeController::class, 'index'])->name('themes.index');
});

// Finance: invoice money movement + reports/exports (admin + accountant).
Route::prefix('admin')->name('admin.')->middleware(['auth', 'staff:admin,accountant', 'throttle:admin'])->group(function () {
    Route::post('invoices/{invoice}/mark-paid', [InvoiceController::class, 'markPaid'])->name('invoices.mark-paid');
    Route::post('invoices/{invoice}/cancel', [InvoiceController::class, 'cancel'])->name('invoices.cancel');
    Route::post('invoices/{invoice}/refund', [InvoiceController::class, 'refund'])->name('invoices.refund');
    Route::post('invoices/{invoice}/resend-email', [InvoiceController::class, 'resendEmail'])->name('invoices.resend-email');
    Route::post('invoices/{invoice}/extend-due-date', [InvoiceController::class, 'extendDueDate'])->middleware('throttle:forms')->name('invoices.extend-due-date');
    Route::get('invoices/{invoice}/proof', [InvoiceController::class, 'proof'])->name('invoices.proof');
    Route::get('reports', [ReportController::class, 'index'])->name('reports.index');
    Route::get('reports/export/{type}', [ReportController::class, 'export'])->name('reports.export');
});

// Support operations: cancellation decisions + content writes (admin + support).
Route::prefix('admin')->name('admin.')->middleware(['auth', 'staff:admin,support', 'throttle:admin'])->group(function () {
    Route::post('cancellations/{cancellation}/approve', [CancellationController::class, 'approve'])->name('cancellations.approve');
    Route::post('cancellations/{cancellation}/reject', [CancellationController::class, 'reject'])->name('cancellations.reject');

    Route::get('announcements/create', [AnnouncementController::class, 'create'])->name('announcements.create');
    Route::post('announcements', [AnnouncementController::class, 'store'])->name('announcements.store');
    Route::get('announcements/{announcement}/edit', [AnnouncementController::class, 'edit'])->name('announcements.edit');
    Route::match(['put', 'patch'], 'announcements/{announcement}', [AnnouncementController::class, 'update'])->name('announcements.update');
    Route::delete('announcements/{announcement}', [AnnouncementController::class, 'destroy'])->name('announcements.destroy');

    Route::get('faqs/create', [FaqController::class, 'create'])->name('faqs.create');
    Route::post('faqs', [FaqController::class, 'store'])->name('faqs.store');
    Route::get('faqs/{faq}/edit', [FaqController::class, 'edit'])->name('faqs.edit');
    Route::match(['put', 'patch'], 'faqs/{faq}', [FaqController::class, 'update'])->name('faqs.update');
    Route::delete('faqs/{faq}', [FaqController::class, 'destroy'])->name('faqs.destroy');

    Route::get('testimonials/create', [TestimonialController::class, 'create'])->name('testimonials.create');
    Route::post('testimonials', [TestimonialController::class, 'store'])->name('testimonials.store');
    Route::get('testimonials/{testimonial}/edit', [TestimonialController::class, 'edit'])->name('testimonials.edit');
    Route::match(['put', 'patch'], 'testimonials/{testimonial}', [TestimonialController::class, 'update'])->name('testimonials.update');
    Route::delete('testimonials/{testimonial}', [TestimonialController::class, 'destroy'])->name('testimonials.destroy');

    Route::post('canned-replies', [CannedReplyController::class, 'store'])->name('canned.store');
    Route::delete('canned-replies/{cannedReply}', [CannedReplyController::class, 'destroy'])->name('canned.destroy');
});

// Admin-only: secrets, money movement and user roles stay with admins.
Route::prefix('admin')->name('admin.')->middleware(['auth', 'staff:admin', 'throttle:admin'])->group(function () {
    // Catalog & pricing writes (panel keys, prices, coupons, options)
    Route::get('products/panel-options/{type}', [ProductController::class, 'panelOptionsAjax'])->name('products.panel-options');
    Route::get('products/eggs', [ProductController::class, 'eggs'])->name('products.eggs');
    Route::get('products/allocations', [ProductController::class, 'allocations'])->name('products.allocations');
    Route::get('products/create', [ProductController::class, 'create'])->name('products.create');
    Route::post('products', [ProductController::class, 'store'])->name('products.store');
    Route::post('products/bulk', [ProductController::class, 'bulk'])->name('products.bulk');
    Route::post('products/{product}/duplicate', [ProductController::class, 'duplicate'])->name('products.duplicate');
    Route::get('products/{product}/edit', [ProductController::class, 'edit'])->name('products.edit');
    Route::match(['put', 'patch'], 'products/{product}', [ProductController::class, 'update'])->name('products.update');
    Route::delete('products/{product}', [ProductController::class, 'destroy'])->name('products.destroy');

    Route::get('categories/create', [CategoryController::class, 'create'])->name('categories.create');
    Route::post('categories', [CategoryController::class, 'store'])->name('categories.store');
    Route::get('categories/{category}/edit', [CategoryController::class, 'edit'])->name('categories.edit');
    Route::match(['put', 'patch'], 'categories/{category}', [CategoryController::class, 'update'])->name('categories.update');
    Route::delete('categories/{category}', [CategoryController::class, 'destroy'])->name('categories.destroy');

    Route::post('coupons/generate-codes', [CouponController::class, 'generateCodes'])->name('coupons.generate');
    Route::resource('coupons', CouponController::class)->except(['show']);
    Route::resource('config-options', ConfigOptionController::class)->except(['show']);
    Route::resource('custom-fields', CustomFieldController::class)->except(['show']);

    // Destructive service lifecycle
    Route::post('services/{service}/terminate', [ServiceController::class, 'terminate'])->name('services.terminate');
    Route::post('services/{service}/retry', [ServiceController::class, 'retry'])->name('services.retry');
    Route::post('services/{service}/extend', [ServiceController::class, 'extend'])->name('services.extend');

    // Notification template editing (can silence critical mail)
    Route::get('notifications/{notificationTemplate}/edit', [NotificationTemplateController::class, 'edit'])->name('notifications.edit');
    Route::put('notifications/{notificationTemplate}', [NotificationTemplateController::class, 'update'])->name('notifications.update');
    // Clients (money + roles)
    Route::post('users/{user}/balance', [UserController::class, 'adjustBalance'])->name('users.balance');
    Route::post('users/{user}/role', [UserController::class, 'setRole'])->name('users.role');
    Route::post('users/{user}/resend-verification', [UserController::class, 'resendVerification'])->middleware('throttle:forms')->name('users.resend-verification');
    Route::post('users/{user}/password-reset', [UserController::class, 'sendPasswordReset'])->middleware('throttle:forms')->name('users.password-reset');
    Route::post('users/{user}/email', [UserController::class, 'changeEmail'])->middleware('throttle:forms')->name('users.email');
    Route::post('users/{user}/disable-2fa', [UserController::class, 'disableTwoFactor'])->middleware('throttle:forms')->name('users.disable-2fa');
    Route::post('users/{user}/ban', [UserController::class, 'ban'])->middleware('throttle:forms')->name('users.ban');
    Route::post('users/{user}/unban', [UserController::class, 'unban'])->middleware('throttle:forms')->name('users.unban');
    Route::post('users/{user}/name', [UserController::class, 'updateName'])->middleware('throttle:forms')->name('users.name');

    // Extensions (gateway secrets + panel keys)
    Route::get('gateways', [GatewayController::class, 'index'])->name('gateways.index');
    Route::get('gateways/{slug}', [GatewayController::class, 'edit'])->name('gateways.edit');
    Route::put('gateways/{slug}', [GatewayController::class, 'update'])->name('gateways.update');
    Route::post('gateways/{slug}/test', [GatewayController::class, 'test'])->name('gateways.test');
    Route::post('gateways/{slug}/webhook-auto', [GatewayController::class, 'autoWebhook'])->name('gateways.webhook-auto');
    Route::get('gateways/{slug}/instances/create', [GatewayController::class, 'instanceCreate'])->name('gateways.instances.create');
    Route::post('gateways/{slug}/instances', [GatewayController::class, 'instanceStore'])->name('gateways.instances.store');
    Route::get('gateways/{slug}/instances/{instance}/edit', [GatewayController::class, 'instanceEdit'])->name('gateways.instances.edit');
    Route::put('gateways/{slug}/instances/{instance}', [GatewayController::class, 'instanceUpdate'])->name('gateways.instances.update');
    Route::delete('gateways/{slug}/instances/{instance}', [GatewayController::class, 'instanceDestroy'])->name('gateways.instances.destroy');
    Route::post('gateways/{slug}/instances/{instance}/test', [GatewayController::class, 'instanceTest'])->name('gateways.instances.test');
    Route::post('gateways/{slug}/instances/{instance}/webhook-auto', [GatewayController::class, 'instanceAutoWebhook'])->name('gateways.instances.webhook-auto');
    Route::get('servers', [ServerAdminController::class, 'index'])->name('servers.index');
    Route::get('servers/{slug}', [ServerAdminController::class, 'edit'])->name('servers.edit');
    Route::put('servers/{slug}', [ServerAdminController::class, 'update'])->name('servers.update');
    Route::post('servers/{slug}/test', [ServerAdminController::class, 'test'])->name('servers.test');
    Route::get('servers/{slug}/instances/create', [ServerAdminController::class, 'instanceCreate'])->name('servers.instances.create');
    Route::post('servers/{slug}/instances', [ServerAdminController::class, 'instanceStore'])->name('servers.instances.store');
    Route::get('servers/{slug}/instances/{instance}/edit', [ServerAdminController::class, 'instanceEdit'])->name('servers.instances.edit');
    Route::put('servers/{slug}/instances/{instance}', [ServerAdminController::class, 'instanceUpdate'])->name('servers.instances.update');
    Route::delete('servers/{slug}/instances/{instance}', [ServerAdminController::class, 'instanceDestroy'])->name('servers.instances.destroy');
    Route::post('servers/{slug}/instances/{instance}/test', [ServerAdminController::class, 'instanceTest'])->name('servers.instances.test');
    Route::get('extensions', [ExtensionController::class, 'index'])->name('extensions.index');
    Route::post('extensions/upload', [ExtensionController::class, 'upload'])->name('extensions.upload');
    Route::post('extensions/staged/{id}/install', [ExtensionController::class, 'installStaged'])->whereAlphaNumeric('id')->name('extensions.staged.install');
    Route::delete('extensions/staged/{id}', [ExtensionController::class, 'destroyStaged'])->whereAlphaNumeric('id')->name('extensions.staged.destroy');
    Route::delete('extensions/installed/{type}/{slug}', [ExtensionController::class, 'destroyInstalled'])->whereIn('type', ['gateway', 'server'])->name('extensions.installed.destroy');
    Route::post('extensions/{slug}/toggle', [ExtensionController::class, 'toggle'])->name('extensions.toggle');
    Route::delete('extensions/{slug}', [ExtensionController::class, 'destroy'])->name('extensions.destroy');
    Route::post('themes/{slug}/activate', [ThemeController::class, 'activate'])->name('themes.activate');

    // Settings (SMTP, Telegram, Turnstile secrets)
    Route::get('settings', [SettingController::class, 'index'])->name('settings.index');
    Route::put('settings', [SettingController::class, 'update'])->name('settings.update');
    Route::post('settings/test-mail', [SettingController::class, 'testMail'])->name('settings.test-mail');
    Route::post('settings/maintenance/down', [SettingController::class, 'maintenanceDown'])->middleware('throttle:forms')->name('settings.maintenance-down');
    Route::post('settings/maintenance/up', [SettingController::class, 'maintenanceUp'])->middleware('throttle:forms')->name('settings.maintenance-up');
    Route::post('settings/currencies', [SettingController::class, 'storeCurrency'])->name('settings.currencies.store');
    Route::post('settings/currencies/{currency}/toggle', [SettingController::class, 'toggleCurrency'])->name('settings.currencies.toggle');
    Route::post('settings/taxes', [SettingController::class, 'storeTax'])->name('settings.taxes.store');
    Route::delete('settings/taxes/{tax}', [SettingController::class, 'destroyTax'])->name('settings.taxes.destroy');
    Route::post('settings/locales', [SettingController::class, 'storeLocale'])->name('settings.locales.store');
    Route::delete('settings/locales/{code}', [SettingController::class, 'destroyLocale'])->name('settings.locales.destroy');
    Route::post('settings/locales/default', [SettingController::class, 'defaultLocale'])->name('settings.locales.default');

    // Audit & monitoring
    Route::get('logs', [ActivityLogController::class, 'index'])->name('logs.index');
    Route::get('email-logs', [EmailLogController::class, 'index'])->name('email-logs.index');
    Route::delete('email-logs/{emailLog}', [EmailLogController::class, 'destroy'])->name('email-logs.destroy');
    Route::get('cron', [CronController::class, 'index'])->name('cron.index');
    Route::post('cron/run', [CronController::class, 'run'])->middleware('throttle:forms')->name('cron.run');

    // Developer credentials (admin)
    Route::get('api-keys', [ApiKeyController::class, 'index'])->name('api-keys.index');
    Route::post('api-keys', [ApiKeyController::class, 'store'])->middleware('throttle:forms')->name('api-keys.store');
    Route::delete('api-keys/{id}', [ApiKeyController::class, 'destroy'])->whereNumber('id')->name('api-keys.destroy');
    Route::get('oauth-clients', [OAuthClientController::class, 'index'])->name('oauth-clients.index');
    Route::post('oauth-clients', [OAuthClientController::class, 'store'])->middleware('throttle:forms')->name('oauth-clients.store');
    Route::post('oauth-clients/{client}/rotate', [OAuthClientController::class, 'rotate'])->middleware('throttle:forms')->name('oauth-clients.rotate');
    Route::delete('oauth-clients/{client}', [OAuthClientController::class, 'destroy'])->name('oauth-clients.destroy');

    // One-click GitHub updater
    Route::get('updates', [UpdateController::class, 'index'])->name('updates.index');
    Route::post('updates/check', [UpdateController::class, 'check'])->middleware('throttle:forms')->name('updates.check');
    Route::post('updates/apply', [UpdateController::class, 'apply'])->middleware('throttle:forms')->name('updates.apply');

    // Backups & Restore
    Route::get('backups', [BackupController::class, 'index'])->name('backups.index');
    Route::post('backups', [BackupController::class, 'store'])->middleware('throttle:forms')->name('backups.store');
    Route::get('backups/{filename}/download', [BackupController::class, 'download'])->name('backups.download');
    Route::post('backups/{filename}/restore', [BackupController::class, 'restore'])->middleware('throttle:forms')->name('backups.restore');
    Route::delete('backups/{filename}', [BackupController::class, 'destroy'])->name('backups.destroy');

    // Active sessions
    Route::get('sessions', [SessionController::class, 'index'])->name('sessions.index');
    Route::delete('sessions/{id}', [SessionController::class, 'destroy'])->name('sessions.destroy');
    Route::delete('users/{user}/sessions', [SessionController::class, 'destroyForUser'])->name('users.sessions.destroy');

    // Mass mail / newsletter
    Route::get('mass-mail', [MassMailController::class, 'index'])->name('mass-mail.index');
    Route::post('mass-mail', [MassMailController::class, 'send'])->middleware('throttle:forms')->name('mass-mail.send');

    // Contributor docs & Importer (Paymenter / WHMCS)
    Route::get('developer-docs', [DeveloperDocController::class, 'index'])->name('developer-docs.index');
    Route::get('importer', [ImporterController::class, 'index'])->name('importer.index');
    Route::post('importer', [ImporterController::class, 'import'])->middleware('throttle:forms')->name('importer.import');

    // Failed jobs (admin-only; enforced in controller)
    Route::get('failed-jobs', [FailedJobController::class, 'index'])->name('failed-jobs.index');
    Route::post('failed-jobs/{id}/retry', [FailedJobController::class, 'retry'])->whereNumber('id')->name('failed-jobs.retry');
    Route::delete('failed-jobs/{id}', [FailedJobController::class, 'destroy'])->whereNumber('id')->name('failed-jobs.destroy');
    Route::get('webhook-deliveries', [WebhookDeliveryController::class, 'index'])->name('webhook-deliveries.index');
    Route::post('webhook-deliveries/{delivery}/redeliver', [WebhookDeliveryController::class, 'redeliver'])->middleware('throttle:forms')->name('webhook-deliveries.redeliver');
    Route::get('webhooks', [WebhookEndpointController::class, 'index'])->name('webhooks.index');
    Route::post('webhooks/{endpoint}/toggle', [WebhookEndpointController::class, 'toggle'])->name('webhooks.toggle');
    Route::delete('webhooks/{endpoint}', [WebhookEndpointController::class, 'destroy'])->name('webhooks.destroy');
});
