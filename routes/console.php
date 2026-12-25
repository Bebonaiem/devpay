<?php

use App\Models\CronRun;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

$track = function (string $command) {
    $startedAt = 0.0;

    return Schedule::command($command)
        ->withoutOverlapping()
        ->onOneServer()
        ->before(function () use (&$startedAt) {
            $startedAt = microtime(true);
        })
        ->onSuccess(function () use ($command, &$startedAt) {
            $ms = $startedAt > 0 ? (int) round((microtime(true) - $startedAt) * 1000) : 0;
            CronRun::record($command, 'ok', $ms);
        })
        ->onFailure(function () use ($command, &$startedAt) {
            $ms = $startedAt > 0 ? (int) round((microtime(true) - $startedAt) * 1000) : 0;
            CronRun::record($command, 'failed', $ms, 'Scheduled command returned a non-zero exit code.');
        });
};

$track('billing:suspend-expired')->everyFiveMinutes();
$track('billing:renew')->dailyAt('03:10');
$track('billing:terminate-expired')->dailyAt('03:30');
$track('billing:sync-panel')->hourly();
$track('billing:abandoned-carts')->dailyAt('04:00');
$track('billing:retry-provisioning')->hourly();
$track('billing:backup --files')->weeklyOn(0, '02:00');
$track('billing:prune-logs')->monthly();
