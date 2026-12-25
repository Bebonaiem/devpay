@extends('admin.layout')
@section('title', __('Settings'))
@section('content')
<div class="phead">
    <div>
        <div class="crumbs">Devliopay Ops / {{ __('System') }}</div>
        <h1>{{ __('Settings') }}</h1>
        <p class="sub">{{ __('Store identity, money rules, notifications, and mail — one save applies everywhere.') }}</p>
    </div>
</div>
<div class="set-tabs" role="tablist" aria-label="{{ __('Settings sections') }}">
    <button type="button" role="tab" data-set-tab="general" aria-selected="true">{{ __('General') }}</button>
    <button type="button" role="tab" data-set-tab="company" aria-selected="false" tabindex="-1">{{ __('Company') }}</button>
    <button type="button" role="tab" data-set-tab="security" aria-selected="false" tabindex="-1">{{ __('Security') }}</button>
    <button type="button" role="tab" data-set-tab="notifications" aria-selected="false" tabindex="-1">{{ __('Notifications') }}</button>
    <button type="button" role="tab" data-set-tab="email" aria-selected="false" tabindex="-1">{{ __('Email') }}</button>
    <button type="button" role="tab" data-set-tab="languages" aria-selected="false" tabindex="-1">{{ __('Languages') }}</button>
    <button type="button" role="tab" data-set-tab="currencies" aria-selected="false" tabindex="-1">{{ __('Currencies') }}</button>
    <button type="button" role="tab" data-set-tab="taxes" aria-selected="false" tabindex="-1">{{ __('Tax rules') }}</button>
    <button type="button" role="tab" data-set-tab="social" aria-selected="false" tabindex="-1">{{ __('Social login') }}</button>
</div>
<form method="POST" action="{{ route('admin.settings.update') }}" id="settings-form">
@csrf @method('PUT')
<div class="grid2">
    <div class="card" data-tab-panel="general">
        <h2>{{ __('General') }}</h2>
        <label for="set-site-name">{{ __('Site name') }}</label><input id="set-site-name" name="site[name]" value="{{ old('site.name', $settings['site.name'] ?? 'Devliopay') }}">
        <label for="set-site-currency">{{ __('Default display currency') }} <small class="mut">({{ __('guests see prices in this — charging is always :base', ['base' => config('devliopay.base_currency')]) }})</small></label>
        <select id="set-site-currency" name="site[currency]">
            @foreach($currencies->where('active') as $c)
                <option value="{{ $c->code }}" @selected(old('site.currency', $settings['site.currency'] ?? 'USD') === $c->code)>{{ $c->code }} — {{ $c->name }} ({{ $c->symbol }})</option>
            @endforeach
        </select>
        <label for="set-referral-percent">{{ __('Referral reward %') }}</label><input id="set-referral-percent" name="referral[percent]" type="number" step="0.01" value="{{ old('referral.percent', $settings['referral.percent'] ?? 10) }}">
    </div>
    <div class="card" data-tab-panel="general">
        <h2>{{ __('SEO') }}</h2>
        <label for="set-meta-title">{{ __('Meta title') }}</label><input id="set-meta-title" name="site[meta_title]" value="{{ old('site.meta_title', $settings['site.meta_title'] ?? '') }}">
        <label for="set-meta-description">{{ __('Meta description') }}</label><textarea id="set-meta-description" name="site[meta_description]" rows="2">{{ old('site.meta_description', $settings['site.meta_description'] ?? '') }}</textarea>
        <p class="mut"><a href="{{ route('sitemap') }}" target="_blank" rel="noopener">sitemap.xml</a> {{ __('is generated automatically.') }}</p>
    </div>
    <div class="card" data-tab-panel="security" hidden>
        <h2>{{ __('Staff security') }}</h2>
        <label><input type="checkbox" name="security[require_staff_2fa]" value="1" @checked(($settings['security.require_staff_2fa'] ?? '0') === '1')> {{ __('Require 2FA for all staff') }}</label>
    </div>
    <div class="card" data-tab-panel="security" hidden>
        <h2>{{ __('Bot protection (Cloudflare Turnstile)') }}</h2>
        <p class="mut">{{ __('Empty = off. Shown on the register form when set.') }}</p>
        <label for="set-turnstile-site-key">{{ __('Site key') }}</label><input id="set-turnstile-site-key" name="site[turnstile_site_key]" value="{{ old('site.turnstile_site_key', $settings['site.turnstile_site_key'] ?? '') }}">
        <label for="set-turnstile-secret">{{ __('Secret key') }}</label><input id="set-turnstile-secret" name="site[turnstile_secret]" type="password" placeholder="{{ __('•••••• (blank = keep)') }}" value="">
    </div>
    <div class="card" data-tab-panel="security" hidden>
        <h2>{{ __('Maintenance mode') }}</h2>
        @if(session('maintenance_secret'))
            <div class="notice info" role="status" style="margin-bottom:14px">
                <div>
                    <strong>{{ __('Maintenance secret (shown once):') }}</strong>
                    <code class="addr mono">{{ session('maintenance_secret') }}</code>
                    <div class="small mut mt-8">{{ __('Open :url once to browse while down.', ['url' => url('/'.session('maintenance_secret'))]) }}</div>
                </div>
            </div>
        @endif
        <p class="mut">{{ app()->isDownForMaintenance() ? __('Currently down for maintenance.') : __('Currently online.') }}</p>
        @if(app()->isDownForMaintenance())
            <button class="btn" type="submit" form="maintenance-up-form">{{ __('Bring the site back up') }}</button>
        @else
            <button class="btn danger" type="submit" form="maintenance-down-form" data-confirm="{{ __('Take the site down now? Customers will see the maintenance page.') }}">{{ __('Take the site down') }}</button>
        @endif
    </div>
    <div class="card" data-tab-panel="company" style="grid-column:1/-1" hidden>
        <h2>{{ __('Company (shown on invoices)') }}</h2>
        <label for="set-company-name">{{ __('Company name') }}</label><input id="set-company-name" name="site[company_name]" value="{{ old('site.company_name', $settings['site.company_name'] ?? '') }}">
        <label for="set-company-address">{{ __('Address') }}</label><input id="set-company-address" name="site[company_address]" value="{{ old('site.company_address', $settings['site.company_address'] ?? '') }}">
        <div class="grid2">
            <div><label for="set-company-phone">{{ __('Phone') }}</label><input id="set-company-phone" name="site[company_phone]" value="{{ old('site.company_phone', $settings['site.company_phone'] ?? '') }}"></div>
            <div><label for="set-tax-id">{{ __('Tax ID') }}</label><input id="set-tax-id" name="site[tax_id]" value="{{ old('site.tax_id', $settings['site.tax_id'] ?? '') }}"></div>
        </div>
    </div>
    <div class="card" data-tab-panel="notifications" style="grid-column:1/-1" hidden>
        <h2>{{ __('Notifications') }}</h2>
        <label><input type="checkbox" name="notify[mail_enabled]" value="1" @checked(($settings['notify.mail_enabled'] ?? '1') === '1')> {{ __('Email enabled') }}</label>
        <label for="set-discord-webhook">{{ __('Discord webhook URL') }}</label><input id="set-discord-webhook" name="notify[discord_webhook]" value="{{ old('notify.discord_webhook', $settings['notify.discord_webhook'] ?? '') }}">
        <label for="set-telegram-bot-token">{{ __('Telegram bot token') }}</label><input id="set-telegram-bot-token" name="notify[telegram_bot_token]" value="{{ old('notify.telegram_bot_token', $settings['notify.telegram_bot_token'] ?? '') }}">
        <label for="set-telegram-chat-id">{{ __('Telegram chat ID') }}</label><input id="set-telegram-chat-id" name="notify[telegram_chat_id]" value="{{ old('notify.telegram_chat_id', $settings['notify.telegram_chat_id'] ?? '') }}">
    </div>
    <div class="card" data-tab-panel="email" hidden>
        <h2>{{ __('Email (SMTP)') }}</h2>
        <label for="set-mail-driver">{{ __('Driver') }}</label>
        <select id="set-mail-driver" name="mail[driver]">
            <option value="log" @selected(($settings['mail.driver'] ?? 'log') === 'log')>Log (dev)</option>
            <option value="smtp" @selected(($settings['mail.driver'] ?? '') === 'smtp')>SMTP</option>
        </select>
        <p class="mut small" id="mail-driver-hint" style="margin:4px 0 10px">{{ __('SMTP settings apply only when Driver is SMTP.') }}</p>
        <div class="grid2">
            <div><label for="set-mail-host">{{ __('SMTP host') }}</label><input id="set-mail-host" name="mail[host]" value="{{ old('mail.host', $settings['mail.host'] ?? '') }}" placeholder="smtp.gmail.com" autocomplete="off"></div>
            <div><label for="set-mail-port">{{ __('Port') }}</label><input id="set-mail-port" name="mail[port]" type="number" value="{{ old('mail.port', $settings['mail.port'] ?? 587) }}"></div>
            <div><label for="set-mail-username">{{ __('Username') }}</label><input id="set-mail-username" name="mail[username]" value="{{ old('mail.username', $settings['mail.username'] ?? '') }}" autocomplete="off"></div>
            <div><label for="set-mail-password">{{ __('Password') }}</label><input id="set-mail-password" name="mail[password]" type="password" placeholder="{{ __('•••••• (blank = keep)') }}" autocomplete="off"></div>
            <div><label for="set-mail-encryption">{{ __('Encryption') }}</label><select id="set-mail-encryption" name="mail[encryption]"><option value="tls" @selected(($settings['mail.encryption'] ?? 'tls') === 'tls')>TLS</option><option value="ssl" @selected(($settings['mail.encryption'] ?? '') === 'ssl')>SSL</option><option value="none" @selected(($settings['mail.encryption'] ?? '') === 'none')>None</option></select></div>
            <div><label for="set-mail-from-name">{{ __('From name') }}</label><input id="set-mail-from-name" name="mail[from_name]" value="{{ old('mail.from_name', $settings['mail.from_name'] ?? 'Devliopay') }}"></div>
        </div>
        <label for="set-mail-from-address">{{ __('From address') }}</label><input id="set-mail-from-address" name="mail[from_address]" type="email" value="{{ old('mail.from_address', $settings['mail.from_address'] ?? '') }}" placeholder="billing@yourdomain.com" autocomplete="off">
    </div>
    <div class="card" data-tab-panel="email" hidden>
        <h2>{{ __('Test delivery') }}</h2>
        <p class="mut">{{ __('Save first, then send a branded test email through the configured driver.') }}</p>
        <button class="btn" type="submit">{{ __('Save all settings') }}</button>
    </div>
</div>
<div class="set-savebar"><button class="btn" type="submit">{{ __('Save all settings') }}</button></div>
</form>

<form id="maintenance-up-form" method="POST" action="{{ route('admin.settings.maintenance-up') }}" data-submit-loading hidden>@csrf</form>
<form id="maintenance-down-form" method="POST" action="{{ route('admin.settings.maintenance-down') }}" data-submit-loading hidden>@csrf</form>

<div class="grid2">
    <div class="card" data-tab-panel="languages" style="grid-column:1/-1" hidden>
        <h2>{{ __('Languages') }}</h2>
        <table>
            <thead><tr><th scope="col">{{ __('Code') }}</th><th scope="col">{{ __('Name') }}</th><th scope="col">{{ __('Direction') }}</th><th scope="col">{{ __('Actions') }}</th></tr></thead><tbody>
            @foreach($contentLocales as $code => $meta)
                <tr>
                    <td class="mono"><b>{{ $code }}</b></td>
                    <td>{{ $meta['name'] }} @if($code === $defaultContentLocale)<span class="badge">{{ __('default content') }}</span>@endif</td>
                    <td>{{ $meta['rtl'] ? 'RTL' : 'LTR' }}</td>
                    <td>
                        @if(array_key_exists($code, config('devliopay.extra_locales', [])))
                            <form class="inline" method="POST" action="{{ route('admin.settings.locales.destroy', $code) }}" data-confirm="{{ __('Disable? Content in this language is kept.') }}">@csrf @method('DELETE')<button class="btn danger" type="submit">{{ __('Disable') }}</button></form>
                        @endif
                    </td>
                </tr>
            @endforeach
        </tbody></table>
        @if(count($extraLocales))
            <form class="inline" method="POST" action="{{ route('admin.settings.locales.store') }}" style="display:flex;gap:8px;margin-top:10px">@csrf
                <select name="code" style="margin:0" aria-label="{{ __('Language to add') }}">
                    @foreach($extraLocales as $code => $meta)
                        <option value="{{ $code }}">{{ $meta['name'] }} ({{ $code }})</option>
                    @endforeach
                </select>
                <button class="btn" type="submit">+ {{ __('Add language') }}</button>
            </form>
        @else
            <p class="mut">{{ __('All available languages are enabled.') }}</p>
        @endif
        <form class="inline" method="POST" action="{{ route('admin.settings.locales.default') }}" style="display:flex;gap:8px;margin-top:10px">@csrf
            <select name="code" style="margin:0" aria-label="{{ __('Default content language') }}">
                @foreach($contentLocales as $code => $meta)
                    <option value="{{ $code }}" @selected($code === $defaultContentLocale)>{{ $meta['name'] }} ({{ $code }})</option>
                @endforeach
            </select>
            <button class="btn secondary" type="submit">{{ __('Set default content') }}</button>
        </form>
    </div>
    <div class="card" data-tab-panel="email" style="grid-column:1/-1" hidden>
        <h2>{{ __('Send test email') }}</h2>
        <form class="inline" method="POST" action="{{ route('admin.settings.test-mail') }}">@csrf
            <div style="display:flex;gap:8px">
                <input name="email" type="email" placeholder="you@example.com" style="margin:0" required aria-label="{{ __('Test email address') }}">
                <button class="btn secondary" type="submit">{{ __('Send') }}</button>
            </div>
        </form>
    </div>
</div>

<div class="grid2">
    <div class="card flat" data-tab-panel="currencies" style="grid-column:1/-1" hidden>
        <h2>{{ __('Currencies') }} <small class="mut">({{ __('rate = units per 1 :base', ['base' => config('devliopay.base_currency')]) }})</small></h2>
        <table>
            <thead><tr><th scope="col">{{ __('Code') }}</th><th scope="col">{{ __('Symbol') }}</th><th scope="col">{{ __('Rate') }}</th><th scope="col">{{ __('Active') }}</th><th scope="col">{{ __('Actions') }}</th></tr></thead><tbody>
            @foreach($currencies as $c)
                <tr><td class="mono"><b>{{ $c->code }}</b></td><td>{{ $c->symbol }}</td><td class="mono">{{ $c->rate }}</td><td><span class="badge {{ $c->active ? 'active' : 'closed' }}">{{ $c->active ? __('on') : __('off') }}</span></td>
                <td><form class="inline" method="POST" action="{{ route('admin.settings.currencies.toggle', $c) }}">@csrf<button class="btn secondary" type="submit">{{ __('Toggle') }}</button></form></td></tr>
            @endforeach
        </tbody></table>
        <form class="inline" method="POST" action="{{ route('admin.settings.currencies.store') }}" style="padding:0 20px 16px;display:block">@csrf
            <div style="display:flex;gap:8px">
                <input name="code" placeholder="EGP" style="margin:0;max-width:90px" required aria-label="{{ __('Currency code') }}">
                <input name="name" placeholder="{{ __('Egyptian Pound') }}" style="margin:0" required aria-label="{{ __('Currency name') }}">
                <input name="symbol" placeholder="E£" style="margin:0;max-width:70px" required aria-label="{{ __('Currency symbol') }}">
                <input name="rate" type="number" step="0.000001" min="0.000001" placeholder="48" style="margin:0;max-width:100px" required aria-label="{{ __('Exchange rate') }}">
                <button class="btn" type="submit">{{ __('Add') }}</button>
            </div>
        </form>
    </div>
    <div class="card" data-tab-panel="social" hidden>
        <h2>{{ __('Social login') }}</h2>
        <p class="mut">{{ __('Empty = off. Buttons appear on login/register when both fields are set.') }}</p>
        <label for="set-google-client-id">{{ __('Google client ID') }}</label><input id="set-google-client-id" form="settings-form" name="social[google_client_id]" value="{{ old('social.google_client_id', $settings['social.google_client_id'] ?? '') }}">
        <label for="set-google-client-secret">{{ __('Google client secret') }}</label><input id="set-google-client-secret" form="settings-form" name="social[google_client_secret]" type="password" placeholder="{{ __('•••••• (blank = keep)') }}" value="">
        <label for="set-discord-client-id">{{ __('Discord client ID') }}</label><input id="set-discord-client-id" form="settings-form" name="social[discord_client_id]" value="{{ old('social.discord_client_id', $settings['social.discord_client_id'] ?? '') }}">
        <label for="set-discord-client-secret">{{ __('Discord client secret') }}</label><input id="set-discord-client-secret" form="settings-form" name="social[discord_client_secret]" type="password" placeholder="{{ __('•••••• (blank = keep)') }}" value="">
        <p class="mut mono" style="font-size:.78rem">
            {{ __('Redirect URI to register with the provider:') }}<br>
            Google: <span dir="ltr">{{ route('social.callback', 'google') }}</span><br>
            Discord: <span dir="ltr">{{ route('social.callback', 'discord') }}</span>
        </p>
    </div>
    <div class="card flat" data-tab-panel="taxes" style="grid-column:1/-1" hidden>
        <h2>{{ __('Tax rules') }}</h2>
        <table>
            <thead><tr><th scope="col">{{ __('Country') }}</th><th scope="col">{{ __('Name') }}</th><th scope="col">{{ __('Rate %') }}</th><th scope="col">{{ __('Actions') }}</th></tr></thead><tbody>
            @foreach($taxes as $t)
                <tr><td class="mono"><b>{{ $t->country }}</b></td><td>{{ $t->name }}</td><td class="mono">{{ $t->rate }}</td>
                <td><form class="inline" method="POST" action="{{ route('admin.settings.taxes.destroy', $t) }}" data-confirm="{{ __('Delete?') }}">@csrf @method('DELETE')<button class="btn danger" type="submit">{{ __('Delete') }}</button></form></td></tr>
            @endforeach
        </tbody></table>
        <form class="inline" method="POST" action="{{ route('admin.settings.taxes.store') }}" style="padding:0 20px 16px;display:block">@csrf
            <div style="display:flex;gap:8px">
                <input name="country" placeholder="EG" maxlength="2" style="margin:0;max-width:70px" required aria-label="{{ __('Country code') }}">
                <input name="name" placeholder="VAT" style="margin:0" required aria-label="{{ __('Tax name') }}">
                <input name="rate" type="number" step="0.01" placeholder="14" style="margin:0;max-width:90px" required aria-label="{{ __('Tax rate %') }}">
                <button class="btn" type="submit">{{ __('Add rule') }}</button>
            </div>
        </form>
    </div>
</div>
<script>
(function () {
    var tabs = Array.prototype.slice.call(document.querySelectorAll('[data-set-tab]'));
    if (!tabs.length) return;
    var KEY = 'devliopay-settings-tab';

    function activate(name, focus) {
        tabs.forEach(function (b) {
            var on = b.dataset.setTab === name;
            b.classList.toggle('on', on);
            b.setAttribute('aria-selected', on ? 'true' : 'false');
            b.tabIndex = on ? 0 : -1;
            if (on && focus) b.focus();
        });
        document.querySelectorAll('[data-tab-panel]').forEach(function (p) {
            p.hidden = p.dataset.tabPanel !== name;
        });
        try { sessionStorage.setItem(KEY, name); } catch (e) {}
        try {
            var url = new URL(window.location.href);
            url.searchParams.set('tab', name);
            window.history.replaceState(null, '', url.toString());
        } catch (e) {}
    }

    tabs.forEach(function (btn, i) {
        btn.addEventListener('click', function () { activate(btn.dataset.setTab, false); });
        btn.addEventListener('keydown', function (e) {
            if (e.key !== 'ArrowRight' && e.key !== 'ArrowLeft') return;
            var next = (i + (e.key === 'ArrowRight' ? 1 : tabs.length - 1)) % tabs.length;
            activate(tabs[next].dataset.setTab, true);
        });
    });

    window.addEventListener('popstate', function () {
        var fromUrl = new URLSearchParams(window.location.search).get('tab');
        activate(tabs.some(function (b) { return b.dataset.setTab === fromUrl; }) ? fromUrl : 'general', false);
    });

    var initial = new URLSearchParams(window.location.search).get('tab');
    var saved = null;
    try { saved = sessionStorage.getItem(KEY); } catch (e) {}
    var wanted = initial || saved || 'general';
    activate(tabs.some(function (b) { return b.dataset.setTab === wanted; }) ? wanted : 'general', false);
})();
</script>
<script>
(function () {
    var sel = document.getElementById('set-mail-driver');
    if (!sel) return;
    var smtpFields = ['set-mail-host', 'set-mail-port', 'set-mail-username', 'set-mail-password', 'set-mail-encryption']
        .map(function (id) { return document.getElementById(id); })
        .filter(Boolean);
    var requiredIds = ['set-mail-host', 'set-mail-port', 'set-mail-from-address'];
    var hint = document.getElementById('mail-driver-hint');

    function sync() {
        var smtp = sel.value === 'smtp';
        smtpFields.forEach(function (f) { f.disabled = !smtp; });
        requiredIds.forEach(function (id) {
            var f = document.getElementById(id);
            if (f) f.required = smtp;
        });
        if (hint) hint.hidden = smtp;
    }

    sel.addEventListener('change', sync);
    sync();
})();
</script>
@endsection
