<?php

namespace App\Console\Commands;

use App\Models\Service;
use App\Services\NotificationService;
use App\Services\ProvisioningService;
use Illuminate\Console\Command;

class TerminateExpiredServices extends Command
{
    protected $signature = 'billing:terminate-expired';

    protected $description = 'Terminate suspended services past the grace period';

    public function handle(ProvisioningService $provisioning, NotificationService $notifications): int
    {
        $grace = (int) config('devliopay.termination_grace_days', 7);
        $count = 0;

        $services = Service::query()
            ->with('user')
            ->where('status', Service::STATUS_SUSPENDED)
            ->where('suspended_at', '<', now()->subDays($grace))
            ->where('expires_at', '<', now())
            ->cursor();

        foreach ($services as $service) {
            if (! $provisioning->terminateServerNow($service)) {
                continue;
            }
            $notifications->send('service.terminated', $service->user, ['service' => $service]);
            $count++;
        }

        $this->info("Terminated {$count} service(s).");

        return self::SUCCESS;
    }
}
