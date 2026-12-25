<?php

namespace App\Console\Commands;

use App\Models\Service;
use App\Services\ProvisioningService;
use Illuminate\Console\Command;

class SyncPanelState extends Command
{
    protected $signature = 'billing:sync-panel';

    protected $description = 'Pull live panel state into service properties';

    public function handle(ProvisioningService $provisioning): int
    {
        $synced = 0;

        $services = Service::query()
            ->where('server_type', 'pterodactyl')
            ->whereNotNull('ptero_server_id')
            ->whereIn('status', [Service::STATUS_ACTIVE, Service::STATUS_SUSPENDED])
            ->cursor();

        foreach ($services as $service) {
            if ($provisioning->syncFromPanel($service)) {
                $synced++;
            }
        }

        $this->info("Synced {$synced} service(s).");

        return self::SUCCESS;
    }
}
