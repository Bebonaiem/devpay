<header class="topbar">
    <div class="wrap topbar-in">
        <a class="brand" href="{{ route('home') }}" aria-label="Devliopay">
            <span class="brand-mark" aria-hidden="true"><svg width="21" height="21" viewBox="0 0 32 32"><rect x="4" y="4" width="24" height="24" rx="6" fill="#ffb224"/><path d="M9 12h14M9 16h14M9 20h8" stroke="#241503" stroke-width="2.6" stroke-linecap="round"/></svg></span>
            <span>{{ \App\Models\Setting::get('site.name', config('app.name')) }}<small>Game hosting</small></span>
        </a>
        <button class="menu-btn" type="button" aria-label="{{ __('Menu') }}" aria-expanded="false">
            <span></span><span></span><span></span>
        </button>
        <nav class="navlinks" aria-label="Main">
            <a href="{{ route('shop.index') }}" class="{{ request()->routeIs('shop.*') ? 'on' : '' }}">{{ __('Shop') }}</a>
            <a href="{{ route('status') }}" class="{{ request()->routeIs('status') ? 'on' : '' }}">{{ __('Status') }}</a>
        </nav>
        <span class="sp"></span>
        <div class="top-actions">
            @include('partials.currency')
            <div class="dd dd-lang" data-lang>
                <button class="dd-btn lang-btn" type="button" aria-haspopup="true" aria-expanded="false" aria-label="{{ __('Language') }}">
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
                        <a role="menuitem" href="?lang={{ $code }}" class="{{ app()->getLocale() === $code ? 'on' : '' }}">
                            <span class="lang-code">{{ strtoupper($code) }}</span>
                            <span class="lang-name">{{ $meta['name'] }}</span>
                            @if(app()->getLocale() === $code)<span class="check" aria-hidden="true">@include('partials.icon', ['name' => 'check'])</span>@endif
                        </a>
                    @endforeach
                </div>
            </div>
            @auth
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
                            <small class="mono">{{ __('Wallet') }}: {{ \App\Services\BillingService::money((float) auth()->user()->balance) }}</small>
                        </div>
                        <a role="menuitem" href="{{ route('dashboard') }}">◈ {{ __('Dashboard') }}</a>
                        @if(auth()->user()->isStaff())
                            <a role="menuitem" href="{{ route('admin.dashboard') }}">@include('partials.icon', ['name' => 'gear']) {{ __('Admin') }}</a>
                        @endif
                        <form method="POST" action="{{ route('logout') }}">@csrf<button role="menuitem" type="submit" class="dd-logout">⏻ {{ __('Logout') }}</button></form>
                    </div>
                </div>
            @else
                <div class="auth-links">
                    <a class="login-link" href="{{ route('login') }}">{{ __('Login') }}</a>
                    <a class="btn sm" href="{{ route('register') }}" style="text-decoration:none">{{ __('Register') }}</a>
                </div>
            @endauth
        </div>
    </div>
</header>
