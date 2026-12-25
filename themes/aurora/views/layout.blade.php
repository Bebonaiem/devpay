@php($siteName = \App\Models\Setting::get('site.name', config('app.name')))
<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}" dir="{{ \App\Support\Locales::isRtl(app()->getLocale()) ? 'rtl' : 'ltr' }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="theme-color" content="#f6f7fc">
    <meta name="description" content="{{ \App\Models\Setting::get('site.meta_description', __('Game servers in minutes').' — '.$siteName) }}">
    @php($pageTitle = trim($__env->yieldContent('title')))
    @php($brandTitle = \App\Models\Setting::get('site.meta_title') ?: $siteName)
    @php($fullTitle = $pageTitle !== '' && $pageTitle !== $brandTitle && !str_starts_with($pageTitle, $brandTitle.' - ') && !str_starts_with($pageTitle, $brandTitle.' — ') ? $brandTitle.' - '.$pageTitle : ($pageTitle !== '' ? $pageTitle : $brandTitle))
    <title>{{ $fullTitle }}</title>
    <link rel="icon" href="data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 32 32'%3E%3Crect x='4' y='4' width='24' height='24' rx='6' fill='%23ffb224'/%3E%3Cpath d='M9 12h14M9 16h14M9 20h8' stroke='%23241503' stroke-width='2.6' stroke-linecap='round'/%3E%3C/svg%3E">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=IBM+Plex+Mono:wght@400;500;600&family=IBM+Plex+Sans+Arabic:wght@400;500;600;700&display=swap">
    <link rel="stylesheet" href="{{ $theme->asset('css/app.css') }}">
    @stack('head')
    <noscript><style>[data-reveal] { opacity: 1 !important; transform: none !important; }</style></noscript>
</head>
<body>
<a class="skip-link" href="#main">{{ __('Skip to content') }}</a>
@include('partials.topbar')

@if(session('status'))
    <div class="toasts" aria-live="polite" aria-atomic="true">
        <div class="toast success" data-toast data-autohide="6500" role="status">
            <span class="eico">@include('partials.icon', ['name' => 'check-circle'])</span>
            <div class="t-body"><div class="t-msg">{{ session('status') }}</div></div>
            <button class="t-close" type="button" data-toast-close aria-label="{{ __('Close') }}">&times;</button>
        </div>
    </div>
@endif

<main class="wrap page" id="main" tabindex="-1">
    @if(session('api_token'))
        <div class="notice info mt-16" role="status">
            <span class="eico">@include('partials.icon', ['name' => 'key'])</span>
            <div>
                <strong>{{ __('API Token') }}:</strong>
                <code class="addr mono">{{ session('api_token') }}</code>
                <div class="small mut mt-8">{{ __('Save it now, it will not be shown again.') }}</div>
            </div>
        </div>
    @endif
    @if(session('api_client'))
        <div class="notice info mt-16" role="status">
            <span class="eico">@include('partials.icon', ['name' => 'key'])</span>
            <div>
                <strong>{{ __('API Client') }}:</strong>
                <code class="addr mono">{{ session('api_client.secret') }}</code>
                <div class="small mut mt-8">{{ __('Client ID') }}: <span class="mono">{{ session('api_client.client_id') }}</span> · {{ __('Save it now, it will not be shown again.') }}</div>
            </div>
        </div>
    @endif
    @if($errors->any())
        <div class="notice error mt-16" role="alert">
            <span class="eico">@include('partials.icon', ['name' => 'alert'])</span>
            <div>{{ $errors->first() }}</div>
        </div>
    @endif

    @yield('content')
</main>

@include('partials.footer')
@include('partials.confirm-dialog')
@include('partials.scripts')
</body>
</html>
