@php($siteName = \App\Models\Setting::get('site.name', config('app.name')))
<header class="topbar">
    <div class="wrap topbar-in">
        <a class="brand" href="{{ route('home') }}">
            <span class="brand-mark" aria-hidden="true"><svg width="21" height="21" viewBox="0 0 32 32"><rect x="4" y="4" width="24" height="24" rx="6" fill="#ffb224"/><path d="M9 12h14M9 16h14M9 20h8" stroke="#241503" stroke-width="2.6" stroke-linecap="round"/></svg></span>
            <span>{{ $siteName }}<small>{{ __('Game hosting') }}</small></span>
        </a>

        <nav class="navlinks" aria-label="{{ __('Menu') }}">
            <a href="{{ route('shop.index') }}" class="{{ request()->routeIs('shop.*') ? 'on' : '' }}" @if(request()->routeIs('shop.*')) aria-current="page" @endif>{{ __('Shop') }}</a>
            <a href="{{ route('status') }}" class="{{ request()->routeIs('status') ? 'on' : '' }}" @if(request()->routeIs('status')) aria-current="page" @endif>{{ __('Status') }}</a>
        </nav>

        <span class="sp top-inner-sp"></span>

        <div class="top-actions">
            <a class="cart-btn" href="{{ route('cart.index') }}" aria-label="{{ __('Cart') }} ({{ $cartCount ?? 0 }})" title="{{ __('Cart') }}">
                @include('partials.icon', ['name' => 'basket'])
                @if(($cartCount ?? 0) > 0)<span class="cart-count">{{ $cartCount }}</span>@endif
            </a>

            @include('partials.currency')

            <div class="dd dd-lang" data-lang>
                <button class="dd-btn lang-btn" type="button" aria-haspopup="true" aria-expanded="false" aria-label="{{ __('Language') }}: {{ strtoupper(app()->getLocale()) }} {{ \App\Support\Locales::all()[app()->getLocale()]['name'] ?? '' }}">
                    <span class="dd-ico" aria-hidden="true">@include('partials.icon', ['name' => 'globe'])</span>
                    <span class="dd-text">
                        <span class="dd-code">{{ strtoupper(app()->getLocale()) }}</span>
                        <span class="who">{{ \App\Support\Locales::all()[app()->getLocale()]['name'] ?? app()->getLocale() }}</span>
                    </span>
                    <span class="chev" aria-hidden="true">@include('partials.icon', ['name' => 'chev'])</span>
                </button>
                <div class="dd-menu lang-menu" role="menu" hidden>
                    <p class="dd-label">{{ __('Language') }}</p>
                    @foreach(\App\Support\Locales::all() as $code => $meta)
                        <a role="menuitem" href="{{ request()->fullUrlWithQuery(['lang' => $code]) }}" class="{{ app()->getLocale() === $code ? 'on' : '' }}">
                            <span class="lang-code">{{ strtoupper($code) }}</span>
                            <span class="lang-name">{{ $meta['name'] }}</span>
                            @if(app()->getLocale() === $code)<span class="check" aria-hidden="true">@include('partials.icon', ['name' => 'check'])</span>@endif
                        </a>
                    @endforeach
                </div>
            </div>

            @auth
                @php($bellUnread = auth()->user()->inAppNotifications()->whereNull('read_at')->count())
                <a class="cart-btn" href="{{ route('notifications.index') }}#inbox" aria-label="{{ __('Notifications') }} ({{ $bellUnread }})" title="{{ __('Notifications') }}">
                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M6 8a6 6 0 0 1 12 0c0 7 3 9 3 9H3s3-2 3-9"/><path d="M10.3 21a1.94 1.94 0 0 0 3.4 0"/></svg>
                    @if($bellUnread > 0)<span class="cart-count">{{ $bellUnread > 99 ? '99+' : $bellUnread }}</span>@endif
                </a>
                <div class="dd" data-profile>
                    <button class="dd-btn" type="button" aria-haspopup="true" aria-expanded="false">
                        <span class="avatar" aria-hidden="true">{{ mb_substr(auth()->user()->name, 0, 1) }}</span>
                        <span class="who">{{ auth()->user()->name }}</span>
                        <span class="chev" aria-hidden="true">@include('partials.icon', ['name' => 'chev'])</span>
                    </button>
                    <div class="dd-menu" role="menu" hidden>
                        <div class="dd-head">
                            <strong>{{ auth()->user()->name }}</strong>
                            <small class="mut">{{ auth()->user()->email }}</small>
                            <small class="mono">{{ __('Wallet') }}: {{ \App\Services\BillingService::moneyIn((float) auth()->user()->walletBalanceIn(\App\Models\Currency::resolveDisplayCode()), \App\Models\Currency::resolveDisplayCode()) }}</small>
                        </div>
                        <a role="menuitem" href="{{ route('dashboard') }}">@include('partials.icon', ['name' => 'home']) {{ __('Dashboard') }}</a>
                        <a role="menuitem" href="{{ route('services.index') }}">@include('partials.icon', ['name' => 'server']) {{ __('My Services') }}</a>
                        <a role="menuitem" href="{{ route('invoices.index') }}">@include('partials.icon', ['name' => 'card']) {{ __('Invoices') }}</a>
                        <a role="menuitem" href="{{ route('wallet.index') }}">@include('partials.icon', ['name' => 'wallet']) {{ __('Wallet') }}</a>
                        @if(auth()->user()->isStaff())
                            <a role="menuitem" href="{{ route('admin.dashboard') }}">@include('partials.icon', ['name' => 'gear']) {{ __('Admin') }}</a>
                        @endif
                        <form method="POST" action="{{ route('logout') }}">@csrf<button role="menuitem" type="submit" class="dd-logout">@include('partials.icon', ['name' => 'power']) {{ __('Logout') }}</button></form>
                    </div>
                </div>
            @else
                <div class="auth-links">
                    <a class="login-link" href="{{ route('login') }}">{{ __('Login') }}</a>
                    <a class="btn sm" href="{{ route('register') }}" style="text-decoration:none">{{ __('Register') }}</a>
                </div>
            @endauth

            <button class="menu-btn" type="button" aria-label="{{ __('Menu') }}" aria-expanded="false" aria-controls="mnav" data-mnav-open>
                <span></span><span></span><span></span>
            </button>
        </div>
    </div>
</header>

@include('partials.drawer')
