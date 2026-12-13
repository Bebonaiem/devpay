<?php

namespace App\Providers;

use App\Services\ExtensionManager;
use App\Services\MailConfigService;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        MailConfigService::apply();
        app(ExtensionManager::class)->bootEnabled();
        $this->rateLimits();

        // Branded pagination (theme + admin share the same tokens).
        Paginator::defaultView('pagination.devliopay');
    }

    /**
     * Named throttle buckets. Keys combine the actor + IP so one abuser
     * never blocks everyone else.
     */
    protected function rateLimits(): void
    {
        // Login: 5 tries/min per email+IP (brute-force protection).
        RateLimiter::for('login', fn (Request $r) => Limit::perMinute(5)
            ->by(strtolower((string) $r->input('email', '')).'|'.$r->ip()));

        // Registration: 10/hour per IP (fake-account farming).
        RateLimiter::for('register', fn (Request $r) => Limit::perHour(10)->by($r->ip()));

        // Outbound emails: password resets (spam/abuse).
        RateLimiter::for('password', fn (Request $r) => Limit::perMinute(5)->by($r->ip()));

        // 6-digit code guessing: 10/min per email+IP.
        RateLimiter::for('verify', fn (Request $r) => Limit::perMinute(10)
            ->by(strtolower((string) $r->input('email', '')).'|'.$r->ip()));

        // Money actions: invoices, top-ups, saved-card charges.
        RateLimiter::for('checkout', fn (Request $r) => Limit::perMinute(20)
            ->by(($r->user()?->id ?? 'guest').'|'.$r->ip()));

        // Writable forms: tickets, tokens, reinstalls.
        RateLimiter::for('forms', fn (Request $r) => Limit::perMinute(30)
            ->by(($r->user()?->id ?? 'guest').'|'.$r->ip()));

        // Admin panel: generous, per staff account.
        RateLimiter::for('admin', fn (Request $r) => Limit::perMinute(180)
            ->by($r->user()?->id ?? $r->ip()));

        // External REST API: per token.
        RateLimiter::for('api', fn (Request $r) => Limit::perMinute(60)
            ->by($r->user()?->currentAccessToken()?->id ?? $r->ip()));
    }
}
