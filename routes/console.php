<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::command('billing:suspend-expired')->everyFiveMinutes()->withoutOverlapping()->onOneServer();
Schedule::command('billing:renew')->dailyAt('03:10')->withoutOverlapping()->onOneServer();
Schedule::command('billing:terminate-expired')->dailyAt('03:30')->withoutOverlapping()->onOneServer();
Schedule::command('billing:sync-panel')->hourly()->withoutOverlapping()->onOneServer();
Schedule::command('billing:abandoned-carts')->dailyAt('04:00')->withoutOverlapping()->onOneServer();
Schedule::command('billing:retry-provisioning')->hourly()->withoutOverlapping()->onOneServer();
Schedule::command('billing:backup --files')->weeklyOn(0, '02:00')->withoutOverlapping()->onOneServer();
Schedule::command('billing:prune-logs')->monthly()->withoutOverlapping()->onOneServer();
