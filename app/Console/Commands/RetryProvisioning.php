<?php

namespace App\Console\Commands;

use App\Models\Invoice;
use App\Models\Service;
use App\Services\BillingService;
use App\Services\ProvisioningService;
use Illuminate\Console\Command;

class RetryProvisioning extends Command
{
    protected $signature = 'billing:retry-provisioning';

    protected $description = 'Retry failed provisioning and re-run fulfillment for recently paid invoices';

    public function handle(ProvisioningService $provisioning, BillingService $billing): int
    {
        $retried = 0;
        $succeeded = 0;

        // Services stuck pending (panel was down at purchase time).
        // Skip very fresh rows so we never race an in-flight checkout.
        $pending = Service::query()
            ->where('status', Service::STATUS_PENDING)
            ->where('created_at', '<', now()->subMinutes(10))
            ->cursor();

        foreach ($pending as $service) {
            $retried++;
            if ($provisioning->createServerNow($service)) {
                $succeeded++;
            }
        }

        // Paid invoices whose fulfillment failed after payment
        // (order items missing, renewal unsuspend failed, upgrade not
        // applied). Every fulfill* branch is idempotent, so re-running
        // recent paid invoices is safe.
        $invoices = Invoice::query()
            ->where('status', Invoice::STATUS_PAID)
            ->where('paid_at', '>=', now()->subDays(30))
            ->cursor();

        foreach ($invoices as $invoice) {
            $retried++;
            if ($billing->retryFulfillment($invoice)) {
                $succeeded++;
            }
        }

        $this->info("Retried {$retried} item(s), {$succeeded} succeeded.");

        return self::SUCCESS;
    }
}
