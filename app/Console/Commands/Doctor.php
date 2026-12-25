<?php

namespace App\Console\Commands;

use App\Models\GatewayInstance;
use App\Models\ServerInstance;
use App\Models\Setting;
use Illuminate\Console\Command;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\DB;

class Doctor extends Command
{
    protected $signature = 'billing:doctor {--json : Output the report as JSON}';

    protected $description = 'Check production readiness: extensions, database, storage, scheduler, queue and key integrations';

    public function handle(): int
    {
        $checks = [
            $this->check(fn () => $this->appKeyCheck()),
            $this->check(fn () => $this->extensionsCheck()),
            $this->check(fn () => $this->databaseCheck()),
            $this->check(fn () => $this->storageCheck()),
            $this->check(fn () => $this->storageLinkCheck()),
            $this->check(fn () => $this->diskSpaceCheck()),
            $this->check(fn () => $this->scheduleCheck()),
            $this->check(fn () => $this->queueCheck()),
            $this->check(fn () => $this->debugCheck()),
            $this->check(fn () => $this->maintenanceCheck()),
            $this->check(fn () => $this->mailCheck()),
            $this->check(fn () => $this->panelCheck()),
            $this->check(fn () => $this->stripeCheck()),
            $this->check(fn () => $this->paypalCheck()),
            $this->check(fn () => $this->socialLoginCheck()),
            $this->check(fn () => $this->chatNotifyCheck()),
            $this->check(fn () => $this->turnstileCheck()),
        ];

        $failures = count(array_filter($checks, fn ($c) => $c['level'] === 'fail'));
        $warnings = count(array_filter($checks, fn ($c) => $c['level'] === 'warn'));

        if ($this->option('json')) {
            $this->line((string) json_encode([
                'checks' => $checks,
                'summary' => ['ok' => count($checks) - $failures - $warnings, 'warn' => $warnings, 'fail' => $failures],
            ]));
        } else {
            $this->info('Devliopay doctor');
            foreach ($checks as $check) {
                $tag = strtoupper($check['level']);
                $line = "[{$tag}] {$check['label']}".($check['detail'] !== '' ? " — {$check['detail']}" : '');
                $check['level'] === 'fail' ? $this->error($line) : $this->line($line);
            }
            $this->info("{$failures} failure(s), {$warnings} warning(s).");
        }

        return $failures > 0 ? self::FAILURE : self::SUCCESS;
    }

    /** Run one check, converting any unexpected error into a warning. */
    protected function check(callable $fn): array
    {
        try {
            return $fn();
        } catch (\Throwable $e) {
            return ['level' => 'warn', 'label' => 'check', 'detail' => $e->getMessage()];
        }
    }

    protected function result(string $level, string $label, string $detail = ''): array
    {
        return ['level' => $level, 'label' => $label, 'detail' => $detail];
    }

    protected function appKeyCheck(): array
    {
        return config('app.key')
            ? $this->result('ok', 'APP_KEY', 'set')
            : $this->result('fail', 'APP_KEY', 'not set — run php artisan key:generate');
    }

    protected function extensionsCheck(): array
    {
        $required = ['zip', 'gd', 'intl', 'mbstring', 'curl', 'openssl'];
        $missing = array_values(array_filter($required, fn ($ext) => ! extension_loaded($ext)));

        return $missing === []
            ? $this->result('ok', 'PHP extensions', implode(', ', $required))
            : $this->result('fail', 'PHP extensions', 'missing: '.implode(', ', $missing));
    }

    protected function databaseCheck(): array
    {
        DB::connection()->getPdo();
        DB::select('select 1');

        return $this->result('ok', 'Database', (string) config('database.default'));
    }

    protected function storageCheck(): array
    {
        $writable = is_writable(storage_path()) && is_writable(storage_path('app'));

        return $writable
            ? $this->result('ok', 'Storage writable', storage_path('app'))
            : $this->result('fail', 'Storage writable', 'storage/ is not writable');
    }

    protected function storageLinkCheck(): array
    {
        return file_exists(public_path('storage'))
            ? $this->result('ok', 'Public storage link', 'present')
            : $this->result('warn', 'Public storage link', 'missing — run php artisan storage:link');
    }

    protected function diskSpaceCheck(): array
    {
        $free = disk_free_space(storage_path());

        if ($free === false) {
            return $this->result('warn', 'Disk space', 'cannot read free disk space');
        }

        $gb = round($free / 1073741824, 1);

        return $free < 1073741824
            ? $this->result('warn', 'Disk space', "{$gb} GB free — below the 1 GB safety margin")
            : $this->result('ok', 'Disk space', "{$gb} GB free");
    }

    protected function scheduleCheck(): array
    {
        $count = count(app(Schedule::class)->events());

        return $count > 0
            ? $this->result('ok', 'Scheduler', "{$count} task(s) registered")
            : $this->result('warn', 'Scheduler', 'no tasks registered — check routes/console.php');
    }

    protected function queueCheck(): array
    {
        $driver = (string) config('queue.default');
        $failed = DB::table('failed_jobs')->count();

        if ($failed > 0) {
            return $this->result('warn', 'Queue', "{$driver} driver, {$failed} failed job(s) waiting");
        }

        if ($driver === 'sync' && config('app.env') === 'production') {
            return $this->result('warn', 'Queue', 'sync driver in production — set QUEUE_CONNECTION=database and run a queue worker');
        }

        if ($driver === 'database') {
            $pending = DB::table('jobs')->count();
            $oldest = $pending > 0 ? DB::table('jobs')->min('created_at') : null;
            $oldestMin = $oldest ? (int) floor((time() - (int) $oldest) / 60) : 0;

            if ($oldestMin > 10) {
                return $this->result('warn', 'Queue', "{$driver} driver, {$pending} pending (oldest {$oldestMin} min) — queue worker may be down");
            }
        }

        return $this->result('ok', 'Queue', "{$driver} driver, no failed jobs");
    }

    protected function debugCheck(): array
    {
        if (config('app.env') === 'production' && config('app.debug')) {
            return $this->result('warn', 'APP_DEBUG', 'enabled in production');
        }

        return $this->result('ok', 'APP_DEBUG', config('app.debug') ? 'on (non-production)' : 'off');
    }

    protected function maintenanceCheck(): array
    {
        return app()->isDownForMaintenance()
            ? $this->result('warn', 'Maintenance mode', 'site is DOWN for maintenance')
            : $this->result('ok', 'Maintenance mode', 'off');
    }

    protected function mailCheck(): array
    {
        $driver = Setting::get('mail.driver') ?: (string) config('mail.default', 'log');

        if ($driver === 'smtp' && ! Setting::get('mail.host')) {
            return $this->result('warn', 'Mail', 'SMTP selected but host is empty');
        }

        if ($driver === 'log' || $driver === 'array') {
            return $this->result('warn', 'Mail', "{$driver} driver — emails are logged, not delivered; configure SMTP in Admin Settings > Mail");
        }

        return $this->result('ok', 'Mail', "{$driver} driver");
    }

    protected function panelCheck(): array
    {
        $instances = ServerInstance::query()->where('extension', 'pterodactyl')->where('enabled', true)->get();
        $hasKey = (bool) Setting::get('server.pterodactyl.key')
            || $instances->contains(fn ($i) => ! empty($i->settings['key'] ?? null));
        $hasClientKey = (bool) Setting::get('server.pterodactyl.client_key')
            || $instances->contains(fn ($i) => ! empty($i->settings['client_key'] ?? null));

        if (! $hasKey) {
            return $this->result('warn', 'Pterodactyl application key', 'not configured — provisioning disabled');
        }

        if (! $hasClientKey) {
            return $this->result('warn', 'Pterodactyl client key', 'missing — customer power actions disabled');
        }

        return $this->result('ok', 'Pterodactyl', 'application + client keys configured');
    }

    protected function stripeCheck(): array
    {
        $configured = (bool) Setting::get('gateway.stripe.restricted_key');

        if (! $configured) {
            $configured = GatewayInstance::query()->where('extension', 'stripe')->get()
                ->contains(fn ($instance) => ! empty($instance->settings['restricted_key'] ?? null));
        }

        return $configured
            ? $this->result('ok', 'Stripe', 'restricted key configured')
            : $this->result('warn', 'Stripe', 'no restricted key — card payments unavailable');
    }

    protected function paypalCheck(): array
    {
        $instances = GatewayInstance::query()->where('extension', 'paypal')->get();

        $configured = (Setting::get('gateway.paypal.client_id') && Setting::get('gateway.paypal.client_secret'))
            || $instances->contains(fn ($instance) => ! empty($instance->settings['client_id'] ?? null) && ! empty($instance->settings['client_secret'] ?? null));

        if ($configured) {
            return $this->result('ok', 'PayPal', 'client credentials configured');
        }

        $enabled = Setting::get('gateway.paypal.enabled') === '1' || $instances->contains('enabled', true);

        return $enabled
            ? $this->result('warn', 'PayPal', 'enabled but client credentials are missing')
            : $this->result('ok', 'PayPal', 'not configured (optional)');
    }

    protected function socialLoginCheck(): array
    {
        $complete = [];
        $partial = false;

        foreach (['google', 'discord'] as $provider) {
            $hasId = (bool) Setting::get("social.{$provider}_client_id");
            $hasSecret = (bool) Setting::get("social.{$provider}_client_secret");

            if ($hasId && $hasSecret) {
                $complete[] = $provider;
            } elseif ($hasId || $hasSecret) {
                $partial = true;
            }
        }

        if ($partial) {
            return $this->result('warn', 'Social login', 'Google/Discord partially configured — client id and secret are both required');
        }

        return $complete !== []
            ? $this->result('ok', 'Social login', 'configured for: '.implode(', ', $complete))
            : $this->result('ok', 'Social login', 'not configured (optional)');
    }

    protected function chatNotifyCheck(): array
    {
        $hasDiscord = (bool) Setting::get('notify.discord_webhook');
        $hasToken = (bool) Setting::get('notify.telegram_bot_token');
        $hasChat = (bool) Setting::get('notify.telegram_chat_id');

        if ($hasToken xor $hasChat) {
            return $this->result('warn', 'Chat notifications', 'Telegram bot token and chat id must both be set');
        }

        if ($hasDiscord || $hasToken) {
            return $this->result('ok', 'Chat notifications', 'configured');
        }

        return $this->result('ok', 'Chat notifications', 'not configured (optional)');
    }

    protected function turnstileCheck(): array
    {
        $hasSiteKey = (bool) Setting::get('site.turnstile_site_key');
        $hasSecret = (bool) Setting::get('site.turnstile_secret');

        if ($hasSiteKey xor $hasSecret) {
            return $this->result('warn', 'Turnstile', 'site key and secret must both be set');
        }

        return ($hasSiteKey && $hasSecret)
            ? $this->result('ok', 'Turnstile', 'configured')
            : $this->result('ok', 'Turnstile', 'not configured (optional)');
    }
}
