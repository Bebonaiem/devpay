<?php

namespace App\Providers;

use App\Models\CancellationRequest;
use App\Models\Invoice;
use App\Models\Product;
use App\Models\Service;
use App\Models\Ticket;
use App\Services\ExtensionManager;
use App\Services\MailConfigService;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\View;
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
        $this->adminBadges();
        $this->rateLimits();

        // Branded pagination (theme + admin share the same tokens).
        Paginator::defaultView('pagination.devliopay');
    }

    /**
     * Pending-action counts for the admin sidebar badges: tickets
     * awaiting a reply, cancellations awaiting a decision, manual
     * payment claims awaiting review, services still pending
     * provisioning, and active products with low tracked stock.
     */
    protected function adminBadges(): void
    {
        // Deferred until every provider has booted: resolving the view
        // factory here (before ThemeServiceProvider rewrites
        // view.paths) would freeze the finder on the default paths only.
        $this->app->booted(function () {
            View::composer('admin.layout', function ($view) {
                $badges = ['tickets' => 0, 'cancellations' => 0, 'invoices' => 0, 'services' => 0, 'failed_jobs' => 0, 'products' => 0];

                try {
                    $badges['tickets'] = Ticket::open()->count();
                    $badges['cancellations'] = CancellationRequest::query()->where('status', 'pending')->count();
                    $badges['invoices'] = Invoice::query()
                        ->whereIn('status', [Invoice::STATUS_PENDING, Invoice::STATUS_OVERDUE])
                        ->whereNotNull('meta->manual_claim')
                        ->count();
                    $badges['services'] = Service::query()->where('status', Service::STATUS_PENDING)->count();
                    $badges['failed_jobs'] = DB::table('failed_jobs')->count();
                    $badges['products'] = Product::query()
                        ->where('active', true)
                        ->whereNotNull('stock')
                        ->where('stock', '<=', 5)
                        ->count();
                } catch (\Throwable) {
                    // Database not migrated yet (fresh install) — no badges.
                }

                $view->with('adminBadges', $badges);
            });
        });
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
