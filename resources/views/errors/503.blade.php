<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}" dir="{{ \App\Support\Locales::isRtl(app()->getLocale()) ? 'rtl' : 'ltr' }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ __('Down for maintenance') }} — {{ \App\Models\Setting::get('site.name', config('app.name')) }}</title>
    <style>
        body { margin:0; min-height:100dvh; display:grid; place-items:center; background:#06080c; color:#eef1f7; font-family:"IBM Plex Sans Arabic","Segoe UI",Tahoma,sans-serif; padding:24px; box-sizing:border-box; }
        main { max-width:520px; text-align:center; }
        .mark { width:52px;height:52px;margin:0 auto 20px;border-radius:14px;background:linear-gradient(135deg,#ffcf5c,#f5a524 55%,#dd8f00);display:grid;place-items:center;font-weight:800;font-size:1.3rem;color:#221303; }
        h1 { font-size:1.6rem; margin:0 0 10px; }
        p { color:#9aa4b8; margin:0; line-height:1.7; }
    </style>
</head>
<body>
<main>
    <div class="mark" aria-hidden="true">{{ mb_substr((string) \App\Models\Setting::get('site.name', config('app.name', 'D')), 0, 1) }}</div>
    <h1>{{ __('Down for maintenance') }}</h1>
    <p>{{ __('We are making some improvements and will be back shortly.') }}</p>
</main>
</body>
</html>
