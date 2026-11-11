<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}" dir="{{ app()->getLocale() === 'ar' ? 'rtl' : 'ltr' }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="description" content="{{ \App\Models\Setting::get('site.meta_description', __('Game servers in minutes').' — '.\App\Models\Setting::get('site.name', config('app.name'))) }}">
    <title>{{ \App\Models\Setting::get('site.meta_title') ?: \App\Models\Setting::get('site.name', config('app.name')).' — '.trim($__env->yieldContent('title')) }}</title>
    <link rel="icon" href="data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 32 32'%3E%3Crect x='4' y='4' width='24' height='24' rx='6' fill='%23ffb224'/%3E%3Cpath d='M9 12h14M9 16h14M9 20h8' stroke='%23241503' stroke-width='2.6' stroke-linecap='round'/%3E%3C/svg%3E">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=IBM+Plex+Mono:wght@400;500;600&family=IBM+Plex+Sans+Arabic:wght@400;500;600;700&display=swap">
    <link rel="stylesheet" href="{{ $theme->asset('css/app.css') }}">
    <noscript><style>[data-reveal] { opacity: 1 !important; transform: none !important; }</style></noscript>
</head>
<body>
@include('partials.topbar')

<main class="wrap page">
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
</main>

@include('partials.footer')
@include('partials.scripts')
</body>
</html>
