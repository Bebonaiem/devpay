<?php

namespace App\Console\Commands;

use App\Models\ActivityLog;
use App\Models\EmailLog;
use Illuminate\Console\Command;

class PruneLogs extends Command
{
    protected $signature = 'billing:prune-logs {--days=90 : Delete activity/email logs older than this many days}';

    protected $description = 'Delete old activity and email log rows so the tables stay lean';

    public function handle(): int
    {
        $days = max(1, (int) $this->option('days'));
        $cutoff = now()->subDays($days);

        $activity = ActivityLog::query()->where('created_at', '<', $cutoff)->delete();
        $emails = EmailLog::query()->where('created_at', '<', $cutoff)->delete();

        $this->info("Pruned {$activity} activity log(s) and {$emails} email log(s) older than {$days} day(s).");

        return self::SUCCESS;
    }
}
