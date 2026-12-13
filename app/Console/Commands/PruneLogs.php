<?php

namespace App\Console\Commands;

use App\Models\ActivityLog;
use App\Models\EmailLog;
use App\Models\WebhookDelivery;
use Illuminate\Console\Command;

class PruneLogs extends Command
{
    protected $signature = 'billing:prune-logs {--days=90 : Delete activity/email logs older than this many days}';

    protected $description = 'Delete old activity, email and webhook delivery log rows so the tables stay lean';

    public function handle(): int
    {
        $days = max(1, (int) $this->option('days'));
        $cutoff = now()->subDays($days);

        $activity = ActivityLog::query()->where('created_at', '<', $cutoff)->delete();
        $emails = EmailLog::query()->where('created_at', '<', $cutoff)->delete();
        $deliveries = WebhookDelivery::query()->where('created_at', '<', $cutoff)->delete();

        $this->info("Pruned {$activity} activity log(s), {$emails} email log(s) and {$deliveries} webhook deliveries older than {$days} day(s).");

        return self::SUCCESS;
    }
}
