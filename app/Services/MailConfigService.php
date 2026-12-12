<?php

namespace App\Services;

use App\Models\Setting;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/**
 * Applies the DB-stored mail settings (Admin → Settings → Email) at runtime,
 * so SMTP can be configured from the panel without touching .env.
 */
class MailConfigService
{
    public static function apply(): void
    {
        try {
            if (! Schema::hasTable('settings')) {
                return;
            }

            if (Setting::get('mail.driver', 'log') !== 'smtp') {
                return;
            }

            $host = Setting::get('mail.host');

            if (! $host) {
                Log::warning('mail.driver is smtp but mail.host is empty; falling back to the log driver. Set the SMTP host in Admin → Settings → Email.');

                return;
            }

            Config::set('mail.default', 'smtp');
            Config::set('mail.mailers.smtp', [
                'transport' => 'smtp',
                'host' => $host,
                'port' => (int) Setting::get('mail.port', '587'),
                'encryption' => Setting::get('mail.encryption', 'tls') ?: null,
                'username' => Setting::get('mail.username'),
                'password' => Setting::get('mail.password'),
                'timeout' => 15,
            ]);

            if ($from = Setting::get('mail.from_address')) {
                Config::set('mail.from.address', $from);
            }

            if ($name = Setting::get('mail.from_name')) {
                Config::set('mail.from.name', $name);
            }
        } catch (\Throwable) {
            // Never break boot (fresh install, DB down, ...).
        }
    }
}
