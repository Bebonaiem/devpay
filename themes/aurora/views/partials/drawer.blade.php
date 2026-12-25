@php($r = request()->route()?->getName() ?? '')
<div class="mnav-backdrop" data-mnav-close hidden></div>
<aside class="mnav" id="mnav" aria-label="{{ __('Menu') }}" aria-hidden="true" inert>
    <div class="mnav-head">
        <a class="brand" href="{{ route('home') }}">
            <span class="brand-mark" aria-hidden="true"><svg width="19" height="19" viewBox="0 0 32 32"><rect x="4" y="4" width="24" height="24" rx="6" fill="#ffb224"/><path d="M9 12h14M9 16h14M9 20h8" stroke="#241503" stroke-width="2.6" stroke-linecap="round"/></svg></span>
            <span>{{ \App\Models\Setting::get('site.name', config('app.name')) }}</span>
        </a>
        <button class="mclose" type="button" data-mnav-close aria-label="{{ __('Close') }}">@include('partials.icon', ['name' => 'x'])</button>
    </div>

    <div class="mnav-body">
        <div class="mnav-sec">{{ __('Shop') }}</div>
        <a href="{{ route('shop.index') }}" class="{{ request()->routeIs('shop.*') ? 'on' : '' }}">@include('partials.icon', ['name' => 'basket']) {{ __('Browse plans') }}</a>
        <a href="{{ route('cart.index') }}" class="{{ request()->routeIs('cart.*', 'checkout.*') ? 'on' : '' }}">@include('partials.icon', ['name' => 'cart']) {{ __('Cart') }} @if(($cartCount ?? 0) > 0)<span class="pill sm warn" style="margin-inline-start:auto">{{ $cartCount }}</span>@endif</a>
        <a href="{{ route('status') }}" class="{{ request()->routeIs('status') ? 'on' : '' }}">@include('partials.icon', ['name' => 'monitor']) {{ __('Status') }}</a>

        @auth
            <div class="mnav-sec">{{ __('Account') }}</div>
            <a href="{{ route('dashboard') }}" class="{{ $r === 'dashboard' ? 'on' : '' }}">@include('partials.icon', ['name' => 'home']) {{ __('Dashboard') }}</a>
            <a href="{{ route('services.index') }}" class="{{ request()->routeIs('services.*') ? 'on' : '' }}">@include('partials.icon', ['name' => 'server']) {{ __('My Services') }}</a>
            <a href="{{ route('invoices.index') }}" class="{{ request()->routeIs('invoices.*') ? 'on' : '' }}">@include('partials.icon', ['name' => 'card']) {{ __('Invoices') }}</a>
            <a href="{{ route('wallet.index') }}" class="{{ request()->routeIs('wallet.*') ? 'on' : '' }}">@include('partials.icon', ['name' => 'wallet']) {{ __('Wallet') }}</a>
            <a href="{{ route('tickets.index') }}" class="{{ request()->routeIs('tickets.*') ? 'on' : '' }}">@include('partials.icon', ['name' => 'ticket']) {{ __('Support tickets') }}</a>
            <a href="{{ route('profile.index') }}" class="{{ request()->routeIs('profile.*') ? 'on' : '' }}">@include('partials.icon', ['name' => 'user']) {{ __('Profile') }}</a>
            <a href="{{ route('security.index') }}" class="{{ request()->routeIs('security.*', 'two-factor.*') ? 'on' : '' }}">@include('partials.icon', ['name' => 'shield']) {{ __('Security') }}</a>
            @if(auth()->user()->isStaff())
                <a href="{{ route('admin.dashboard') }}">@include('partials.icon', ['name' => 'gear']) {{ __('Admin') }}</a>
            @endif
        @else
            <div class="mnav-sec">{{ __('Account') }}</div>
            <a href="{{ route('login') }}">@include('partials.icon', ['name' => 'user']) {{ __('Login') }}</a>
            <a href="{{ route('register') }}">@include('partials.icon', ['name' => 'spark']) {{ __('Register') }}</a>
        @endauth

        <div class="mnav-sec">{{ __('Language') }}</div>
        @foreach(\App\Support\Locales::all() as $code => $meta)
            <a href="{{ request()->fullUrlWithQuery(['lang' => $code]) }}" class="{{ app()->getLocale() === $code ? 'on' : '' }}" hreflang="{{ $code }}">
                @include('partials.icon', ['name' => 'globe']) {{ $meta['name'] }}
                @if(app()->getLocale() === $code)<span class="pill sm ok" style="margin-inline-start:auto">{{ strtoupper($code) }}</span>@endif
            </a>
        @endforeach

        <div class="mnav-sec">{{ __('Currency') }}</div>
        @foreach(\App\Models\Currency::query()->where('active', true)->orderBy('code')->get() as $c)
            <a href="{{ route('currency.switch', $c->code) }}" class="{{ \App\Models\Currency::resolveDisplayCode() === $c->code ? 'on' : '' }}">
                @include('partials.icon', ['name' => 'wallet']) {{ $c->code }} · {{ $c->name }}
                @if(\App\Models\Currency::resolveDisplayCode() === $c->code)<span class="pill sm ok" style="margin-inline-start:auto">{{ $c->code }}</span>@endif
            </a>
        @endforeach
    </div>

    @auth
        <div class="mnav-foot">
            <form method="POST" action="{{ route('logout') }}">@csrf
                <button class="btn ghost block" type="submit">@include('partials.icon', ['name' => 'power']) {{ __('Logout') }}</button>
            </form>
        </div>
    @else
        <div class="mnav-foot">
            <a class="btn block" href="{{ route('register') }}">{{ __('Register') }}</a>
        </div>
    @endauth
</aside>
