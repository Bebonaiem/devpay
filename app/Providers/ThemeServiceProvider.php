<?php

namespace App\Providers;

use App\Http\Controllers\CartController;
use App\Services\ThemeService;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;

class ThemeServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(ThemeService::class);
    }

    public function boot(): void
    {
        $themes = app(ThemeService::class);
        $active = $themes->active();

        // View resolution order: active theme → default theme → core views.
        config()->set('view.paths', array_filter([
            base_path("themes/{$active}/views"),
            base_path('themes/'.ThemeService::FALLBACK.'/views'),
            resource_path('views'),
        ]));

        View::share('theme', $themes);
        View::share('themeSlug', $active);

        // Cart badge in the top bar and the mobile drawer.
        View::composer(['partials.topbar', 'partials.drawer'], function ($view): void {
            $view->with('cartCount', count(CartController::cart()));
        });
    }
}
