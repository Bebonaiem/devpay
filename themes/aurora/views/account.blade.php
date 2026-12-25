@extends('layout')

@php($r = request()->route()?->getName() ?? '')

@section('content')
<div class="wrap acc">
    <aside class="accside" aria-label="{{ __('Account') }}">
        <div class="acc-user">
            <span class="avatar avatar-lg" aria-hidden="true">{{ mb_substr(auth()->user()->name, 0, 1) }}</span>
            <div>
                <strong>{{ auth()->user()->name }}</strong>
                <small class="mut">{{ auth()->user()->email }}</small>
                <a class="wallet-pill" href="{{ route('wallet.index') }}" style="text-decoration:none">
                    @include('partials.icon', ['name' => 'wallet'])
                    <span class="mono">{{ \App\Services\BillingService::moneyIn((float) auth()->user()->walletBalanceIn(\App\Models\Currency::resolveDisplayCode()), \App\Models\Currency::resolveDisplayCode()) }}</span>
                </a>
            </div>
        </div>
        <nav>
            <div class="acc-sec">{{ __('Overview') }}</div>
            <a class="acc-link {{ $r === 'dashboard' ? 'on' : '' }}" href="{{ route('dashboard') }}">@include('partials.icon', ['name' => 'home']) {{ __('Dashboard') }}</a>
            <a class="acc-link {{ request()->routeIs('services.*') ? 'on' : '' }}" href="{{ route('services.index') }}">@include('partials.icon', ['name' => 'server']) {{ __('My Services') }}</a>
            <div class="acc-sec">{{ __('Billing') }}</div>
            <a class="acc-link {{ request()->routeIs('orders.*') ? 'on' : '' }} hide-sm" href="{{ route('orders.index') }}">@include('partials.icon', ['name' => 'basket']) {{ __('Orders') }}</a>
            <a class="acc-link {{ request()->routeIs('invoices.*') ? 'on' : '' }}" href="{{ route('invoices.index') }}">@include('partials.icon', ['name' => 'card']) {{ __('Invoices') }}</a>
            <a class="acc-link {{ request()->routeIs('wallet.index') ? 'on' : '' }}" href="{{ route('wallet.index') }}">@include('partials.icon', ['name' => 'wallet']) {{ __('Wallet') }}</a>
            <a class="acc-link {{ request()->routeIs('wallet.cards') ? 'on' : '' }} hide-sm" href="{{ route('wallet.cards') }}">@include('partials.icon', ['name' => 'card']) {{ __('Saved cards') }}</a>
            <div class="acc-sec">{{ __('Account') }}</div>
            <a class="acc-link {{ request()->routeIs('profile.*') ? 'on' : '' }} hide-sm" href="{{ route('profile.index') }}">@include('partials.icon', ['name' => 'user']) {{ __('Profile') }}</a>
            <a class="acc-link {{ request()->routeIs('security.*', 'two-factor.*') ? 'on' : '' }} hide-sm" href="{{ route('security.index') }}">@include('partials.icon', ['name' => 'shield']) {{ __('Security') }}</a>
            <a class="acc-link {{ request()->routeIs('developers.*') ? 'on' : '' }} hide-sm" href="{{ route('developers.index') }}">@include('partials.icon', ['name' => 'code']) {{ __('Developers') }}</a>
            <a class="acc-link {{ request()->routeIs('notifications.*') ? 'on' : '' }} hide-sm" href="{{ route('notifications.index') }}">@include('partials.icon', ['name' => 'bell']) {{ __('Notifications') }}</a>
            <div class="acc-sec">{{ __('Support') }}</div>
            <a class="acc-link {{ request()->routeIs('tickets.index', 'tickets.show') ? 'on' : '' }}" href="{{ route('tickets.index') }}">@include('partials.icon', ['name' => 'ticket']) {{ __('Support tickets') }}</a>
            <a class="acc-link {{ $r === 'tickets.create' ? 'on' : '' }} hide-sm" href="{{ route('tickets.create') }}">@include('partials.icon', ['name' => 'plus']) {{ __('New ticket') }}</a>
            <div class="acc-sec">{{ __('Store') }}</div>
            <a class="acc-link hide-sm" href="{{ route('shop.index') }}">@include('partials.icon', ['name' => 'basket']) {{ __('Browse plans') }}</a>
        </nav>
    </aside>

    <main class="accmain">
        @yield('acc')
    </main>
</div>
@endsection
