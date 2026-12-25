@extends('admin.layout')
@section('title', __('Developer docs'))
@section('content')
<div class="phead">
    <div>
        <div class="crumbs">Devliopay Ops / {{ __('System') }}</div>
        <h1>{{ __('Developer & contributor docs') }}</h1>
        <p class="sub">{{ __('How to build payment gateways, server drivers, lifecycle extensions, and storefront themes for Devliopay.') }}</p>
    </div>
    <div class="actions">
        <a class="btn secondary" href="{{ route('admin.extensions.index') }}">{{ __('Package Manager') }}</a>
    </div>
</div>

<div class="kpis">
    <div class="kpi brand"><div class="lbl">{{ __('Gateways') }}</div><div class="val">{{ $counts['gateways'] }}</div></div>
    <div class="kpi ok"><div class="lbl">{{ __('Server drivers') }}</div><div class="val">{{ $counts['servers'] }}</div></div>
    <div class="kpi"><div class="lbl">{{ __('Extensions') }}</div><div class="val">{{ $counts['extensions'] }}</div></div>
    <div class="kpi"><div class="lbl">{{ __('Themes') }}</div><div class="val">{{ $counts['themes'] }}</div></div>
</div>

<div class="card">
    <h2>{{ __('Quick scaffold command') }}</h2>
    <pre class="mono" style="background:rgba(0,0,0,.35);padding:14px;border-radius:10px;overflow-x:auto">php artisan extension:create MyGateway gateway
php artisan extension:create MyPanel server
php artisan extension:create MyAddon other</pre>
    <p class="mut" style="margin:8px 0 0">{{ __('Zip the generated folder and upload it in Extensions — Devliopay auto-detects the type and lets you install or delete it before activation.') }}</p>
</div>

<div class="grid2">
    <div class="card">
        <h2>{{ __('Payment gateway structure') }}</h2>
        <p class="mut">{{ __('Implements App\\Contracts\\PaymentGateway inside gateways/{Name}/.') }}</p>
        <pre class="mono" style="background:rgba(0,0,0,.35);padding:12px;border-radius:10px;font-size:.8rem;overflow-x:auto">gateways/MyPay/
  config.json   (slug, name, version, author, class, fields[])
  Gateway.php   (or MyPay.php)</pre>
    </div>
    <div class="card">
        <h2>{{ __('Server driver structure') }}</h2>
        <p class="mut">{{ __('Implements App\\Contracts\\GameServer inside Servers/{Name}/.') }}</p>
        <pre class="mono" style="background:rgba(0,0,0,.35);padding:12px;border-radius:10px;font-size:.8rem;overflow-x:auto">Servers/MyPanel/
  config.json   (slug, name, version, author, class, fields[])
  Server.php    (or MyPanel.php)</pre>
    </div>
</div>

<div class="grid2">
    <div class="card">
        <h2>{{ __('Extension structure') }}</h2>
        <p class="mut">{{ __('Extends App\\Classes\\Extension\\Extension inside extensions/Others/{Name}/.') }}</p>
        <pre class="mono" style="background:rgba(0,0,0,.35);padding:12px;border-radius:10px;font-size:.8rem;overflow-x:auto">extensions/Others/MyAddon/
  config.json
  MyAddon.php   (boot(), installed(), upgraded(), uninstalled())</pre>
    </div>
    <div class="card">
        <h2>{{ __('Theme structure') }}</h2>
        <p class="mut">{{ __('Drop into themes/{slug}/ — views override resources/views automatically.') }}</p>
        <pre class="mono" style="background:rgba(0,0,0,.35);padding:12px;border-radius:10px;font-size:.8rem;overflow-x:auto">themes/my-theme/
  theme.json    (name, version, author)
  assets/css/app.css
  views/        (Blade templates)</pre>
    </div>
</div>
@endsection
