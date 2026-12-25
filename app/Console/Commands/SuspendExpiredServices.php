<?php

namespace App\Console\Commands;

use App\Models\Invoice;
use App\Models\Service;
use App\Services\NotificationService;
use App\Services\ProvisioningService;
use Illuminate\Console\Command;

class SuspendExpiredServices extends Command
{
    protected $signature = 'billing:suspend-expired';

    protected $description = 'Suspend active services past expiry with no paid renewal';

    public function handle(ProvisioningService $provisioning, NotificationService $notifications): int
    {
        $count = 0;

        $expired = Service::query()
            ->where('status', Service::STATUS_ACTIVE)
            ->where('expires_at', '<', now())
            ->get(['id', 'expires_at']);

        if ($expired->isEmpty()) {
            $this->info('Suspended 0 service(s).');

            return self::SUCCESS;
        }

        $minDate = $expired->min('expires_at')->copy()->subDay();

        $paidRenewals = Invoice::query()
            ->whereIn('service_id', $expired->pluck('id'))
            ->where('type', Invoice::TYPE_RENEWAL)
            ->where('status', Invoice::STATUS_PAID)
            ->get(['service_id', 'created_at', 'meta'])
            ->groupBy('service_id');

        $toSuspend = $expired->reject(function ($s) use ($paidRenewals) {
            $cutoff = $s->expires_at->copy()->subDay();

            foreach ($paidRenewals->get($s->id, []) as $inv) {
                if (empty($inv->meta['renewal_applied_at']) || $inv->created_at->gt($cutoff)) {
                    return true;
                }
            }

            return false;
        })->pluck('id');

        Service::query()->with(['user'])
            ->whereKey($toSuspend)
            ->chunkById(200, function ($services) use ($provisioning, $notifications, &$count) {
                foreach ($services as $service) {
                    if (! $provisioning->suspendServerNow($service)) {
                        continue;
                    }
                    $notifications->send('service.suspended', $service->user, ['service' => $service]);
                    $count++;
                }
            });

        $this->info("Suspended {$count} service(s).");

        return self::SUCCESS;
    }
}
