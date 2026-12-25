@php($siteName = \App\Models\Setting::get('site.name', config('app.name')))
<footer class="site">
    <div class="wrap">
        <div class="cols foot-grid">
            <div class="brandcol">
                <a class="brand" href="{{ route('home') }}" style="margin-bottom:12px">
                    <span class="brand-mark" aria-hidden="true"><svg width="19" height="19" viewBox="0 0 32 32"><rect x="4" y="4" width="24" height="24" rx="6" fill="#ffb224"/><path d="M9 12h14M9 16h14M9 20h8" stroke="#241503" stroke-width="2.6" stroke-linecap="round"/></svg></span>
                    <span>{{ $siteName }}<small>{{ __('Game hosting') }}</small></span>
                </a>
                <p>{{ __('Pick a plan, pay with Stripe, your server starts automatically.') }}</p>
                <a class="status-line" href="{{ route('status') }}"><span class="led ok" aria-hidden="true"></span>@include('partials.icon', ['name' => 'monitor']) {{ __('Check system status') }}</a>
                <div class="foot-pay" aria-label="{{ __('We accept') }}">
                    <span class="foot-pay-label">{{ __('We accept') }}</span>
                    @include('partials.card-brand', ['brand' => 'visa'])
                    @include('partials.card-brand', ['brand' => 'mastercard'])
                    @include('partials.card-brand', ['brand' => 'amex'])
                </div>
            </div>
            <div>
                <h2>{{ __('Shop') }}</h2>
                <a href="{{ route('shop.index') }}">{{ __('Browse plans') }}</a>
                <a href="{{ route('status') }}">{{ __('Server status') }}</a>
                <a href="{{ route('cart.index') }}">{{ __('Cart') }}</a>
            </div>
            <div>
                <h2>{{ __('Account') }}</h2>
                <a href="{{ route('dashboard') }}">{{ __('Dashboard') }}</a>
                <a href="{{ route('services.index') }}">{{ __('My Services') }}</a>
                <a href="{{ route('invoices.index') }}">{{ __('Invoices') }}</a>
                <a href="{{ route('wallet.index') }}">{{ __('Wallet') }}</a>
            </div>
            <div>
                <h2>{{ __('Support') }}</h2>
                <a href="{{ route('tickets.create') }}">{{ __('New ticket') }}</a>
                <a href="{{ route('tickets.index') }}">{{ __('Support tickets') }}</a>
                <a href="{{ route('profile.index') }}">{{ __('Profile') }}</a>
                <a href="{{ route('security.index') }}">{{ __('Security') }}</a>
            </div>
        </div>

        <div class="footer-bar">
            <span>© {{ date('Y') }} {{ $siteName }}</span>
            <span class="sp" style="flex:1"></span>
            <span class="mono faint">{{ strtoupper(app()->getLocale()) }} · {{ \App\Models\Currency::resolveDisplayCode() }}</span>
        </div>
    </div>
</footer>
