<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Str;

class CronRun extends Model
{
    protected $fillable = ['command', 'status', 'duration_ms', 'output', 'ran_at'];

    protected $casts = [
        'ran_at' => 'datetime',
        'duration_ms' => 'integer',
    ];

    /**
     * Record one scheduled or manual task execution safely (never breaks the task).
     */
    public static function record(string $command, string $status, int $durationMs, ?string $output = null): ?self
    {
        try {
            $run = self::query()->create([
                'command' => Str::limit($command, 120, ''),
                'status' => $status === 'ok' ? 'ok' : 'failed',
                'duration_ms' => max(0, $durationMs),
                'output' => $output !== null && trim($output) !== '' ? Str::limit(trim($output), 2000) : null,
                'ran_at' => now(),
            ]);

            Setting::set('cron.last_heartbeat_at', now()->toIso8601String());

            return $run;
        } catch (\Throwable) {
            return null;
        }
    }

    /**
     * Execute one registered billing command immediately and persist its result.
     */
    public static function runNow(string $command): self
    {
        $started = microtime(true);
        $status = 'ok';
        $output = '';

        try {
            $exit = Artisan::call($command);
            $output = Artisan::output();
            $status = $exit === 0 ? 'ok' : 'failed';
        } catch (\Throwable $e) {
            $status = 'failed';
            $output = $e->getMessage();
        }

        $durationMs = (int) round((microtime(true) - $started) * 1000);

        return self::query()->create([
            'command' => Str::limit($command, 120, ''),
            'status' => $status,
            'duration_ms' => max(0, $durationMs),
            'output' => trim($output) !== '' ? Str::limit(trim($output), 2000) : null,
            'ran_at' => now(),
        ]);
    }
}
