<footer class="site">
    <div class="wrap cols">
        <div class="brandcol">
            <h4>{{ \App\Models\Setting::get('site.name', config('app.name')) }}</h4>
            <p>{{ __('Pick a plan, pay with Stripe, your server starts automatically.') }}</p>
            <span class="status-line"><span class="led ok"></span>{{ __('All systems nominal.') }}</span>
        </div>
        <div>
            <h4>{{ __('Shop') }}</h4>
            <a href="{{ route('shop.index') }}">{{ __('Browse plans') }}</a>
            <a href="{{ route('status') }}">{{ __('Server status') }}</a>
        </div>
        <div>
            <h4>{{ __('Account') }}</h4>
            <a href="{{ route('dashboard') }}">{{ __('Dashboard') }}</a>
            <a href="{{ route('wallet.index') }}">{{ __('Wallet') }}</a>
            <a href="{{ route('wallet.cards') }}">{{ __('Saved cards') }}</a>
        </div>
        <div>
            <h4>{{ __('Support') }}</h4>
            <a href="{{ route('tickets.create') }}">{{ __('New ticket') }}</a>
            <a href="{{ route('tickets.index') }}">{{ __('Support tickets') }}</a>
        </div>
    </div>
    <div class="wrap footer-bar">
        <span>© {{ date('Y') }} {{ \App\Models\Setting::get('site.name', config('app.name')) }}</span>
        <span class="sp"></span>
        <span class="mono">{{ strtoupper(app()->getLocale()) }} · {{ \App\Models\Currency::resolveDisplayCode() }}</span>
    </div>
</footer>
