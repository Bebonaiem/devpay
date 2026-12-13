<?php

namespace App\Console\Commands;

use App\Models\Invoice;
use App\Models\Service;
use App\Services\BillingService;
use App\Services\NotificationService;
use Illuminate\Console\Command;

class GenerateRenewals extends Command
{
    protected $signature = 'billing:renew';

    protected $description = 'Mark overdue invoices and generate renewal invoices for expiring services';

    public function handle(BillingService $billing, NotificationService $notifications): int
    {
        $newlyOverdueIds = Invoice::query()
            ->where('status', Invoice::STATUS_PENDING)
            ->where('due_date', '<', now()->toDateString())
            ->pluck('id');

        if ($newlyOverdueIds->isNotEmpty()) {
            Invoice::query()->whereIn('id', $newlyOverdueIds)->update(['status' => Invoice::STATUS_OVERDUE]);
        }

        $overdue = Invoice::query()->whereIn('id', $newlyOverdueIds)->with('user')->cursor();

        foreach ($overdue as $invoice) {
            $notifications->send('invoice.overdue', $invoice->user, ['invoice' => $invoice]);
        }

        $reminderDays = (int) config('devliopay.renewal_reminder_days', 3);
        $created = 0;

        $expiringIds = Service::query()
            ->where('status', Service::STATUS_ACTIVE)
            ->whereBetween('expires_at', [now(), now()->addDays($reminderDays)])
            ->pluck('id');

        $alreadyInvoiced = Invoice::query()
            ->whereIn('service_id', $expiringIds)
            ->where('type', Invoice::TYPE_RENEWAL)
            ->whereIn('status', [Invoice::STATUS_PENDING, Invoice::STATUS_OVERDUE])
            ->pluck('service_id')
            ->flip();

        $expiring = Service::query()
            ->with('user')
            ->whereKey($expiringIds)
            ->chunkById(200, function ($services) use ($billing, $notifications, $alreadyInvoiced, &$created) {
                foreach ($services as $service) {
                    if (! isset($alreadyInvoiced[$service->id])) {
                        // createRenewalInvoice emails the customer via
                        // BillingService::createInvoice (invoice.created).
                        $billing->createRenewalInvoice($service);
                        $created++;
                    }

                    $notifications->send('service.expiring', $service->user, ['service' => $service]);
                }
            });

        $this->info("Created {$created} renewal invoice(s).");

        $auto = $billing->attemptAutoRenewals();
        $this->info("Auto-charged {$auto['charged']} renewal(s), {$auto['failed']} failed.");

        return self::SUCCESS;
    }
}
