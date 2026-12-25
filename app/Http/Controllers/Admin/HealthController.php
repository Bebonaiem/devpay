<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ServerInstance;
use App\Models\Setting;
use App\Services\Pterodactyl\PterodactylClient;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class HealthController extends Controller
{
    public function index()
    {
        $checks = [];

        $checks[] = $this->check('Database', function () {
            DB::select('select 1');

            return true;
        });

        $checks[] = $this->check('Migrations', function () {
            $ran = DB::table('migrations')->count();
            $files = count(glob(database_path('migrations/*.php')));

            return $ran >= $files ?: throw new \RuntimeException("{$ran}/{$files} migrations applied");
        });

        $checks[] = $this->check('Queue', function () {
            $driver = (string) config('queue.default');
            if ($driver === 'sync') {
                return 'sync driver (no worker needed)';
            }

            $failed = Schema::hasTable('failed_jobs') ? DB::table('failed_jobs')->count() : 0;

            if ($failed > 0) {
                throw new \RuntimeException("{$failed} failed jobs need attention");
            }

            if ($driver !== 'database') {
                return "{$driver} driver, {$failed} failed";
            }

            $pending = DB::table('jobs')->count();
            $oldest = $pending > 0 ? DB::table('jobs')->min('created_at') : null;
            $oldestMin = $oldest ? (int) floor((time() - (int) $oldest) / 60) : 0;

            if ($oldestMin > 10) {
                throw new \RuntimeException("{$pending} pending, oldest waiting {$oldestMin} min — queue worker may be down");
            }

            return "{$pending} pending (oldest {$oldestMin} min), {$failed} failed";
        });

        $checks[] = $this->check('Storage', function () {
            $file = storage_path('app/healthcheck.txt');
            file_put_contents($file, 'ok');
            $ok = file_get_contents($file) === 'ok';
            @unlink($file);

            return $ok ?: throw new \RuntimeException('storage/app is not writable');
        });

        $checks[] = $this->check('Mail', function () {
            $driver = Setting::get('mail.driver', config('mail.default'));

            if ($driver === 'log') {
                return 'log driver (dev only)';
            }

            return $driver.' driver';
        });

        $checks[] = $this->check('Pterodactyl panel', function () {
            $defaultEnabled = Setting::get('server.pterodactyl.enabled', '0') === '1';
            $instances = ServerInstance::query()->where('extension', 'pterodactyl')->where('enabled', true)->get();

            if (! $defaultEnabled && $instances->isEmpty()) {
                return 'integration disabled';
            }

            if ($defaultEnabled) {
                (new PterodactylClient)->nodes();
            }

            foreach ($instances as $instance) {
                $url = (string) ($instance->settings['url'] ?? '');
                $key = (string) ($instance->settings['key'] ?? '');
                if ($url === '' || $key === '') {
                    throw new \RuntimeException("Instance {$instance->name} is missing URL or API key");
                }
                (new PterodactylClient($url, $key))->nodes();
            }

            return true;
        });

        $checks[] = $this->check('Disk space', function () {
            $free = disk_free_space(storage_path());

            if ($free === false) {
                throw new \RuntimeException('cannot read free disk space');
            }

            $gb = round($free / 1073741824, 1);

            if ($free < 1073741824) {
                throw new \RuntimeException("{$gb} GB free — below the 1 GB safety margin");
            }

            return "{$gb} GB free";
        });

        $checks[] = $this->check('Debug mode', function () {
            if (app()->environment('production') && config('app.debug')) {
                throw new \RuntimeException('APP_DEBUG is on in production');
            }

            return config('app.debug') ? 'on (non-production)' : 'off';
        });

        $ok = collect($checks)->every(fn ($c) => $c['ok']);

        return view('admin.health.index', compact('checks', 'ok'));
    }

    /** @return array{name: string, ok: bool, detail: string} */
    protected function check(string $name, callable $fn): array
    {
        try {
            $detail = $fn();

            return ['name' => $name, 'ok' => true, 'detail' => is_string($detail) ? $detail : 'ok'];
        } catch (\Throwable $e) {
            return ['name' => $name, 'ok' => false, 'detail' => $e->getMessage()];
        }
    }
}
