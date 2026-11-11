@php($r = request()->route()->getName() ?? '')
<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}" dir="{{ app()->getLocale() === 'ar' ? 'rtl' : 'ltr' }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ \App\Models\Setting::get('site.name', config('app.name')) }} — @yield('title')</title>
    <link rel="icon" href="data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 32 32'%3E%3Crect x='4' y='4' width='24' height='24' rx='4' fill='%23f5a524'/%3E%3Crect x='9' y='9' width='14' height='4' fill='%23201304'/%3E%3Crect x='9' y='15' width='14' height='4' fill='%23201304'/%3E%3Ccircle cx='23' cy='23' r='2.4' fill='%23201304'/%3E%3C/svg%3E">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=IBM+Plex+Mono:wght@400;500;600&family=IBM+Plex+Sans+Arabic:wght@400;500;600;700&display=swap">
    <link rel="stylesheet" href="{{ $theme->asset('css/app.css') }}">
    <noscript><style>[data-reveal] { opacity: 1 !important; transform: none !important; }</style></noscript>
</head>
<body>
@include('partials.topbar')

<div class="wrap acc">
    <aside class="accside" aria-label="Account">
        <div class="acc-user">
            <span class="avatar avatar-lg" aria-hidden="true">{{ mb_substr(auth()->user()->name, 0, 1) }}</span>
            <div>
                <strong>{{ auth()->user()->name }}</strong>
                <small class="mut">{{ auth()->user()->email }}</small>
                <span class="wallet-pill">◈ {{ \App\Services\BillingService::money((float) auth()->user()->balance) }}</span>
            </div>
        </div>
        <nav>
            <div class="acc-sec">{{ __('Overview') }}</div>
            <a class="acc-link {{ $r === 'dashboard' ? 'on' : '' }}" href="{{ route('dashboard') }}">◈ {{ __('Dashboard') }}</a>
            <div class="acc-sec">{{ __('Services') }}</div>
            <a class="acc-link {{ request()->routeIs('services.*') ? 'on' : '' }}" href="{{ route('services.index') }}">{{ __('My Services') }}</a>
            <div class="acc-sec">{{ __('Billing') }}</div>
            <a class="acc-link {{ request()->routeIs('invoices.*') ? 'on' : '' }}" href="{{ route('invoices.index') }}">{{ __('Invoices') }}</a>
            <a class="acc-link {{ request()->routeIs('wallet.index') ? 'on' : '' }}" href="{{ route('wallet.index') }}">{{ __('Wallet') }}</a>
            <a class="acc-link {{ request()->routeIs('wallet.cards') ? 'on' : '' }}" href="{{ route('wallet.cards') }}">{{ __('Saved cards') }}</a>
            <a class="acc-link {{ request()->routeIs('security.*', 'two-factor.*') ? 'on' : '' }}" href="{{ route('security.index') }}">{{ __('Security') }}</a>
            <a class="acc-link {{ request()->routeIs('developers.*') ? 'on' : '' }}" href="{{ route('developers.index') }}">{{ __('Developers') }}</a>
            <a class="acc-link {{ request()->routeIs('notifications.*') ? 'on' : '' }}" href="{{ route('notifications.index') }}">{{ __('Notifications') }}</a>
            <div class="acc-sec">{{ __('Support') }}</div>
            <a class="acc-link {{ request()->routeIs('tickets.index', 'tickets.show') ? 'on' : '' }}" href="{{ route('tickets.index') }}">{{ __('Support tickets') }}</a>
            <a class="acc-link {{ $r === 'tickets.create' ? 'on' : '' }}" href="{{ route('tickets.create') }}">+ {{ __('New ticket') }}</a>
            <div class="acc-sec">{{ __('Store') }}</div>
            <a class="acc-link" href="{{ route('shop.index') }}">← {{ __('Shop') }}</a>
        </nav>
    </aside>
    <div class="accmain">
        @if(session('status'))
            <div class="notice success">{{ session('status') }}</div>
        @endif
        @if(session('api_token'))
            <div class="notice info">API Token: <code class="addr">{{ session('api_token') }}</code> — {{ __('Save it now, it will not be shown again.') }}</div>
        @endif
        @if($errors->any())
            <div class="notice error">{{ $errors->first() }}</div>
        @endif

        @yield('content')
    </div>
</div>

@include('partials.footer')
@include('partials.scripts')
</body>
</html>
