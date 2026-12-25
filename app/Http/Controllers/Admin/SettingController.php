<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Mail\DevliopayMail;
use App\Models\ActivityLog;
use App\Models\Currency;
use App\Models\Setting;
use App\Models\TaxRule;
use App\Services\MailConfigService;
use App\Services\OutgoingWebhookService;
use App\Support\Locales;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;

class SettingController extends Controller
{
    public function index()
    {
        $keys = [
            'site.name', 'site.currency', 'referral.percent',
            'site.company_name', 'site.company_address', 'site.company_phone', 'site.tax_id',
            'site.turnstile_site_key', 'site.turnstile_secret',
            'site.meta_title', 'site.meta_description',
            'security.require_staff_2fa',
            'notify.mail_enabled', 'notify.discord_webhook',
            'notify.telegram_bot_token', 'notify.telegram_chat_id',
            'social.google_client_id', 'social.google_client_secret',
            'social.discord_client_id', 'social.discord_client_secret',
            'mail.driver', 'mail.host', 'mail.port', 'mail.username',
            'mail.password', 'mail.encryption', 'mail.from_address', 'mail.from_name',
        ];

        $settings = [];

        foreach ($keys as $key) {
            $settings[$key] = Setting::get($key);
        }

        $currencies = Currency::query()->orderBy('code')->get();
        $taxes = TaxRule::query()->orderBy('country')->get();

        return view('admin.settings.index', [
            'settings' => $settings,
            'currencies' => $currencies,
            'taxes' => $taxes,
            'contentLocales' => Locales::all(),
            'extraLocales' => Locales::availableExtras(),
            'defaultContentLocale' => Locales::defaultContentLocale(),
        ]);
    }

    public function update(Request $request)
    {
        abort_unless($request->user()->hasRole('admin'), 403);

        $data = $request->validate([
            'site.name' => ['nullable', 'string', 'max:255'],
            'site.company_name' => ['nullable', 'string', 'max:255'],
            'site.company_address' => ['nullable', 'string', 'max:500'],
            'site.company_phone' => ['nullable', 'string', 'max:50'],
            'site.tax_id' => ['nullable', 'string', 'max:100'],
            'site.meta_title' => ['nullable', 'string', 'max:255'],
            'site.meta_description' => ['nullable', 'string', 'max:500'],
            'security.require_staff_2fa' => ['nullable', 'boolean'],
            'site.turnstile_site_key' => ['nullable', 'string', 'max:255'],
            'site.turnstile_secret' => ['nullable', 'string', 'max:255'],
            'site.currency' => ['nullable', 'string', 'max:8', 'exists:currencies,code,active,1'],
            'referral.percent' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'notify.mail_enabled' => ['nullable', 'boolean'],
            'notify.discord_webhook' => ['nullable', 'url', 'max:2000', function (string $attribute, mixed $value, \Closure $fail): void {
                if (is_string($value) && $value !== '' && ! OutgoingWebhookService::isSafeUrl($value)) {
                    $fail(__('Webhook URL must point to a public HTTP(S) address.'));
                }
            }],
            'notify.telegram_bot_token' => ['nullable', 'string', 'max:255'],
            'notify.telegram_chat_id' => ['nullable', 'string', 'max:255'],
            'social.google_client_id' => ['nullable', 'string', 'max:255'],
            'social.google_client_secret' => ['nullable', 'string', 'max:1000'],
            'social.discord_client_id' => ['nullable', 'string', 'max:255'],
            'social.discord_client_secret' => ['nullable', 'string', 'max:1000'],
            'mail.driver' => ['nullable', 'in:log,smtp'],
            'mail.host' => ['nullable', 'required_if:mail.driver,smtp', 'string', 'max:255'],
            'mail.port' => ['nullable', 'required_if:mail.driver,smtp', 'integer', 'min:1', 'max:65535'],
            'mail.username' => ['nullable', 'string', 'max:255'],
            'mail.password' => ['nullable', 'string', 'max:1000'],
            'mail.encryption' => ['nullable', 'in:tls,ssl,none'],
            'mail.from_address' => ['nullable', 'required_if:mail.driver,smtp', 'email', 'max:255'],
            'mail.from_name' => ['nullable', 'string', 'max:255'],
        ]);

        foreach (Arr::dot($data) as $key => $value) {
            // Checkboxes: absent when unchecked, so set them explicitly.
            if (in_array($key, ['notify.mail_enabled', 'security.require_staff_2fa'], true)) {
                continue;
            }

            // Keep the old secrets when password fields are left blank.
            if (in_array($key, ['mail.password', 'site.turnstile_secret', 'social.google_client_secret', 'social.discord_client_secret'], true) && empty($value)) {
                continue;
            }

            Setting::set($key, $value);
        }

        Setting::set('notify.mail_enabled', $request->boolean('notify.mail_enabled') ? '1' : '0');
        Setting::set('security.require_staff_2fa', $request->boolean('security.require_staff_2fa') ? '1' : '0');

        // The "default display currency" actually works now: guests see
        // prices in it, and it is flagged as the default row.
        if (array_key_exists('site.currency', Arr::dot($data))) {
            $defaultCode = strtoupper((string) Arr::get($data, 'site.currency', ''));

            if ($defaultCode !== '' && Currency::query()->where('code', $defaultCode)->where('active', true)->exists()) {
                Currency::query()->update(['is_default' => false]);
                Currency::query()->where('code', $defaultCode)->update(['is_default' => true]);
            }
        }

        Currency::clearCache();
        Setting::flushCache();
        MailConfigService::apply();
        ActivityLog::record('settings.updated');

        return back()->with('status', __('Settings saved.'));
    }

    /** Take the whole storefront down (admins keep access via the secret path). */
    public function maintenanceDown(Request $request)
    {
        abort_unless($request->user()->hasRole('admin'), 403);

        $secret = Str::random(32);

        Artisan::call('down', ['--secret' => $secret, '--retry' => 3600]);

        ActivityLog::record('maintenance.down');

        return back()->with('status', __('Site is now down for maintenance.'))
            ->with('maintenance_secret', $secret);
    }

    public function maintenanceUp(Request $request)
    {
        abort_unless($request->user()->hasRole('admin'), 403);

        Artisan::call('up');

        ActivityLog::record('maintenance.up');

        return back()->with('status', __('Site is back online.'));
    }

    public function testMail(Request $request)
    {
        $request->validate(['email' => ['required', 'email']]);

        MailConfigService::apply();

        try {
            Mail::to($request->string('email')->toString())->send(
                new DevliopayMail(
                    subjectLine: Setting::get('site.name', 'Devliopay').' — SMTP test',
                    title: 'SMTP is working!',
                    greeting: 'Hi,',
                    lines: ['If you are reading this, outgoing mail is configured correctly and branded emails will reach your customers.'],
                    rows: [
                        ['Driver', Setting::get('mail.driver', 'log')],
                        ['Host', Setting::get('mail.host', '—').':'.Setting::get('mail.port', '—')],
                        ['From', Setting::get('mail.from_address', '—')],
                    ],
                    tag: 'TEST',
                    mailLocale: app()->getLocale(),
                )
            );
        } catch (\Throwable $e) {
            Log::warning('SMTP test failed', ['error' => $e->getMessage()]);

            return back()->withErrors(['email' => __('SMTP failed. Check mail settings and server logs.')]);
        }

        ActivityLog::record('settings.test_mail');

        return back()->with('status', __('Test email sent.'));
    }

    public function storeCurrency(Request $request)
    {
        // Normalize before validating so `sar` and `SAR` hit the same
        // uppercase + unique checks (SQLite UNIQUE is case-sensitive).
        $request->merge(['code' => strtoupper(trim((string) $request->input('code', '')))]);

        $data = $request->validate([
            'code' => ['required', 'string', 'max:8', 'alpha:ascii', 'uppercase', 'unique:currencies,code'],
            'name' => ['required', 'string', 'max:255'],
            'symbol' => ['required', 'string', 'max:8'],
            // Zero rates would display every price as 0.00 — forbid them.
            'rate' => ['required', 'numeric', 'min:0.000001', 'max:1000000'],
        ]);

        // The base currency always converts 1:1, no matter what rate is typed.
        if ($data['code'] === Currency::baseCode()) {
            $data['rate'] = 1;
        }

        Currency::query()->create([...$data, 'active' => true]);
        Currency::clearCache();

        return back()->with('status', __('Currency added.'));
    }

    public function toggleCurrency(Currency $currency)
    {
        // The base currency must stay active: invoices, wallets and
        // reports are all denominated in it.
        if ($currency->active && strtoupper($currency->code) === Currency::baseCode()) {
            return back()->withErrors(['currency' => __('The base currency cannot be disabled.')]);
        }

        $currency->update(['active' => ! $currency->active]);

        // Deactivating the default display currency clears the flag and
        // repoints the site default at the base currency.
        if (! $currency->active && $currency->is_default) {
            $currency->update(['is_default' => false]);
            Setting::set('site.currency', Currency::baseCode());
        }

        Currency::clearCache();

        return back()->with('status', __('Currency updated.'));
    }

    public function storeTax(Request $request)
    {
        $data = $request->validate([
            'country' => ['required', 'string', 'size:2'],
            'name' => ['required', 'string', 'max:255'],
            'rate' => ['required', 'numeric', 'min:0', 'max:100'],
        ]);

        TaxRule::query()->create([...$data, 'country' => strtoupper($data['country']), 'active' => true]);

        return back()->with('status', __('Tax rule added.'));
    }

    public function destroyTax(TaxRule $tax)
    {
        $tax->delete();

        return back();
    }

    public function storeLocale(Request $request)
    {
        $data = $request->validate([
            'code' => ['required', 'string', 'in:'.implode(',', array_keys(config('devliopay.extra_locales', [])))],
        ]);

        $extras = json_decode((string) Setting::get('locales.extra', '[]'), true) ?: [];

        if (! in_array($data['code'], $extras, true)) {
            $extras[] = $data['code'];
            Setting::set('locales.extra', json_encode(array_values($extras)));
        }

        Setting::flushCache();
        ActivityLog::record('locale.enabled', null, ['locale' => $data['code']]);

        return back()->with('status', __('Language enabled.'));
    }

    public function destroyLocale(string $code)
    {
        abort_unless(array_key_exists($code, config('devliopay.extra_locales', [])), 404);

        $extras = array_values(array_filter(
            json_decode((string) Setting::get('locales.extra', '[]'), true) ?: [],
            fn ($c) => $c !== $code
        ));
        Setting::set('locales.extra', json_encode($extras));

        if (Setting::get('locales.default') === $code) {
            Setting::set('locales.default', config('devliopay.default_content_locale', 'ar'));
        }

        Setting::flushCache();
        ActivityLog::record('locale.disabled', null, ['locale' => $code]);

        return back()->with('status', __('Language disabled. Existing content is kept.'));
    }

    public function defaultLocale(Request $request)
    {
        $data = $request->validate([
            'code' => ['required', 'string', 'in:'.implode(',', Locales::codes())],
        ]);

        Setting::set('locales.default', $data['code']);
        Setting::flushCache();

        return back()->with('status', __('Default language updated.'));
    }
}
