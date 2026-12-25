<?php

use App\Http\Controllers\ApiClientController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\CartController;
use App\Http\Controllers\CheckoutController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\DeveloperController;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\InvoiceController;
use App\Http\Controllers\NotificationPreferenceController;
use App\Http\Controllers\OrderController;
use App\Http\Controllers\PasswordResetController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\SecurityController;
use App\Http\Controllers\ServiceController;
use App\Http\Controllers\ServiceMemberController;
use App\Http\Controllers\ShopController;
use App\Http\Controllers\SocialAuthController;
use App\Http\Controllers\ThemeAssetController;
use App\Http\Controllers\TicketController;
use App\Http\Controllers\TwoFactorController;
use App\Http\Controllers\VerificationController;
use App\Http\Controllers\WalletController;
use App\Http\Controllers\WebhookController;
use App\Models\Currency;
use App\Models\Product;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::get('/', [HomeController::class, 'index'])->name('home');
Route::get('/status', [HomeController::class, 'status'])->name('status');

Route::get('/currency/{code}', function (string $code) {
    $currency = Currency::query()->where('code', strtoupper(trim($code)))->where('active', true)->first();
    abort_unless($currency, 404);
    session(['currency' => strtoupper($currency->code)]);

    return back();
})->where('code', '[A-Za-z]{3,8}')->name('currency.switch');

Route::get('/sitemap.xml', function () {
    $urls = [
        ['loc' => route('home'), 'priority' => '1.0'],
        ['loc' => route('shop.index'), 'priority' => '0.9'],
        ['loc' => route('status'), 'priority' => '0.5'],
    ];

    foreach (Product::query()->where('active', true)->get(['slug', 'updated_at']) as $product) {
        $urls[] = ['loc' => route('shop.show', $product->slug), 'priority' => '0.8', 'lastmod' => $product->updated_at->format('Y-m-d')];
    }

    $xml = view('sitemap', compact('urls'))->render();

    return response($xml, 200, ['Content-Type' => 'application/xml']);
})->name('sitemap');
Route::get('/themes/{slug}/{path}', [ThemeAssetController::class, 'show'])
    ->where('path', '.*')
    ->name('theme.asset');

Route::get('/shop', [ShopController::class, 'index'])->name('shop.index');
Route::get('/shop/{product:slug}', [ShopController::class, 'show'])->name('shop.show');

Route::middleware('guest')->group(function () {
    Route::get('/login', [AuthController::class, 'showLogin'])->name('login');
    Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:login');
    Route::get('/register', [AuthController::class, 'showRegister'])->name('register');
    Route::post('/register', [AuthController::class, 'register'])->middleware('throttle:register');

    Route::get('/auth/{provider}/redirect', [SocialAuthController::class, 'redirect'])
        ->whereIn('provider', ['google', 'discord'])->middleware('throttle:forms')->name('social.redirect');
    Route::get('/auth/{provider}/callback', [SocialAuthController::class, 'callback'])
        ->whereIn('provider', ['google', 'discord'])->middleware('throttle:forms')->name('social.callback');

    Route::get('/forgot-password', [PasswordResetController::class, 'showLinkForm'])->name('password.request');
    Route::post('/forgot-password', [PasswordResetController::class, 'sendLink'])->middleware('throttle:password')->name('password.email');
    Route::get('/reset-password/{token}', [PasswordResetController::class, 'showResetForm'])->name('password.reset');
    Route::post('/reset-password', [PasswordResetController::class, 'reset'])->middleware('throttle:password')->name('password.update');

    Route::get('/verify-email', [VerificationController::class, 'show'])->name('verification.notice');
    Route::post('/verify-email', [VerificationController::class, 'verify'])->middleware('throttle:verify')->name('verification.verify');
    Route::post('/verify-email/resend', [VerificationController::class, 'resend'])->middleware('throttle:password')->name('verification.resend');

    Route::get('/two-factor', [TwoFactorController::class, 'challenge'])->name('two-factor.challenge');
    Route::post('/two-factor', [TwoFactorController::class, 'verifyChallenge'])->middleware('throttle:verify')->name('two-factor.verify');
});

Route::post('/webhooks/{gateway}/{instance?}', [WebhookController::class, 'handle'])
    ->where('instance', '[0-9]+')
    ->withoutMiddleware([PreventRequestForgery::class])
    ->middleware('throttle:30,1')
    ->name('webhooks.handle');

Route::middleware('auth')->group(function () {
    Route::post('/logout', [AuthController::class, 'logout'])->name('logout');

    Route::get('/dashboard', [DashboardController::class, 'index'])->name('dashboard');
    Route::post('/announcements/{announcement}/dismiss', [HomeController::class, 'dismiss'])->middleware('throttle:forms')->name('announcements.dismiss');

    // Profile
    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.index');
    Route::put('/profile', [ProfileController::class, 'update'])->middleware('throttle:forms')->name('profile.update');
    Route::put('/profile/password', [ProfileController::class, 'updatePassword'])->middleware('throttle:forms')->name('profile.password');

    // Orders
    Route::get('/orders', [OrderController::class, 'index'])->name('orders.index');
    Route::get('/orders/{order}', [OrderController::class, 'show'])->name('orders.show');

    // Cart
    Route::get('/cart', [CartController::class, 'index'])->name('cart.index');
    Route::post('/cart/add/{product}', [CartController::class, 'add'])->name('cart.add');
    Route::delete('/cart/{index}', [CartController::class, 'remove'])->name('cart.remove');
    Route::post('/cart/coupon', [CartController::class, 'coupon'])->name('cart.coupon');

    // Checkout
    Route::get('/checkout', [CheckoutController::class, 'index'])->name('checkout.index');
    Route::post('/checkout', [CheckoutController::class, 'store'])->middleware('throttle:checkout')->name('checkout.store');
    Route::get('/checkout/success/{invoice}', [CheckoutController::class, 'success'])->middleware('throttle:checkout')->name('checkout.success');

    // Invoices
    Route::get('/invoices', [InvoiceController::class, 'index'])->name('invoices.index');
    Route::get('/invoices/export', [InvoiceController::class, 'export'])->name('invoices.export');
    Route::get('/invoices/{invoice}', [InvoiceController::class, 'show'])->name('invoices.show');
    Route::post('/invoices/{invoice}/pay', [InvoiceController::class, 'pay'])->middleware('throttle:checkout')->name('invoices.pay');
    Route::post('/invoices/{invoice}/manual-claim', [InvoiceController::class, 'claimManualPayment'])->middleware('throttle:forms')->name('invoices.manual-claim');
    Route::get('/invoices/{invoice}/pdf', [InvoiceController::class, 'pdf'])->name('invoices.pdf');

    // Services
    Route::get('/services', [ServiceController::class, 'index'])->name('services.index');
    Route::post('/services/{service}/rename', [ServiceController::class, 'rename'])->middleware('throttle:forms')->name('services.rename');
    Route::post('/services/{service}/transfer', [ServiceController::class, 'requestTransfer'])->middleware('throttle:forms')->name('services.transfer.request');
    Route::post('/services/{service}/transfer/cancel', [ServiceController::class, 'cancelTransfer'])->middleware('throttle:forms')->name('services.transfer.cancel');
    Route::get('/services/transfer/accept/{token}', [ServiceController::class, 'showTransferAccept'])->name('services.transfer.accept');
    Route::post('/services/transfer/accept/{token}', [ServiceController::class, 'acceptTransfer'])->middleware('throttle:forms')->name('services.transfer.accept.post');
    Route::get('/services/{service}', [ServiceController::class, 'show'])->name('services.show');
    Route::post('/services/{service}/renew', [ServiceController::class, 'renew'])->name('services.renew');
    Route::post('/services/{service}/cycle', [ServiceController::class, 'changeCycle'])->middleware('throttle:forms')->name('services.cycle');
    Route::post('/services/{service}/auto-renew', [ServiceController::class, 'toggleAutoRenew'])->middleware('throttle:forms')->name('services.auto-renew.toggle');
    Route::get('/services/{service}/upgrade', [ServiceController::class, 'upgradeForm'])->name('services.upgrade');
    Route::post('/services/{service}/upgrade', [ServiceController::class, 'upgrade'])->name('services.upgrade.store');
    Route::post('/services/{service}/power', [ServiceController::class, 'power'])->middleware('throttle:forms')->name('services.power');
    Route::post('/services/{service}/reinstall', [ServiceController::class, 'reinstall'])->middleware('throttle:forms')->name('services.reinstall');
    Route::get('/services/{service}/cancel', [ServiceController::class, 'cancelForm'])->name('services.cancel');
    Route::post('/services/{service}/cancel', [ServiceController::class, 'cancel'])->middleware('throttle:forms')->name('services.cancel.store');

    // Wallet
    Route::get('/wallet', [WalletController::class, 'index'])->name('wallet.index');
    Route::post('/wallet/topup', [WalletController::class, 'topup'])->middleware('throttle:checkout')->name('wallet.topup');
    Route::get('/wallet/cards', [WalletController::class, 'cards'])->name('wallet.cards');
    Route::post('/wallet/cards', [WalletController::class, 'saveCard'])->middleware('throttle:checkout')->name('wallet.cards.save');
    Route::post('/wallet/cards/{card}/default', [WalletController::class, 'makeDefaultCard'])->middleware('throttle:forms')->name('wallet.cards.default');
    Route::delete('/wallet/cards/{card}', [WalletController::class, 'destroyCard'])->middleware('throttle:forms')->name('wallet.cards.destroy');
    Route::post('/invoices/{invoice}/auto-renew', [WalletController::class, 'autoRenew'])->middleware('throttle:checkout')->name('invoices.auto-renew');
    Route::delete('/wallet/tokens/{tokenId}', [WalletController::class, 'destroyToken'])->middleware('throttle:forms')->name('wallet.tokens.destroy');

    // Security: 2FA + login history
    Route::get('/security', [SecurityController::class, 'index'])->name('security.index');
    Route::post('/security/logout-all', [SecurityController::class, 'logoutAll'])->middleware('throttle:forms')->name('security.logout-all');
    Route::post('/security/email', [SecurityController::class, 'updateEmail'])->middleware('throttle:forms')->name('security.email.update');
    Route::post('/security/sessions/{sessionId}/revoke', [SecurityController::class, 'revokeSession'])->middleware('throttle:forms')->name('security.sessions.revoke');
    Route::get('/security/2fa', [TwoFactorController::class, 'setup'])->name('two-factor.setup');
    Route::post('/security/2fa', [TwoFactorController::class, 'confirm'])->middleware('throttle:verify')->name('two-factor.confirm');
    Route::post('/security/2fa/disable', [TwoFactorController::class, 'disable'])->name('two-factor.disable');

    // Developers: outgoing webhooks
    Route::get('/developers', [DeveloperController::class, 'index'])->name('developers.index');
    Route::post('/developers/webhooks', [DeveloperController::class, 'storeEndpoint'])->middleware('throttle:forms')->name('developers.webhooks.store');
    Route::post('/developers/webhooks/{endpoint}/toggle', [DeveloperController::class, 'toggleEndpoint'])->name('developers.webhooks.toggle');
    Route::post('/developers/webhooks/{endpoint}/test', [DeveloperController::class, 'sendTest'])->middleware('throttle:forms')->name('developers.webhooks.test');
    Route::delete('/developers/webhooks/{endpoint}', [DeveloperController::class, 'destroyEndpoint'])->name('developers.webhooks.destroy');

    // Notification preferences
    Route::get('/notifications', [NotificationPreferenceController::class, 'index'])->name('notifications.index');
    Route::post('/notifications', [NotificationPreferenceController::class, 'update'])->middleware('throttle:forms')->name('notifications.update');
    Route::post('/notifications/channels', [NotificationPreferenceController::class, 'updateChannels'])->middleware('throttle:forms')->name('notifications.channels');
    Route::post('/notifications/read-all', [NotificationPreferenceController::class, 'markAllRead'])->name('notifications.read-all');
    Route::post('/notifications/{notification}/read', [NotificationPreferenceController::class, 'markRead'])->name('notifications.read');

    // Service sub-users / teams
    Route::post('/services/{service}/members', [ServiceMemberController::class, 'store'])->middleware('throttle:forms')->name('services.members.store');
    Route::delete('/services/{service}/members/{member}', [ServiceMemberController::class, 'destroy'])->name('services.members.destroy');

    // Tickets
    Route::get('/tickets', [TicketController::class, 'index'])->name('tickets.index');
    Route::get('/tickets/create', [TicketController::class, 'create'])->name('tickets.create');
    Route::post('/tickets', [TicketController::class, 'store'])->middleware('throttle:forms')->name('tickets.store');
    Route::get('/tickets/{ticket}', [TicketController::class, 'show'])->name('tickets.show');
    Route::get('/tickets/{ticket}/attachments/{attachment}', [TicketController::class, 'attachment'])->name('tickets.attachments.show');
    Route::post('/tickets/{ticket}/reply', [TicketController::class, 'reply'])->middleware('throttle:forms')->name('tickets.reply');
    Route::post('/tickets/{ticket}/close', [TicketController::class, 'close'])->middleware('throttle:forms')->name('tickets.close');
    Route::post('/tickets/{ticket}/reopen', [TicketController::class, 'reopen'])->middleware('throttle:forms')->name('tickets.reopen');
    Route::post('/tickets/{ticket}/rate', [TicketController::class, 'rate'])->middleware('throttle:forms')->name('tickets.rate');

    // API tokens (for Discord bots / external apps)
    Route::post('/api-tokens', function (Request $request) {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'abilities' => ['nullable', 'array'],
            'abilities.*' => ['string', 'in:invoices:read,services:read,services:reinstall'],
            'expires' => ['nullable', 'string', 'in:30days,90days,never'],
        ]);

        $expiresAt = match ($data['expires'] ?? 'never') {
            '30days' => now()->addDays(30),
            '90days' => now()->addDays(90),
            default => null,
        };

        $token = $request->user()->createToken(
            $request->string('name')->toString(),
            $data['abilities'] ?? ['invoices:read', 'services:read'],
            $expiresAt
        );

        // Sanctum Bearer tokens are "{id}|{token}" — the full plain text
        // must be shown or the copied credential cannot authenticate.
        return back()->with('api_token', $token->plainTextToken);
    })->middleware('throttle:forms')->name('api-tokens.store');

    // API clients (machine credentials owned by the signed-in user)
    Route::post('/api-clients', [ApiClientController::class, 'store'])->middleware('throttle:forms')->name('api-clients.store');
    Route::post('/api-clients/{client}/rotate', [ApiClientController::class, 'rotate'])->middleware('throttle:forms')->name('api-clients.rotate');
    Route::delete('/api-clients/{client}', [ApiClientController::class, 'destroy'])->middleware('throttle:forms')->name('api-clients.destroy');
});
