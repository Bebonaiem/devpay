<?php

namespace App\Console\Commands;

use App\Models\Invoice;
use App\Models\Service;
use App\Services\BillingService;
use App\Services\NotificationService;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Log;

class GenerateRenewals extends Command
{
    protected $signature = 'billing:renew';

    protected $description = 'Mark overdue invoices and generate renewal invoices for expiring services';

    public function handle(BillingService $billing, NotificationService $notifications): int
    {
        $overdueReminderDays = max(1, (int) config('devliopay.overdue_reminder_days', 7));

        $reminded = $this->remindOverdueInvoices($notifications, $overdueReminderDays);
        $this->info("Reminded {$reminded} overdue invoice(s).");

        $newlyOverdueIds = Invoice::query()
            ->where('status', Invoice::STATUS_PENDING)
            ->where('due_date', '<', now()->toDateString())
            ->pluck('id');

        if ($newlyOverdueIds->isNotEmpty()) {
            Invoice::query()->whereIn('id', $newlyOverdueIds)->update(['status' => Invoice::STATUS_OVERDUE]);
        }

        $overdue = Invoice::query()->whereIn('id', $newlyOverdueIds)->with('user')->cursor();

        foreach ($overdue as $invoice) {
            if ($notifications->send('invoice.overdue', $invoice->user, ['invoice' => $invoice])) {
                $this->stampOverdueReminder($invoice);
            }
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
                    try {
                        if (! isset($alreadyInvoiced[$service->id])) {
                            // createRenewalInvoice emails the customer via
                            // BillingService::createInvoice (invoice.created).
                            $billing->createRenewalInvoice($service);
                            $created++;
                        }

                        if ($this->shouldSendExpiringReminder($service)) {
                            if ($notifications->send('service.expiring', $service->user, ['service' => $service])) {
                                $this->stampExpiringReminder($service);
                            }
                        }
                    } catch (\Throwable $e) {
                        Log::error('Failed to process renewal for service', [
                            'service_id' => $service->id,
                            'error' => $e->getMessage(),
                        ]);
                    }
                }
            });

        $this->info("Created {$created} renewal invoice(s).");

        $auto = $billing->attemptAutoRenewals();
        $this->info("Auto-charged {$auto['charged']} renewal(s), {$auto['failed']} failed.");

        return self::SUCCESS;
    }

    /**
     * Re-notify customers whose invoices are still overdue, at most once
     * every $repeatDays days. The last reminder (and count) lives in the
     * invoice meta; legacy overdue invoices without a stamp become due
     * $repeatDays after their due date.
     */
    protected function remindOverdueInvoices(NotificationService $notifications, int $repeatDays): int
    {
        $reminded = 0;
        $today = today();
        $cutoff = $today->copy()->subDays($repeatDays);

        Invoice::query()
            ->where('status', Invoice::STATUS_OVERDUE)
            ->with('user')
            ->chunkById(200, function ($invoices) use ($notifications, $cutoff, &$reminded) {
                foreach ($invoices as $invoice) {
                    $last = $invoice->meta['overdue_reminded_at'] ?? null;

                    $isDue = false;

                    if (is_string($last) && $last !== '') {
                        try {
                            $isDue = Carbon::parse($last)->startOfDay()->lte($cutoff);
                        } catch (\Throwable) {
                            $isDue = false;
                        }
                    } elseif ($invoice->due_date) {
                        $isDue = $invoice->due_date->lte($cutoff);
                    }

                    if (! $isDue) {
                        continue;
                    }

                    if ($notifications->send('invoice.overdue', $invoice->user, ['invoice' => $invoice])) {
                        $this->stampOverdueReminder($invoice);
                        $reminded++;
                    }
                }
            });

        return $reminded;
    }

    /**
     * The expiring-soon mail goes out once per expiry date: billing:renew
     * runs daily inside the reminder window, so without this guard the
     * customer would get the same mail on every run. A renewal moves
     * expires_at, which re-arms the reminder for the next cycle.
     */
    protected function shouldSendExpiringReminder(Service $service): bool
    {
        $stamp = $service->properties['notifications']['expiring_reminder_for'] ?? null;

        return $stamp !== $service->expires_at?->toDateString();
    }

    /** Record the expiring-soon reminder in the service properties (namespaced, driver-safe). */
    protected function stampExpiringReminder(Service $service): void
    {
        $properties = is_array($service->properties) ? $service->properties : [];
        $notifications = is_array($properties['notifications'] ?? null) ? $properties['notifications'] : [];

        $notifications['expiring_reminded_at'] = today()->toDateString();
        $notifications['expiring_reminder_for'] = $service->expires_at?->toDateString();

        $properties['notifications'] = $notifications;

        $service->update(['properties' => $properties]);
    }

    /** Record an overdue reminder in the invoice meta (date + running count). */
    protected function stampOverdueReminder(Invoice $invoice): void
    {
        $meta = is_array($invoice->meta) ? $invoice->meta : [];
        $meta['overdue_reminded_at'] = today()->toDateString();
        $meta['overdue_reminder_count'] = (int) ($meta['overdue_reminder_count'] ?? 0) + 1;

        $invoice->update(['meta' => $meta]);
    }
}
